<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Models\Page;
use App\Models\Redirect;
use App\Site;
use App\SiteFrame;
use App\Theme;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Blocks\BlockRegistry;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class PageController extends Controller
{
    public function __construct(private readonly BlockRegistry $registry, private readonly SiteFrame $frame) {}

    /**
     * Show the published page at the requested path.
     */
    public function __invoke(Request $request): Response|SymfonyResponse
    {
        $path = '/'.ltrim($request->path(), '/');
        $page = Page::query()->where('path', $path)->whereNotNull('published_at')->first();

        if ($page === null && ($target = Redirect::target($path)) !== null) {
            $query = $request->server->getString('QUERY_STRING');

            // The browser asks each time: with a 301 it remembers, a page that moves back would send it round in circles.
            // The address has no host, because the one of the request is chosen by whoever sends it.
            return (new RedirectResponse($target.($query === '' ? '' : "?$query"), 301))->setCache(['private' => true, 'no_cache' => true]);
        }

        // An address of the panel that does not exist gets the error page of the panel.
        abort_if($page === null && ($request->is('admin/*', 'settings/*') || $request->expectsJson()), 404);

        $site = Site::current();

        if ($page === null) {
            return $request->routeIs('home') ? $this->placeholder($request, $site) : $this->notFound($request, $site);
        }

        $title = $page->path === '/' && $page->title === $site->name ? $site->name : "$page->title · $site->name";
        $description = in_array($page->description, [null, ''], true) ? $site->description : $page->description;
        $noindex = $page->noindex || $site->discourage_search;
        $blocks = [
            ...$page->layout === 'blank' ? ['header' => [], 'footer' => []] : $this->frame->of($site),
            'blocks' => array_map($this->registry->expand(...), $this->frame->validBlocks("page $page->path", $page->blocks)),
        ];

        $response = Inertia::render('site/page', [
            'title' => $title,
            'description' => $description,
            ...$blocks,
            'images' => (object) Media::images($blocks),
        ])->withViewData([
            ...$this->look($site),
            'title' => $title,
            'description' => $description,
            'language' => $site->language,
            'noindex' => $noindex,
            'share' => [
                'title' => $page->title,
                'site' => $site->name,
                'url' => Site::url($page->path),
                // An image restored from the history may have been deleted since.
                'image' => Media::findBySrc($page->share_image) ?? Media::findBySrc($site->share_image),
            ],
        ])->toResponse($request);

        $this->robots($response, $noindex);

        // Only the browser of the visitor may keep it, and it asks each time: the props hold what is of one session, such
        // as the errors of a form.
        if ($request->user() === null) {
            $response->setCache(['private' => true, 'no_cache' => true, 'etag' => hash('xxh128', (string) $response->getContent())]);
            // Apache adds "-gzip" to the tag of a page it compresses, and does not take it off again.
            $request->headers->set('If-None-Match', preg_replace('/-(gzip|br)"/', '"', (string) $request->headers->get('If-None-Match')));
            $response->isNotModified($request);
        }

        return $response;
    }

    private function placeholder(Request $request, Site $site): SymfonyResponse
    {
        $response = Inertia::render('site/placeholder', [
            'title' => $site->name,
            'canOpenPanel' => $request->user()?->isApproved() === true,
        ])->withViewData([...$this->look($site), 'title' => $site->name, 'language' => $site->language, 'noindex' => $site->discourage_search])->toResponse($request);

        return $this->robots($response, $site->discourage_search);
    }

    private function notFound(Request $request, Site $site): SymfonyResponse
    {
        $title = "Page not found · $site->name";
        $blocks = $this->frame->of($site);

        $response = Inertia::render('site/not-found', [
            'title' => $title,
            ...$blocks,
            'images' => (object) Media::images($blocks),
        ])->withViewData([...$this->look($site), 'title' => $title, 'language' => $site->language, 'noindex' => true])->toResponse($request);

        return $this->robots($response->setStatusCode(404), true);
    }

    /**
     * @return array{theme: string, fonts: Htmlable}
     */
    private function look(Site $site): array
    {
        return [
            'theme' => Theme::css($site->theme),
            // A build older than the code does not have every font. The text then shows in one of the system.
            'fonts' => rescue(fn (): Htmlable => Vite::fonts(Theme::fonts($site->theme)), function (Throwable $exception): Htmlable {
                Theme::hourly('fonts', fn () => report($exception));

                return Vite::fonts();
            }, report: false),
        ];
    }

    /**
     * The same answer as the meta tag, for a reader that does not parse the page.
     */
    private function robots(SymfonyResponse $response, bool $noindex): SymfonyResponse
    {
        if ($noindex) {
            $response->headers->set('X-Robots-Tag', 'noindex');
        }

        return $response;
    }
}
