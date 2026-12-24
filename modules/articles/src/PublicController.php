<?php

namespace Narvi\Articles;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Site\PageController;
use App\Models\Page;
use App\PublicPage;
use App\Site;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public addresses of the module: a page for each category and a feed, in each language of the site.
 */
class PublicController extends Controller
{
    private const int FEED_ITEMS = 50;

    public function category(Request $request, PublicPage $public): Response
    {
        $language = self::language($request);
        $slug = (string) $request->route('slug');
        $isMarkdown = str_ends_with($slug, '.md');
        $category = $language === null ? null : Category::query()->where('slug', Str::chopEnd($slug, '.md'))->first();
        $isEmpty = $category === null || Article::publicIn((string) $language)->whereHas('categories', fn (Builder $query) => $query->whereKey($category->id))->doesntExist();
        $isListed = ! $isEmpty && self::listed((string) $language)->whereHas('categories', fn (Builder $query) => $query->whereKey($category->id))->exists();

        if ($isEmpty || ($isMarkdown && ! ($isListed && Site::current()->offersMarkdown()))) {
            // A page of the site may be there, or a redirect.
            return app(PageController::class)($request);
        }

        $words = 'articles::site.';
        $short = strtolower(explode('-', (string) $language)[0]);
        $word = fn (string $name): string => Lang::get($words.$name, [], Lang::hasForLocale($words.$name, $short) ? $short : 'en');

        $page = new Page([
            'path' => $category->pathIn((string) $language),
            'title' => $category->name,
            'language' => $language,
            'noindex' => ! $isListed,
            'blocks' => [self::block('core/section', ['width' => 'narrow', 'padding' => 'lg'], [
                self::block('core/heading', ['text' => $category->name, 'level' => 1]),
                self::block('articles/list', [
                    'category' => $category->slug, 'count' => 10, 'paging' => true, 'level' => 2,
                    'previousLabel' => $word('previous'), 'nextLabel' => $word('next'), 'pagesLabel' => $word('pages'),
                ]),
            ])],
        ]);

        return $isMarkdown ? $public->markdown($page) : $public->show($request, $page, structuredData: [['@type' => 'CollectionPage', '@id' => Site::url($page->path).'#webpage']]);
    }

    /**
     * RSS 2.0, with the newest articles of a language.
     */
    public function feed(Request $request): Response
    {
        $language = self::language($request);

        if ($language === null) {
            return app(PageController::class)($request);
        }

        $site = Site::current()->in($language);
        // XML has no place for most control characters, escaped or not.
        $text = fn (?string $text): string => e((string) preg_replace('/[^\t\n\r\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $text));
        $items = self::listed($language)
            ->with(['page:id,title,path,description,published_at', 'author:id,name'])
            ->orderByRaw(Article::DAY.' desc nulls last, page_id desc')
            ->limit(self::FEED_ITEMS)
            ->get()
            ->map(fn (Article $article): string => '<item><title>'.$text($article->page->title).'</title><link>'.$text(Site::url($article->page->path)).'</link>'
                // Not the address: an article that moves would be new again for who follows the feed.
                .'<guid isPermaLink="false">'.$text(Site::url("/#article-$article->page_id")).'</guid>'
                .(($article->page->description ?? '') === '' ? '' : '<description>'.$text($article->page->description).'</description>')
                .($article->author === null ? '' : '<dc:creator>'.$text($article->author->name).'</dc:creator>')
                .($article->published_on === null ? '' : '<pubDate>'.Date::parse($article->published_on, 'UTC')->toRssString().'</pubDate>').'</item>');

        $response = response('<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:dc="http://purl.org/dc/elements/1.1/"><channel>'."\n"
            .'<title>'.$text($site->name).'</title><link>'.$text(Site::url(Site::home($language))).'</link><description>'.$text($site->description ?? $site->name).'</description><language>'.$text($language).'</language>'
            .'<atom:link href="'.$text(Site::url(Category::start($language).'/articles/feed.xml')).'" rel="self" type="application/rss+xml"/>'."\n"
            .$items->implode("\n")."\n</channel></rss>\n")
            // For the programs that follow it, and not a result of a search.
            ->withHeaders(['Content-Type' => 'application/rss+xml; charset=UTF-8', 'X-Robots-Tag' => 'noindex']);
        $response->setCache(['private' => true, 'no_cache' => true, 'etag' => hash('xxh128', (string) $response->getContent())]);
        $response->isNotModified($request);

        return $response;
    }

    /**
     * The category pages for the sitemap, each changed when an article in it was published or updated.
     *
     * @return Generator<array{path: string, changed_at: \DateTimeInterface}>
     */
    public static function addresses(): Generator
    {
        foreach (Site::current()->allLanguages() as $language) {
            $rows = self::listed($language)
                ->join('pages', 'pages.id', '=', 'articles.page_id')
                ->join('article_category_page', 'article_category_page.page_id', '=', 'articles.page_id')
                ->join('article_categories', 'article_categories.id', '=', 'article_category_page.category_id')
                ->groupBy('article_categories.slug')
                ->orderBy('article_categories.slug')
                ->selectRaw('article_categories.slug, max(greatest(pages.published_at, articles.updated_on)) as changed_at')
                ->toBase()
                ->get();

            foreach ($rows as $row) {
                yield ['path' => (new Category(['slug' => $row->slug]))->pathIn($language), 'changed_at' => Date::parse($row->changed_at)];
            }
        }
    }

    /**
     * The public articles of a language that search engines may list.
     *
     * @return Builder<Article>
     */
    public static function listed(string $language): Builder
    {
        return Article::publicIn($language)->whereHas('page', fn (Builder $page) => $page->where('noindex', false));
    }

    /**
     * The language that the address names. Null when it is not one of the others of the site.
     */
    private static function language(Request $request): ?string
    {
        return self::languageOf($request->route('language'));
    }

    /**
     * Whether visitors find a category with articles at a path. Without one a page of the site or a redirect can be there.
     */
    public static function answers(string $path): bool
    {
        return self::questionAt($path) !== null;
    }

    /**
     * What the category page at a path lists, as the props of articles/list. Null when nobody finds an article there.
     */
    public static function questionAt(string $path): ?stdClass
    {
        if (preg_match('~^(?:/([^/]+))?/articles/category/([a-z0-9-]+)(?:\.md)?$~D', $path, $match) !== 1) {
            return null;
        }

        $language = self::languageOf($match[1] === '' ? null : $match[1]);
        $question = (object) ['category' => $match[2], 'language' => $language, 'paging' => true];

        return $language !== null && Blocks::asked($question, $language, null)->exists() ? $question : null;
    }

    /**
     * @param  string|null  $named  as an address has it, null for none
     */
    private static function languageOf(?string $named): ?string
    {
        $site = Site::current();

        return $named === null
            ? $site->language
            : array_find(array_slice($site->allLanguages(), 1), fn (string $language): bool => strtolower($language) === $named);
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  list<stdClass>  $children
     */
    private static function block(string $type, array $props, array $children = []): stdClass
    {
        return (object) ['id' => str_replace('/', '-', $type), 'type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => $children];
    }
}
