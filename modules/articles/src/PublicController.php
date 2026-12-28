<?php

namespace Narvi\Articles;

use App\Models\Page;
use App\Models\Redirect;
use App\PublicPage;
use App\Site;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use stdClass;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public addresses of the module: a page for each category and a feed, in each language of the site. Which they are is in Addresses.
 */
class PublicController
{
    private const int FEED_ITEMS = 50;

    /**
     * What visitors get at an address that no route has. Null leaves it to a page of the site or a redirect.
     */
    public static function answer(Request $request): ?Response
    {
        $path = '/'.trim($request->decodedPath(), '/');
        $address = self::find($path);

        if ($address === null) {
            return null;
        }

        if ($address['now'] !== $path) {
            $query = $request->server->getString('QUERY_STRING');

            // The browser asks each time, as for the redirect of a page: the words can go back to what they were.
            return (new RedirectResponse($address['now'].($query === '' ? '' : "?$query"), 301))->setCache(['private' => true, 'no_cache' => true]);
        }

        return $address['slug'] === null ? self::feed($request, $address['language']) : self::category($request, $address['slug'], $address['language'], $address['isMarkdown']);
    }

    /**
     * A word of lang/<language>/site.php, in English when there is none in the language.
     */
    public static function word(string $name, string $language): string
    {
        $short = strtolower(explode('-', $language)[0]);

        return Lang::get("articles::site.$name", [], Lang::hasForLocale("articles::site.$name", $short) ? $short : 'en');
    }

    private static function category(Request $request, string $slug, string $language, bool $isMarkdown): Response
    {
        $public = app(PublicPage::class);
        $category = Category::query()->where('slug', $slug)->sole();
        $word = fn (string $name): string => self::word($name, $language);

        $page = new Page([
            'path' => Addresses::current()->category($slug, $language),
            'title' => $category->name,
            'language' => $language,
            'noindex' => ! self::isListed($slug, $language),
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
    private static function feed(Request $request, string $language): Response
    {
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
            .'<atom:link href="'.$text(Site::url(Addresses::current()->feed($language))).'" rel="self" type="application/rss+xml"/>'."\n"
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
        $addresses = Addresses::current();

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
                yield ['path' => $addresses->category($row->slug, $language), 'changed_at' => Date::parse($row->changed_at)];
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
     * Whether some articles of a category are for search engines. Without any there is no Markdown, as for a page.
     */
    private static function isListed(string $slug, string $language): bool
    {
        return self::listed($language)->whereHas('categories', fn (Builder $query) => $query->where('slug', $slug))->exists();
    }

    /**
     * Whether visitors find the feed or a category with articles at a path, or are sent there. Without one a page of the site or a redirect
     * can be there.
     */
    public static function answers(string $path): bool
    {
        return self::find($path) !== null;
    }

    /**
     * Where the page of a category is in another language, while an article in that language is in it.
     *
     * @param  bool  $listed  for search engines, which may not list a category whose articles they may not list
     */
    public static function pathIn(Page $page, string $language, bool $listed = false): ?string
    {
        $slug = Addresses::at($page->path)['slug'] ?? null;
        $path = $slug === null ? null : Addresses::current()->category($slug, $language);

        return $path !== null && self::answers($path) && (! $listed || self::isListed($slug, $language)) ? $path : null;
    }

    /**
     * What the category page at a path lists, as the props of articles/list. Null when nobody finds an article there.
     */
    public static function questionAt(string $path): ?stdClass
    {
        $address = self::find($path);

        return ($address['slug'] ?? null) === null ? null : self::question($address['slug'], $address['language']);
    }

    /**
     * What visitors find at a path, by App\Site and the words of Addresses.
     *
     * @return array{language: string, slug: string|null, isMarkdown: bool, now: string}|null
     */
    private static function find(string $path): ?array
    {
        $address = Addresses::at($path);

        return match (true) {
            $address === null => null,
            // Visitors find a page or a redirect of the site where the module was before: the address is theirs.
            $address['now'] !== $path && (Page::query()->where('path', Str::chopEnd($path, '.md'))->whereNotNull('published_at')->exists() || Redirect::at($path) !== null) => null,
            $address['slug'] === null => $address,
            Blocks::asked(self::question($address['slug'], $address['language']), $address['language'], null)->doesntExist() => null,
            $address['isMarkdown'] && ! (Site::current()->offersMarkdown() && self::isListed($address['slug'], $address['language'])) => null,
            default => $address,
        };
    }

    private static function question(string $slug, string $language): stdClass
    {
        return (object) ['category' => $slug, 'language' => $language, 'paging' => true];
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
