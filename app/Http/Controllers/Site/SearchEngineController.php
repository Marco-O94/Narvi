<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Site;
use App\Sitemap;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Narvi\Core\Modules\Modules;
use stdClass;

/**
 * What search engines read before the pages.
 */
class SearchEngineController extends Controller
{
    /** The panel and the sign-in pages. */
    private const array PRIVATE_PATHS = [
        '/admin', '/settings', '/account/pending', '/auth', '/login', '/register', '/forgot-password', '/reset-password',
        '/two-factor-challenge', '/email/verify', '/user/confirm-password',
    ];

    /**
     * The crawlers of the companies that name one for each purpose, by the setting that lets them in. Those that open a page
     * because a person asked for it, such as ChatGPT-User, are left alone.
     *
     * @see https://developers.openai.com/api/docs/bots
     * @see https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler
     * @see https://docs.perplexity.ai/docs/resources/perplexity-crawlers
     */
    private const array AI_CRAWLERS = [
        'allow_ai_search' => ['OAI-SearchBot', 'Claude-SearchBot', 'PerplexityBot'],
        'allow_ai_training' => ['GPTBot', 'ClaudeBot'],
    ];

    /**
     * When search engines are discouraged this still lets them read the pages: the "noindex" of a page works only for an
     * engine that opens it, and one that may not can still list its address.
     */
    public function robots(): Response
    {
        $site = Site::current();
        $lines = ['User-agent: *'];

        foreach (self::PRIVATE_PATHS as $path) {
            // Not only the path: a rule matches every address that starts with it, such as a page at /login-help.
            array_push($lines, "Disallow: $path$", "Disallow: $path?", "Disallow: $path/");
        }

        // A crawler follows only the group that names it. One that is let in has none, so it follows the group above.
        foreach (self::AI_CRAWLERS as $setting => $crawlers) {
            if (! $site->{$setting}) {
                array_push($lines, '', ...array_map(fn (string $crawler): string => "User-agent: $crawler", $crawlers));
                $lines[] = 'Disallow: /';
            }
        }

        if (! $site->discourage_search) {
            array_push($lines, '', 'Sitemap: '.Site::url('/sitemap.xml'));
        }

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    /**
     * The pages as Markdown, for AI readers, in the form of https://llmstxt.org. A page at "/index" has none: that address is the home page's.
     */
    public function llms(Sitemap $sitemap, Modules $modules): Response
    {
        $site = Site::current();
        abort_unless($site->offersMarkdown(), 404);
        $line = fn (string $text): string => trim((string) preg_replace('/\s+/u', ' ', addcslashes($text, '\\*[]`<')));
        $pages = Page::query()->toBase()
            ->whereNotNull('published_at')
            ->where('noindex', false)
            ->where('path', '!=', '/index')
            ->orderByRaw('language nulls first')
            ->orderBy('path')
            ->limit(Sitemap::MAX_ADDRESSES)
            ->get(['path', 'title', 'description', 'language'])
            ->groupBy(fn (stdClass $page): string => $page->language === null ? 'Pages' : "Pages in $page->language")
            ->map(fn (Collection $pages, string $title): string => "## $title\n\n".$pages->map(fn (stdClass $page): string => "- [{$line($page->title)}](".Site::url($page->path === '/' ? '/index.md' : "$page->path.md").')'.(($about = $line((string) $page->description)) === '' ? '' : ": $about"))->implode("\n"));

        $others = array_map(fn (array $titles, string $module): string => '## '.$line($modules->included[$module]['title'] ?? Str::headline($module))."\n\n"
            .implode("\n", array_map(fn (string $title, string $path): string => "- [{$line($title)}](".Site::url("$path.md").')', $titles, array_keys($titles))), $sitemap->titles, array_keys($sitemap->titles));

        $text = implode("\n\n", array_filter([
            "# {$line($site->name)}",
            $site->description === null ? null : "> {$line($site->description)}",
            ...$pages->values(),
            ...$others,
        ]));

        return response("$text\n")->withHeaders(['Content-Type' => 'text/plain; charset=UTF-8', 'X-Robots-Tag' => 'noindex']);
    }

    public function sitemap(Sitemap $sitemap): Response
    {
        $urls = [];

        foreach ($sitemap->addresses as $path => $changed) {
            $links = '';

            foreach ($sitemap->alternates[$path] ?? [] as $language => $version) {
                $links .= '<xhtml:link rel="alternate" hreflang="'.e($language).'" href="'.e(Site::url($version)).'"/>';
            }

            $urls[] = '<url><loc>'.e(Site::url($path)).'</loc>'.($changed === null ? '' : "<lastmod>$changed</lastmod>").$links.'</url>';
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"'.($sitemap->alternates === [] ? '' : ' xmlns:xhtml="http://www.w3.org/1999/xhtml"').'>'."\n";

        return response($xml.implode("\n", [...$urls, '</urlset>'])."\n")->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
