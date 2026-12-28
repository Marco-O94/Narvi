<?php

namespace App;

use App\Models\Media;
use App\Models\Page;
use Generator;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Vite;
use Inertia\Inertia;
use InvalidArgumentException;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Pages\Markdown;
use stdClass;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use UnexpectedValueException;

/**
 * What every page of the public site has around its content: header, footer, theme, meta tags, structured data, language. A
 * route of a module answers with it too.
 */
final readonly class PublicPage
{
    /** The characters of props, about ten lines of text, after which an image is likely below what a visitor sees first. */
    private const int LEAD_WITHIN = 1000;

    /** In pixels. A narrower image of a markup block is a mark or a decoration beside what is seen first. */
    private const int LEAD_WIDTH = 480;

    public function __construct(
        private BlockRegistry $registry,
        private SiteFrame $frame,
        private LiveData $liveData,
        private StructuredData $structuredData,
        private Modules $modules,
        private Measurement $measurement,
        private LanguageLinks $languages,
    ) {}

    /**
     * The page as visitors see it, whether or not it is public.
     *
     * @param  Page  $page  a module gives one that is not stored: new Page(['path' => ..., 'title' => ..., 'blocks' => ...]). Without a "language" it is in
     *                      that of its path: see Site::languageOf()
     * @param  string|null  $component  the page of a module that draws the content, such as "modules/shop/site/product". It also gets "blocks"
     * @param  array<string, mixed>  $props  for the component
     * @param  string|null  $lead  the address of the image that the component shows first. For blocks it is found
     * @param  list<array<string, mixed>>  $structuredData  nodes of schema.org about this page, each with its "@type"
     * @param  bool  $measured  false for a page whose address or content belongs to one visitor, such as that of an order: no tool is loaded there
     * @param  bool  $isExample  the blocks are the example of one block, and not those of a page
     */
    public function show(Request $request, Page $page, ?string $component = null, array $props = [], ?string $lead = null, array $structuredData = [], bool $measured = true, bool $isExample = false): Response
    {
        // The browser draws no layout of the panel and loads the blocks only for these.
        if ($component !== null && preg_match('~^modules/[^/]+/site/~', $component) !== 1) {
            throw new InvalidArgumentException("The page \"$component\" of a module is public only in its directory \"site\".");
        }

        $main = Site::current();
        $site = $this->siteOf($page, $main);
        $title = $page->seo_title ?? ($page->path === '/' && $page->title === $site->name ? $site->name : "$page->title · $site->name");
        $description = in_array($page->description, [null, ''], true) ? $site->description : $page->description;
        $noindex = $page->noindex || $site->discourage_search;
        // A preview has the session of who looks, so no code that came in at runtime runs there.
        $runs = ! $request->is('admin/*');
        // The example of a block and what the page of a module draws are no content of a page.
        ['before' => $before, 'after' => $after] = $isExample || $component !== null ? ['before' => [], 'after' => []] : $this->frame->around($page);
        $blocks = [
            ...$page->layout === 'blank' ? ['header' => [], 'footer' => []] : $this->frame->of($site, $page, $runs),
            'blocks' => $this->liveData->expand([...$before, ...$this->frame->validBlocks($isExample ? "example \"$page->title\"" : "page $page->path", $page->blocks, $isExample), ...$after], $site->language, $page, $runs),
        ];
        // A list in pages has an address for each: the first one is not that of the others.
        $number = self::pageShown($blocks['blocks']);
        $images = Media::images($blocks, $site->language, $props);
        // An image restored from the history may have been deleted since.
        $image = Media::findBySrc($page->share_image) ?? Media::findBySrc($site->share_image);
        $url = Site::url($page->path).($number > 1 ? "?page=$number" : '');
        $lead = $component === null ? $this->firstImage(array_slice($blocks['blocks'], 0, 1), $images) : $lead;
        // What is under /admin is a preview, and nobody visits it.
        $measurement = $request->is('admin/*') || ! $measured ? null : $this->measurement->forPage();

        // In place of the choice of the visitor: the server draws the page in it, and the browser keeps it.
        $appearance = $page->appearance === 'auto' ? [] : ['appearance' => $page->appearance];

        $own = [
            'title' => $title,
            'description' => $description,
            ...$blocks,
            'images' => (object) $images,
            'lead' => $lead,
            'skip' => $this->words('skip', $site),
            'alsoIn' => $page->layout === 'blank' || $request->is('admin/*') ? null : $this->alsoIn($page, $site, $main),
            ...$measurement === null ? [] : ['measurement' => $measurement],
            ...$appearance,
        ];

        if (($taken = array_intersect_key($props, $own + ['measurement' => [], 'appearance' => ''])) !== []) {
            throw new InvalidArgumentException('Every public page has these props, so a module cannot send its own: '.implode(', ', array_keys($taken)).'.');
        }

        $response = Inertia::render($component ?? 'site/page', [...$props, ...$own])->withViewData([
            ...$this->look($site, $page->look($site)),
            ...$appearance,
            // The same candidates and sizes as BlockImage writes, or the browser may download two files.
            'lead' => $lead === null ? null : [
                'src' => $lead,
                'sizes' => $images[$lead]['sizes'] ?? '100vw',
                'srcset' => implode(', ', array_map(fn (array $variant): string => "{$variant['src']} {$variant['width']}w", $images[$lead]['variants'] ?? [])),
            ],
            'title' => $title,
            'description' => $description,
            'language' => $site->language,
            'noindex' => $noindex,
            'alternates' => $number > 1 ? [] : $this->languages->alternates($page, $main),
            'share' => [
                'title' => $page->seo_title ?? $page->title,
                'site' => $site->name,
                'url' => $url,
                // Open Graph names a language with a country, and only such a tag says which. A site with one language needs none.
                'locale' => (array) $main->languages !== [] && preg_match('/^([a-z]{2,3})-(?:[a-z]{4}-)?([a-z]{2})$/i', $site->language, $tag) === 1 ? strtolower($tag[1]).'_'.strtoupper($tag[2]) : null,
                'image' => $image,
            ],
            'head' => $this->head($page, $site),
            'code' => self::code(array_merge(...array_values($blocks))),
            'structuredData' => $noindex ? null : $this->structuredData->json($page, $site, $url, $description, $image, $structuredData),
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

    /**
     * The content of a page as Markdown, inside its template and without the header and the footer, for a reader that is not a browser. Whoever calls it
     * looks at Site::offersMarkdown() and at the "noindex" of the page first.
     *
     * @param  Page  $page  as for show(). A module calls it for a page that it shows with blocks
     */
    public function markdown(Page $page): Response
    {
        $language = $this->siteOf($page, Site::current())->language;
        ['before' => $before, 'after' => $after] = $this->frame->around($page);
        $markdown = (new Markdown($this->registry))->of($page->title, $this->liveData->expand([...$before, ...$this->frame->validBlocks("page $page->path", $page->blocks), ...$after], $language, $page));

        return response($markdown)
            ->header('Content-Type', 'text/markdown; charset=UTF-8')
            ->header('Content-Language', $language)
            // So that search engines show the page, and not a second copy of its text.
            ->header('X-Robots-Tag', 'noindex')
            ->header('Link', '<'.Site::url($page->path).'>; rel="canonical"')
            ->setCache(['private' => true, 'no_cache' => true]);
    }

    /**
     * The site in the language of a page, also one that a module does not store.
     */
    private function siteOf(Page $page, Site $site): Site
    {
        if (! $page->exists && ! array_key_exists('language', $page->getAttributes())) {
            $page->language = $site->languageOf($page->path);
        }

        return $site->in($page->language);
    }

    /**
     * What the browser needs to tell a visitor that the page is also in a language that they prefer. It alone decides, so that everybody gets the same
     * answer from the server.
     *
     * @param  Site  $site  in the language of the page
     * @return array{words: mixed, lang: 'en'|null, language: string, versions: list<array{language: string, name: string, href: string}>}|null null when it is in no other
     */
    private function alsoIn(Page $page, Site $site, Site $main): ?array
    {
        $versions = array_diff_key($this->languages->versions($page, $main), [$site->language => null]);

        return $versions === [] ? null : [
            ...$this->words('also_in', $site),
            'language' => $site->language,
            'versions' => array_map(fn (string $language, string $path): array => ['language' => $language, 'name' => Languages::ownName($language), 'href' => $path], array_keys($versions), $versions),
        ];
    }

    /**
     * Words of lang/<language>/site.php. They are in English, and say so, when there are none in the language of the site.
     *
     * @param  Site  $site  in the language of the page: see Site::in()
     * @return array{words: mixed, lang: 'en'|null}
     */
    public function words(string $key, Site $site): array
    {
        $language = strtolower(explode('-', $site->language)[0]);
        $isTranslated = Lang::hasForLocale("site.$key", $language);

        return ['words' => Lang::get("site.$key", [], $isTranslated ? $language : 'en'), 'lang' => $isTranslated ? null : 'en'];
    }

    /**
     * What a form says when it refuses something, by the rule, in the language of the page that the visitor sent it from. For messages()
     * of the request of a module.
     *
     * @return array<string, string> "required", "email", "max" and "too_many"
     */
    public function formMessages(): array
    {
        $site = Site::current();

        return $this->words('form', $site->in($site->languageOf(url()->previousPath())))['words'];
    }

    /**
     * What every public page has in its head.
     *
     * @param  stdClass|null  $theme  for a page with one of its own
     * @return array{theme: string, fonts: Htmlable, icon: Media|null, verification: array<string, string|null>}
     */
    public function look(Site $site, ?stdClass $theme = null): array
    {
        $theme ??= $site->theme;

        return [
            'theme' => Theme::css($theme),
            // An image restored from the history may have been deleted since.
            'icon' => Media::findBySrc($site->icon),
            'verification' => ['google-site-verification' => $site->google_verification, 'msvalidate.01' => $site->bing_verification],
            // A build older than the code does not have every font. The text then shows in one of the system.
            'fonts' => rescue(fn (): Htmlable => Vite::fonts(Theme::fonts($theme)), function (Throwable $exception): Htmlable {
                Theme::hourly('fonts', fn () => report($exception));

                return Vite::fonts();
            }, report: false),
        ];
    }

    /**
     * The same answer as the meta tag, for a reader that does not parse the page.
     */
    public function robots(Response $response, bool $noindex): Response
    {
        if ($noindex) {
            $response->headers->set('X-Robots-Tag', 'noindex');
        }

        return $response;
    }

    /**
     * What the modules add to the head.
     *
     * @param  Site  $site  in the language of the page
     * @return array{properties: array<string, string>, feeds: array<string, string>}
     */
    private function head(Page $page, Site $site): array
    {
        $head = ['properties' => ['og:type' => 'website'], 'feeds' => []];

        foreach ($this->modules->head as $module => $add) {
            try {
                ['properties' => $properties, 'feeds' => $feeds] = $add($page, $site) + ['properties' => [], 'feeds' => []];

                // The other names of Open Graph are written here, and twice they would contradict each other.
                if (($taken = preg_grep('~^(og:type|(?!og:)[a-z]+(:[a-z_]+)+)$~D', array_keys($properties), PREG_GREP_INVERT)) !== []) {
                    throw new UnexpectedValueException("The module \"$module\" cannot add these properties to a page: ".implode(', ', (array) $taken).'.');
                }

                $head = ['properties' => [...$head['properties'], ...$properties], 'feeds' => [...$head['feeds'], ...$feeds]];
            } catch (Throwable $exception) {
                Theme::hourly("head-$module", fn () => report($exception));
            }
        }

        return $head;
    }

    /**
     * The files of the blocks whose code came in at runtime, for the head: the browser gets them with the scripts of the page, and what stands in
     * their place is there for as short as it can.
     *
     * @param  list<stdClass>  $blocks  expanded
     * @return list<string>
     */
    public static function code(array $blocks): array
    {
        return array_values(array_unique(array_merge([], ...array_map(fn (stdClass $block): array => [...isset($block->file) ? [$block->file] : [], ...self::code($block->children)], $blocks))));
    }

    /**
     * The "page" that a source answered, when a block shows a part of a long list.
     *
     * @param  list<stdClass>  $blocks
     */
    private static function pageShown(array $blocks): int
    {
        return array_reduce($blocks, fn (int $number, stdClass $block): int => max(
            $number,
            is_int($block->data->page ?? null) ? $block->data->page : 1,
            self::pageShown($block->children),
        ), 1);
    }

    /**
     * The address of the first image in these blocks, in the order in which a visitor reads them. Null when too much comes
     * before it: loading it at once would then only delay what is seen first.
     *
     * @param  list<stdClass>  $blocks  with composites expanded
     * @param  array<string, array<string, mixed>>  $images  from Media::images(). That of a markup block gets its "sizes", for the browser too
     */
    private function firstImage(array $blocks, array &$images): ?string
    {
        $before = 0;

        foreach (self::shownFirst($blocks) as $block) {
            $definition = $this->registry->blocks[$block->type] ?? null;
            $image = isset($block->drawing)
                ? self::largestDrawn($block, $images)
                : self::imageIn($block->props, $definition->props ?? null) ?? self::imageIn($block->data ?? null, $definition->data->schema ?? null, isData: true);
            $before += mb_strlen((string) json_encode([$block->props, $block->data ?? null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            if ($image !== null || $before > self::LEAD_WITHIN) {
                return $image;
            }
        }

        return null;
    }

    /**
     * These blocks and those inside them, one after the other, without the tabs and the windows that are closed when the page opens.
     *
     * @param  list<stdClass>  $blocks
     * @return Generator<stdClass>
     */
    private static function shownFirst(array $blocks): Generator
    {
        foreach ($blocks as $block) {
            yield $block;
            yield from self::shownFirst(match ($block->type) {
                'core/tabs' => array_slice($block->children, 0, 1),
                'core/dialog' => [],
                default => $block->children,
            });
        }
    }

    /**
     * Of a markup block the largest image that it shows once, because the order says little where parts overlap. One that repeats is a pattern, and one of the
     * style is not loaded by BlockImage.
     *
     * @param  array<string, array<string, mixed>>  $images
     */
    private static function largestDrawn(stdClass $block, array &$images): ?string
    {
        $shown = [];
        $look = function (array $nodes) use (&$look, &$shown): void {
            foreach ($nodes as $node) {
                if ($node instanceof stdClass && isset($node->tag)) {
                    $shown[] = $node->tag === 'img' ? (object) [...(array) $node->attributes->src, 'frame' => $node->frame ?? []] : null;
                    $look($node->children);
                }
            }
        };
        $look($block->drawing->nodes);
        $shown = array_filter($shown);
        $times = array_count_values(array_column($shown, 'prop'));
        $sizes = [];
        $frames = [];

        foreach ($shown as $prop) {
            $src = $block->props->{$prop->prop} ?? $prop->default ?? null;

            if ($times[$prop->prop] === 1 && isset($images[$src]) && $images[$src]['width'] >= self::LEAD_WIDTH) {
                $sizes[$src] = $images[$src]['width'] * $images[$src]['height'];
                $frames[$src] = $prop->frame;
            }
        }

        if ($sizes === []) {
            return null;
        }

        $src = (string) array_search(max($sizes), $sizes, true);

        if ($frames[$src] !== []) {
            // One that fills a frame is drawn as wide as the height of the frame asks.
            $ratio = round($images[$src]['width'] / $images[$src]['height'], 4);
            $images[$src]['sizes'] = implode(', ', array_map(fn (array $frame): string => trim("$frame[0] ".($frame[1] === null ? '100vw' : "max(100vw, calc($ratio * ($frame[1])))")), $frames[$src]));
        }

        return $src;
    }

    /**
     * @param  bool  $isData  what the source of a block answered: an image with the role "none" there is small beside a text, such as a face
     */
    private static function imageIn(mixed $value, ?stdClass $schema, bool $isData = false): ?string
    {
        if ($isData && ($schema->role ?? null) === 'none') {
            return null;
        }

        if (is_string($value)) {
            return ($schema->format ?? null) === 'image' ? $value : null;
        }

        foreach (is_array($value) || $value instanceof stdClass ? (array) $value : [] as $name => $item) {
            $image = self::imageIn($item, is_array($value) ? $schema->items ?? null : $schema->properties->{$name} ?? null, $isData);

            if ($image !== null) {
                return $image;
            }
        }

        return null;
    }
}
