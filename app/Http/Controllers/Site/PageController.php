<?php

namespace App\Http\Controllers\Site;

use App\Events\AddressNotFound;
use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Models\Page;
use App\Models\Redirect;
use App\PublicPage;
use App\Site;
use App\SiteFrame;
use App\Theme;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Narvi\Core\Modules\Modules;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PageController extends Controller
{
    public function __construct(private readonly PublicPage $public, private readonly SiteFrame $frame, private readonly Modules $modules) {}

    /**
     * Show the published page at the requested path. A route of a module calls it too, for an address where it has nothing.
     */
    public function __invoke(Request $request): Response
    {
        foreach ($this->modules->publicAddresses as ['answer' => $answer]) {
            if (($response = $answer($request)) !== null) {
                return $response;
            }
        }

        $path = '/'.ltrim($request->path(), '/');
        // An old site may have had a page at "/?p=12", and "/" has one of its own: only here a redirect comes first.
        $old = $path === '/' ? '/?'.Arr::query(Arr::only($request->query(), Redirect::QUERIES)) : '';
        $redirect = preg_match(Redirect::QUERY, $old) === 1 ? Redirect::at($old) : null;
        $page = $redirect === null ? Page::query()->where('path', $path)->whereNotNull('published_at')->first() : null;

        if ($page === null) {
            $redirect ??= Redirect::at($path);
        }

        if ($page === null && $redirect === null && ($source = $this->markdownSource($path)) !== null) {
            return $this->public->markdown($source);
        }

        if ($redirect?->page !== null) {
            $query = $redirect->path === $old ? Arr::query(Arr::except($request->query(), Redirect::QUERIES)) : $request->server->getString('QUERY_STRING');

            // The browser asks each time: with a 301 it remembers, a page that moves back would send it round in circles.
            // The address has no host, because the one of the request is chosen by whoever sends it.
            return (new RedirectResponse($redirect->page->path.($query === '' ? '' : "?$query"), 301))->setCache(['private' => true, 'no_cache' => true]);
        }

        $missing = $redirect === null ? 404 : 410;

        // An address of the panel that does not exist gets the error page of the panel.
        abort_if($page === null && ($request->is('admin/*', 'settings/*') || $request->expectsJson()), $missing);

        if ($page === null) {
            $site = Site::current();

            return $missing === 404 && $request->routeIs('home') ? $this->placeholder($request, $site) : $this->notFound($request, $site->in($site->languageOf($path)), $missing);
        }

        return $this->public->show($request, $page);
    }

    /**
     * The public page that "/about.md" is the Markdown of. No path of a page has a dot, and the home page is "/index.md".
     */
    private function markdownSource(string $path): ?Page
    {
        if (preg_match('~^(/.+)\.md$~D', $path, $match) !== 1 || ! Site::current()->offersMarkdown()) {
            return null;
        }

        return Page::query()->where('path', $match[1] === '/index' ? '/' : $match[1])->whereNotNull('published_at')->where('noindex', false)->first();
    }

    private function placeholder(Request $request, Site $site): Response
    {
        $response = Inertia::render('site/placeholder', [
            'title' => $site->name,
            'canOpenPanel' => $request->user()?->isApproved() === true,
        ])->withViewData([...$this->public->look($site), 'title' => $site->name, 'language' => $site->language, 'noindex' => $site->discourage_search])->toResponse($request);

        return $this->public->robots($response, $site->discourage_search);
    }

    /**
     * @param  Site  $site  in the language of the pages near this address
     * @param  404|410  $status  410 for a page that was removed on purpose
     */
    private function notFound(Request $request, Site $site, int $status): Response
    {
        $path = Redirect::form($request->path());

        // Such as that of a file of a module that is off: whoever lists the addresses must not learn it.
        if ($status === 404 && $path !== null && ! Redirect::mayHoldSecret($path)) {
            // What listens does not decide what the visitor gets.
            rescue(fn () => AddressNotFound::dispatch($path), fn (Throwable $exception) => Theme::hourly('address-not-found', fn () => report($exception)), report: false);
        }

        ['words' => $words, 'lang' => $lang] = $this->public->words($status === 410 ? 'gone' : 'not_found', $site);
        $title = "{$words['title']} · $site->name";
        $blocks = $this->frame->of($site, runs: true);

        $response = Inertia::render('site/not-found', [
            'title' => $title,
            'words' => $words,
            'lang' => $lang,
            'home' => Site::home($site->language),
            'skip' => $this->public->words('skip', $site),
            ...$blocks,
            'images' => (object) Media::images($blocks, $site->language),
        ])->withViewData([...$this->public->look($site), 'title' => $title, 'language' => $site->language, 'noindex' => true, 'code' => PublicPage::code([...$blocks['header'], ...$blocks['footer']])])->toResponse($request);

        return $this->public->robots($response->setStatusCode($status), true);
    }
}
