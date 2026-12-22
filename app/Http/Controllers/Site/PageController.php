<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Models\Page;
use App\Models\Redirect;
use App\Site;
use App\Theme;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Vite;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Pages\PageValidator;
use stdClass;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class PageController extends Controller
{
    public function __construct(private readonly PageValidator $validator, private readonly BlockRegistry $registry) {}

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
            ...$this->frame($site),
            'blocks' => array_map($this->registry->expand(...), $this->validBlocks("page $page->path", $page->blocks)),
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
        $blocks = $this->frame($site);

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

    /**
     * @return array{header: list<stdClass>, footer: list<stdClass>}
     */
    private function frame(Site $site): array
    {
        return [
            'header' => array_map($this->registry->expand(...), $this->validBlocks('header', $site->header)),
            'footer' => array_map($this->registry->expand(...), $this->validBlocks('footer', $site->footer)),
        ];
    }

    /**
     * The blocks that are still valid: one may have been changed or removed since they were saved,
     * and losing one block is better for a visitor than losing the page.
     *
     * @param  string  $owner  where the blocks are stored, for the log
     * @param  list<stdClass>  $blocks
     * @return list<stdClass>
     */
    private function validBlocks(string $owner, array $blocks): array
    {
        $violations = $this->validator->check($blocks);

        if ($violations === []) {
            return $blocks;
        }

        Log::error("The $owner has blocks that are not valid, left out of the public site.", ['violations' => $violations]);

        return array_values(array_filter(
            $blocks,
            fn (int $index): bool => ! array_any(
                $violations,
                fn ($violation): bool => $violation->path === '' || str_starts_with($violation->path.'/', "/$index/"),
            ),
            ARRAY_FILTER_USE_KEY,
        ));
    }
}
