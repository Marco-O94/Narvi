<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Site;
use Illuminate\Http\Response;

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
     * When search engines are discouraged this still lets them read the pages: the "noindex" of a page works only for an
     * engine that opens it, and one that may not can still list its address.
     */
    public function robots(): Response
    {
        $lines = ['User-agent: *'];

        foreach (self::PRIVATE_PATHS as $path) {
            // Not only the path: a rule matches every address that starts with it, such as a page at /login-help.
            array_push($lines, "Disallow: $path$", "Disallow: $path?", "Disallow: $path/");
        }

        if (! Site::current()->discourage_search) {
            array_push($lines, '', 'Sitemap: '.Site::url('/sitemap.xml'));
        }

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    /**
     * shortcut: a sitemap holds 50000 addresses at most, so a larger site lists the pages changed last. Split it with a
     * sitemap index when a site has more.
     */
    public function sitemap(): Response
    {
        $pages = Site::current()->discourage_search ? [] : Page::query()->toBase()
            ->whereNotNull('published_at')
            ->where('noindex', false)
            ->latest('updated_at')
            ->latest('id')
            ->limit(50000)
            ->get(['path', 'updated_at']);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($pages as $page) {
            $xml .= '<url><loc>'.e(Site::url($page->path)).'</loc><lastmod>'.date('c', (int) strtotime($page->updated_at))."</lastmod></url>\n";
        }

        return response("$xml</urlset>\n")->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
