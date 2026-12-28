<?php

namespace Narvi\Articles;

use App\Mcp\Tools\NarviTool;
use App\Models\Page;
use App\PageWarnings;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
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
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;

#[Name('save_article')]
#[Description('Make a page an article, or change what it says about itself: its author, its days, who reviewed it, its sources, its categories and whether it is inside the template of the site for articles. The title, the path and the text stay with save_page, and publish_page makes it public. Only the arguments you send change, and a list is replaced as a whole. Visitors and search engines read all of this, so it must be true: never make up an author, a review, a day or a source. When you do not know who wrote it, save the article without an author and ask the user. "warnings" lists what is likely a mistake in the page as it is after the change, such as a title that the template shows too, or no title at all once the template is gone.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SaveArticle extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'page_id' => $schema->integer()->required()->description('The page, from list_pages or save_page.'),
            'revision' => $schema->integer()->required()
                ->description('The revision list_articles gave for this page, or 0 when the page is not an article yet. It is not the revision of the page. When it is no longer the current one, nothing is written and the violation has the rule "conflict": read again, apply your change to what you read, and send the new revision.'),
            ...self::fields($schema),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    /**
     * What an article says about itself, by the names of Article::rules().
     *
     * @return array<string, Type>
     */
    public static function fields(JsonSchema $schema): array
    {
        $day = fn (string $description): Type => $schema->string()->format('date')->nullable()->description($description);

        return [
            'author_id' => $schema->integer()->nullable()->description('Who wrote it, from list_article_authors: a real person, or the organization when nobody signs.'),
            'published_on' => $day('The day it was first published, such as "2027-03-01". Send it only for a text that was public before, as the user told you. Left out, it is the day the page becomes public.'),
            'updated_on' => $day('The last day on which what the article says changed. Send it only after a real change of the content, never for a new layout, a corrected typo or to make the article look new.'),
            'reviewer_id' => $schema->integer()->nullable()->description('Who checked the facts, another of the authors. Only when the user told you that this person did it. Send "reviewed_on" with it.'),
            'reviewed_on' => $day('The day of that review, as the user told you.'),
            'sources' => $schema->array()->max(50)
                ->description('Where the facts come from, in the order in which visitors read them. Only what you or the author really used, and that you opened: never an address you suppose.')
                ->items($schema->object([
                    'title' => $schema->string()->required()->max(255)->description('What it is, such as "Water use in gardens, FAO, 2024".'),
                    'url' => $schema->string()->required()->max(2048)->description('Its address, starting with "https://" or "http://".'),
                ])->withoutAdditionalProperties()),
            'categories' => $schema->array()->max(20)->items($schema->integer())->description('The ids of its categories, from list_article_categories.'),
            'template' => $schema->string()->enum(['default', 'custom'])
                ->description('"default" shows the article inside the template of the site for articles, "articles/article" of the "templates" of get_site: the blocks of the page then hold only the content, without the title, the byline, the sources and the author box that the template has. "custom" shows only the blocks of the page, which hold all of that. A new article of create_article is "default", and a page that save_article makes an article is "custom" until you say otherwise, because it has its own title. No effect with the layout "blank", where the page holds everything.'),
        ];
    }

    protected function changesPublicSite(Request $request): bool
    {
        return self::isPublic(Page::query(), $request->get('page_id'));
    }

    public function run(Request $request, PageValidator $validator, BlockRegistry $registry): ResponseFactory
    {
        $rules = Article::rules();
        $violations = $this->check($request, [
            'page_id' => ['required', 'integer:strict'],
            'revision' => ['required', 'integer:strict'],
            ...$rules,
            'dry_run' => ['boolean:strict'],
        ], Article::messages());

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $page = Page::firstWhere('id', $request->get('page_id'));

        if ($page === null) {
            return $this->refuseMissingPage('page_id', $request->get('page_id'));
        }

        $dryRun = $request->get('dry_run', false);
        $written = Article::write($page, Arr::only($request->all(), array_keys($rules)), $request->get('revision'), $dryRun);
        $article = ListArticles::row($written);
        $warnings = [];

        if ($validator->check($page->blocks) === []) {
            $warnings = PageWarnings::for($page->blocks, $registry, $page->path, Template::around($page, $written->template));

            if ($request->get('template') === 'custom' && ! in_array(1, array_column(PageWarnings::read($page->blocks, $registry)['headings'], 0), true)) {
                $warnings[] = new Violation('page', '', 'heading', 'Without the template the page shows no title: its blocks have no heading of level 1. Add one at the top with save_page, with the articles/byline and the articles/sources that the template showed.');
            }
        }

        return Response::structured([
            'ok' => true,
            'dry_run' => $dryRun,
            'action' => $request->get('revision') === 0 ? 'create' : 'update',
            'revision' => $article['revision'],
            'article' => $article,
            'warnings' => $warnings,
        ]);
    }
}
