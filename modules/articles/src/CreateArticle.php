<?php

namespace Narvi\Articles;

use App\Mcp\Tools\SavePage;
use App\Models\Page;
use App\Site;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;

/**
 * The page is written by save_page and the article by Article::write(), so the rules are those of the two.
 */
#[Name('create_article')]
#[Description('Write a new article in one call: its page, as save_page makes it, and what it says about itself, as save_article does. Both are saved, or neither. It is a draft: publish_page makes it public. It is inside the template of the site for articles, unless you send "template": "custom": read "templates" of get_site first, and send in "blocks" only the content, without the title, the byline, the sources and the author box that the template shows. Without a "path" it goes where the articles of its language are, under a name made from the title. Visitors and search engines read all of this, so it must be true: never make up an author, a review, a day or a source. When you do not know who wrote it, leave the author out and ask the user. To change it later use save_page for the title, the path and the text, and save_article for the rest. To make an article of a page that is already there use save_article, and for its version in another language translate_page.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent(false)]
#[IsOpenWorld(false)]
class CreateArticle extends SavePage
{
    /** The arguments of save_page that make a page. */
    private const array OF_PAGE = ['title', 'path', 'blocks', 'language', 'description', 'seo_title', 'share_image', 'noindex', 'layout', 'composites', 'dry_run'];

    /** @var 'default'|'custom' of the article that run() writes now */
    private string $template = 'default';

    public function schema(JsonSchema $schema): array
    {
        return [
            ...Arr::only(parent::schema($schema), self::OF_PAGE),
            'path' => $schema->string()->max(255)
                ->description('Where the article is, such as "/articles/spring-roses". Left out, it is made from the title, under the address that list_article_categories gives for the articles of the language. Required for a title without letters or digits that fit in an address.'),
            'language' => $schema->string()->max(35)
                ->description('The language the article is written in: that of the site, or one of the "languages" of get_site. Left out, it is that of the site, whatever the text is, so send the language of the text.'),
            ...SaveArticle::fields($schema),
        ];
    }

    /** The article is written after the page, and save_page would find none. */
    protected function around(Page $page): array
    {
        return Template::around($page, $this->template);
    }

    public function run(Request $request, PageValidator $validator, BlockRegistry $registry, Installer $installer): ResponseFactory
    {
        $this->trim($request, ['title', 'seo_title', 'description']);

        $rules = Article::rules();
        // Those of the page are checked by save_page.
        $violations = $this->check($request, [...array_fill_keys(self::OF_PAGE, []), ...$rules], Article::messages());

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $values = $request->all();
        // A page with the layout "blank" holds everything, also when it gets the header and the footer later.
        $this->template = $values['template'] ??= ($values['layout'] ?? null) === 'blank' ? 'custom' : 'default';
        [$title, $language] = [$values['title'] ?? null, $values['language'] ?? Site::current()->language];

        $noPath = null;

        if (! array_key_exists('path', $values) && is_string($title) && is_string($language)) {
            $path = Addresses::current()->article($title, $language);

            if ($path === null && $title !== '') {
                $noPath = new Violation('arguments', '/path', 'required', 'No path can be made from this title, because it has no letters or digits that fit in an address. Send "path", such as "/articles/spring-roses".', $title);
            }

            $values = [...$values, ...array_filter(['path' => $path])];
        }

        // Together with the blocks of "composites", whose files are no part of the transaction.
        return $installer->together(fn (): ResponseFactory => DB::transaction(function () use ($values, $rules, $noPath, $validator, $registry, $installer): ResponseFactory {
            $response = parent::run(new Request(Arr::only($values, self::OF_PAGE)), $validator, $registry, $installer);
            $result = $response->getStructuredContent() ?? [];

            if ($result['ok'] !== true) {
                // save_page finds the other mistakes too, but only says that the path is missing.
                return $noPath === null ? $response : $this->refuse(array_values(array_map(fn (Violation $violation): Violation => $violation->path === '/path' ? $noPath : $violation, $result['violations'])));
            }

            $page = $result['dry_run'] ? new Page(Arr::only($result['page'], ['title', 'path'])) : Page::query()->whereKey($result['page']['id'])->sole();
            // It throws when two of the fields do not fit together, and then the page goes too.
            $article = Article::write($page, Arr::only($values, array_keys($rules)), 0, $result['dry_run']);

            return Response::structured([...Arr::except($result, 'redirect'), 'article' => ListArticles::row($article->setRelation('page', $page))]);
        }));
    }
}
