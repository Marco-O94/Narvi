<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Site;
use App\Theme;
use Illuminate\Http\Response;
use Narvi\Core\Modules\Modules;
use Throwable;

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

    private const int MAX_ADDRESSES = 50000;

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
     * The pages, then what the modules add.
     *
     * shortcut: a sitemap holds 50000 addresses at most, so a larger site lists the pages changed last. Split it with a
     * sitemap index when a site has more.
     */
    public function sitemap(Modules $modules): Response
    {
        $isHidden = Site::current()->discourage_search;
        $pages = $isHidden ? [] : Page::query()->toBase()
            ->whereNotNull('published_at')
            ->where('noindex', false)
            ->latest('updated_at')
            ->latest('id')
            ->limit(self::MAX_ADDRESSES)
            ->get(['path', 'updated_at']);

        $urls = [];

        foreach ($pages as $page) {
            $urls[] = '<url><loc>'.e(Site::url($page->path)).'</loc><lastmod>'.date('c', (int) strtotime($page->updated_at)).'</lastmod></url>';
        }

        foreach ($isHidden ? [] : $modules->sitemap as $module => $addresses) {
            try {
                foreach ($addresses() as $address) {
                    if (count($urls) >= self::MAX_ADDRESSES) {
                        break 2;
                    }

                    $changed = $address['changed_at'] ?? null;
                    $urls[] = '<url><loc>'.e(Site::url($address['path'])).'</loc>'.($changed === null ? '' : '<lastmod>'.$changed->format('c').'</lastmod>').'</url>';
                }
            } catch (Throwable $exception) {
                Theme::hourly("sitemap-$module", fn () => report($exception));
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        return response($xml.implode("\n", [...$urls, '</urlset>'])."\n")->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
