<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Models\Page;
use App\Models\Redirect;
use App\Site;
use App\SiteFrame;
use App\Theme;
use Generator;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Vite;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Blocks\BlockRegistry;
use stdClass;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class PageController extends Controller
{
    /** The characters of props, about ten lines of text, after which an image is likely below what a visitor sees first. */
    private const int LEAD_WITHIN = 1000;

    public function __construct(private readonly BlockRegistry $registry, private readonly SiteFrame $frame) {}

    /**
     * Show the published page at the requested path.
     */
    public function __invoke(Request $request): Response|SymfonyResponse
    {
        $path = '/'.ltrim($request->path(), '/');
        // An old site may have had a page at "/?p=12", and "/" has one of its own: only here a redirect comes first.
        $old = $path === '/' ? '/?'.Arr::query(Arr::only($request->query(), Redirect::QUERIES)) : '';
        $redirect = preg_match(Redirect::QUERY, $old) === 1 ? Redirect::at($old) : null;
        $page = $redirect === null ? Page::query()->where('path', $path)->whereNotNull('published_at')->first() : null;

        if ($page === null) {
            $redirect ??= Redirect::at($path);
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

        $site = Site::current();

        if ($page === null) {
            return $missing === 404 && $request->routeIs('home') ? $this->placeholder($request, $site) : $this->notFound($request, $site, $missing);
        }

        $title = $page->seo_title ?? ($page->path === '/' && $page->title === $site->name ? $site->name : "$page->title · $site->name");
        $description = in_array($page->description, [null, ''], true) ? $site->description : $page->description;
        $noindex = $page->noindex || $site->discourage_search;
        $blocks = [
            ...$page->layout === 'blank' ? ['header' => [], 'footer' => []] : $this->frame->of($site),
            'blocks' => array_map($this->registry->expand(...), $this->frame->validBlocks("page $page->path", $page->blocks)),
        ];
        $images = Media::images($blocks, $site->language);
        $lead = $this->firstImage(array_slice($blocks['blocks'], 0, 1));

        $response = Inertia::render('site/page', [
            'title' => $title,
            'description' => $description,
            ...$blocks,
            'images' => (object) $images,
            'lead' => $lead,
            'skip' => $this->words('skip', $site),
        ])->withViewData([
            ...$this->look($site),
            // The same candidates as BlockImage writes, or the browser may download two files.
            'lead' => $lead === null ? null : [
                'src' => $lead,
                'srcset' => implode(', ', array_map(fn (array $variant): string => "{$variant['src']} {$variant['width']}w", $images[$lead]['variants'] ?? [])),
            ],
            'title' => $title,
            'description' => $description,
            'language' => $site->language,
            'noindex' => $noindex,
            'share' => [
                'title' => $page->seo_title ?? $page->title,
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

    /**
     * @param  404|410  $status  410 for a page that was removed on purpose
     */
    private function notFound(Request $request, Site $site, int $status): SymfonyResponse
    {
        ['words' => $words, 'lang' => $lang] = $this->words($status === 410 ? 'gone' : 'not_found', $site);
        $title = "{$words['title']} · $site->name";
        $blocks = $this->frame->of($site);

        $response = Inertia::render('site/not-found', [
            'title' => $title,
            'words' => $words,
            'lang' => $lang,
            'skip' => $this->words('skip', $site),
            ...$blocks,
            'images' => (object) Media::images($blocks, $site->language),
        ])->withViewData([...$this->look($site), 'title' => $title, 'language' => $site->language, 'noindex' => true])->toResponse($request);

        return $this->robots($response->setStatusCode($status), true);
    }

    /**
     * Words of lang/<language>/site.php. They are in English, and say so, when there are none in the language of the site.
     *
     * @return array{words: mixed, lang: 'en'|null}
     */
    private function words(string $key, Site $site): array
    {
        $language = strtolower(explode('-', $site->language)[0]);
        $isTranslated = Lang::hasForLocale("site.$key", $language);

        return ['words' => Lang::get("site.$key", [], $isTranslated ? $language : 'en'), 'lang' => $isTranslated ? null : 'en'];
    }

    /**
     * The address of the first image in these blocks, in the order in which a visitor reads them. Null when too much comes
     * before it: loading it at once would then only delay what is seen first.
     *
     * @param  list<stdClass>  $blocks  with composites expanded
     */
    private function firstImage(array $blocks): ?string
    {
        $before = 0;

        foreach (self::shownFirst($blocks) as $block) {
            $image = self::imageIn($block->props, $this->registry->blocks[$block->type]->props);
            $before += mb_strlen((string) json_encode($block->props, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            if ($image !== null || $before > self::LEAD_WITHIN) {
                return $image;
            }
        }

        return null;
    }

    /**
     * These blocks and those inside them, one after the other, without the tabs that are closed when the page opens.
     *
     * @param  list<stdClass>  $blocks
     * @return Generator<stdClass>
     */
    private static function shownFirst(array $blocks): Generator
    {
        foreach ($blocks as $block) {
            yield $block;
            yield from self::shownFirst($block->type === 'core/tabs' ? array_slice($block->children, 0, 1) : $block->children);
        }
    }

    private static function imageIn(mixed $value, ?stdClass $schema): ?string
    {
        if (is_string($value)) {
            return ($schema->format ?? null) === 'image' ? $value : null;
        }

        foreach (is_array($value) || $value instanceof stdClass ? (array) $value : [] as $name => $item) {
            $image = self::imageIn($item, is_array($value) ? $schema->items ?? null : $schema->properties->{$name} ?? null);

            if ($image !== null) {
                return $image;
            }
        }

        return null;
    }

    /**
     * What every public page has in its head.
     *
     * @return array{theme: string, fonts: Htmlable, icon: Media|null, verification: array<string, string|null>}
     */
    private function look(Site $site): array
    {
        return [
            'theme' => Theme::css($site->theme),
            // An image restored from the history may have been deleted since.
            'icon' => Media::findBySrc($site->icon),
            'verification' => ['google-site-verification' => $site->google_verification, 'msvalidate.01' => $site->bing_verification],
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
