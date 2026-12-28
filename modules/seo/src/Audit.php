<?php

namespace Narvi\Seo;

use App\LanguageLinks;
use App\Models\Page;
use App\Models\Redirect;
use App\PageWarnings;
use App\Rules\PagePath;
use App\Site;
use App\SiteFrame;
use App\Theme;
use Illuminate\Support\Str;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\Sections;
use stdClass;
use Throwable;

/**
 * What to improve on the published pages, read again each time. Without a score: a number would be what people write for.
 */
final class Audit
{
    private Auditing $found;

    /** @var list<array{link: string, at: string, file: string, page: Page|null}> */
    private array $links = [];

    /** @var array<string, true> the places in the templates where a heading skips a level */
    private array $skipped = [];

    public function __construct(private readonly BlockRegistry $registry, private readonly SiteFrame $frame, private readonly LanguageLinks $languages) {}

    /**
     * @return list<array{file: string, path: string, rule: string, message: string, found: mixed, page_id: int|null, question: bool, name: string|null, text: string|null}>
     */
    public function run(): array
    {
        $this->found = new Auditing;
        $this->links = [];
        $this->skipped = [];
        $site = Site::current();
        $business = Business::current();
        $pages = [];

        foreach ($site->lists() as $part => $blocks) {
            if (! str_starts_with($part, 'template ')) {
                $this->read($part, $blocks);
            }
        }

        // Only there it is around every page, and not in the blocks of one or in a template.
        $changesLanguage = isset($this->found->types['core/language-switch']);

        // Asked and read once for all the pages.
        $inside = $this->frame->templatesOf(Page::query()->whereNotNull('published_at')->get(['id', 'layout'])->keyBy('id')->all());
        $around = [];

        // One that is around no public page leads nowhere.
        foreach (array_unique($inside) as $name) {
            $around[$name] = $this->readTemplate($name, $site);
        }

        foreach (Page::query()->whereNotNull('published_at')->orderBy('path')->select(['id', 'path', 'title', 'seo_title', 'description', 'noindex', 'language', 'translation_group', 'blocks'])->cursor() as $page) {
            $headings = array_map(fn (array $heading): array => [...$heading, null], $this->read("page $page->path", $page->blocks, $page));
            [$before, $after] = $around[$inside[$page->id] ?? ''] ?? [[], []];
            $this->headings($page, [...$before, ...$headings, ...$after]);
            // A site of a thousand pages: only the texts stay.
            $pages[$page->path] = $page->setRawAttributes(array_diff_key($page->getAttributes(), ['blocks' => null]));
        }

        $listed = array_filter($pages, fn (Page $page): bool => ! $page->noindex);
        $this->texts($listed);
        $this->followLinks($pages);
        $this->reviews();

        try {
            event($this->found);
        } catch (Throwable $exception) {
            Theme::hourly('seo-audit', fn () => report($exception));
            $this->found->add(new Violation('site', '', 'module', __('A check that another module adds did not work, so its part is missing here. The log of the application says why.')));
        }

        $this->contacts($business);

        // Where visitors can change language, who finds one version of a page finds the others.
        if ($changesLanguage) {
            $reached = array_filter($pages, fn (Page $page): bool => $page->path === '/' || isset($this->found->linked[$page->path]));
            $groups = array_map(fn (Page $page): string => $page->group(), $reached);
            $listed = array_filter($listed, fn (Page $page): bool => ! in_array($page->group(), $groups, true));
        }

        foreach ($listed as $path => $page) {
            if ($path !== '/' && ! isset($this->found->linked[$path])) {
                $this->say($page, 'orphan', 'No other page links to this one, and neither do the header and the footer, so visitors do not find it. Link to it from a page on the same subject.',
                    __('No page links here'), __('Neither do the header and the footer, so visitors do not find it. Link to it from a page on the same subject.'));
            }
        }

        // What is about the whole site first, then page by page.
        return array_values(collect($this->found->findings)->sortBy([
            fn (array $a, array $b): int => str_starts_with($a['file'], 'page ') <=> str_starts_with($b['file'], 'page '),
            ['file', 'asc'],
            ['question', 'asc'],
        ])->all());
    }

    /**
     * @param  list<stdClass>  $blocks
     * @return list<array{int, string}> the headings
     */
    private function read(string $file, array $blocks, ?Page $page = null): array
    {
        $content = PageWarnings::read($this->frame->validBlocks($file, $blocks), $this->registry);

        foreach ($content['links'] as [$link, $at]) {
            $this->links[] = ['link' => $link, 'at' => $at, 'file' => $file, 'page' => $page];
        }

        $this->found->shown($content['types']);

        foreach ($content['emptyAlts'] as $at) {
            $this->found->add(new Violation($file, $at, 'alt', __('Is this image only decoration? Its alternative text is empty, so who cannot see it is not told that it is there. If it shows something, say what.')), $page?->id, isQuestion: true);
        }

        return $content['headings'];
    }

    /**
     * @param  string  $name  one of Modules::templates()
     * @return array{list<array{int, string, string}>, list<array{int, string, string}>} the headings above the content of the page and those below it, each with the template as its place
     */
    private function readTemplate(string $name, Site $site): array
    {
        $file = "template $name";
        $blocks = $this->frame->validBlocks($file, $this->frame->templateBlocks($name, $site));
        $content = array_search(Sections::CONTENT, array_column($blocks, 'type'), true);
        $parts = [[], []];

        foreach ($this->read($file, $blocks) as [$level, $at]) {
            $parts[$content !== false && (int) explode('/', $at)[1] > $content ? 1 : 0][] = [$level, $at, $file];
        }

        return $parts;
    }

    /**
     * @param  list<array{int, string, string|null}>  $headings  with the template that holds each, null for one of the page
     */
    private function headings(Page $page, array $headings): void
    {
        if (! in_array(1, array_column($headings, 0), true)) {
            $this->say($page, 'heading', 'The page has no heading of level 1. Add one at the top that says what the page is about.', __('No heading of level 1'), __('Add one at the top that says what the page is about.'));
        }

        $previous = null;

        foreach ($headings as [$level, $at, $template]) {
            // One of a template is the same on every page inside it.
            if ($previous !== null && $level > $previous + 1 && ($template === null || ! isset($this->skipped[$template.$at]))) {
                $this->skipped += $template === null ? [] : [$template.$at => true];
                $this->say($template ?? $page, 'heading', "This heading has level $level and the one before it level $previous. Do not skip a level: use level ".($previous + 1).', or add the heading that is missing between the two.',
                    __('A heading skips a level'), __('Level :level comes after level :previous. Use level :next, or add the heading that is missing between the two.', ['level' => $level, 'previous' => $previous, 'next' => $previous + 1]), $at, $level);
            }

            $previous = $level;
        }
    }

    /**
     * @param  array<string, Page>  $pages  by path, those that search engines may list
     */
    private function texts(array $pages): void
    {
        $same = [];

        foreach ($pages as $path => $page) {
            foreach (['title' => $page->seo_title ?? $page->title, 'description' => $page->description ?? ''] as $rule => $text) {
                if (trim($text) !== '') {
                    // The same name may be right in two languages.
                    $same[$rule]["$page->language ".Str::lower(Str::squish($text))][] = $path;
                } else {
                    $this->say($page, $rule, "The page has no $rule of its own. Write one or two sentences on what a visitor finds there.", $rule === 'title' ? __('No title of its own') : __('No description of its own'), __('Write one or two sentences on what a visitor finds there.'));
                }
            }
        }

        foreach ($same as $rule => $texts) {
            foreach (array_filter($texts, fn (array $paths): bool => count($paths) > 1) as $paths) {
                foreach ($paths as $path) {
                    $other = $paths[0] === $path ? $paths[1] : $paths[0];
                    $more = count($paths) > 2 ? ' and '.(count($paths) - 2).' more' : '';
                    $this->say($pages[$path], $rule, "The page \"$other\"$more ".($more === '' ? 'has' : 'have')." the same $rule. Give each page one that says what only it holds.", match (true) {
                        $rule === 'title' && $more === '' => __('Same title as :path', ['path' => $other]),
                        $rule === 'title' => __('Same title as :path and :count more', ['path' => $other, 'count' => count($paths) - 2]),
                        $more === '' => __('Same description as :path', ['path' => $other]),
                        default => __('Same description as :path and :count more', ['path' => $other, 'count' => count($paths) - 2]),
                    }, __('Give each page one that says what only it holds.'));
                }
            }
        }
    }

    /**
     * @param  array<string, Page>  $pages  by path
     */
    private function followLinks(array $pages): void
    {
        $redirects = Redirect::query()->join('pages', 'pages.id', '=', 'redirects.page_id')->whereNotNull('pages.published_at')->whereNull('pages.deleted_at')
            ->selectRaw('redirects.path as source, pages.path as target')->pluck('target', 'source')->all();
        $home = Site::url('/');
        $site = Site::current();
        $around = [];
        $taken = [];

        // The pages as Markdown, which no route has.
        foreach ($site->offersMarkdown() ? $pages : [] as $path => $page) {
            $taken[$path === '/' ? '/index.md' : "$path.md"] = ! $page->noindex;
        }

        $markdown = $taken;

        foreach ($this->links as ['link' => $link, 'at' => $at, 'file' => $file, 'page' => $page]) {
            $address = str_starts_with($link, $home) ? substr($link, strlen($home) - 1) : $link;

            if (! str_starts_with($address, '/')) {
                continue;
            }

            $path = Redirect::form((string) preg_replace('/[?#].*/s', '', $address)) ?? $address;
            $target = isset($pages[$path]) ? $path : $redirects[$path] ?? null;
            $around[$file][] = $path;

            if ($target !== null) {
                if ($target !== $page?->path) {
                    $this->found->linked($target);
                }

                continue;
            }

            $broken = new Violation($file, $at, 'link', "The link leads nowhere: no published page, no redirect and nothing else of the site is at \"$path\". Correct it, or publish the page.", $link);

            if (! ($markdown[$path] ?? false)) {
                $this->found->leadsElsewhere($path, $broken, $page?->id);
            }

            if (! $taken[$path] ??= PagePath::isTaken($path)) {
                $this->found->leadsNowhere($path);
            }
        }

        $templates = array_values(array_filter(array_keys($around), fn (string $file): bool => str_starts_with($file, 'template ')));

        // Around the pages in a language without a header of its own, the links of the one of the site lead to their versions in it. Those of a template always do.
        foreach (array_slice($site->allLanguages(), 1) as $language) {
            foreach ([...$site->in($language)->borrowed(), ...$templates] as $part) {
                array_map($this->found->linked(...), $this->languages->paths(array_values(array_unique($around[$part] ?? [])), $language));
            }
        }
    }

    private function contacts(Business $business): void
    {
        ['about_page' => $about, 'contact_page' => $contact] = $business->pages(published: true);
        // The zero of "+44 (0)20" is only for who calls from inside the country.
        $digits = fn (string $number): string => (string) preg_replace('/\(0\)|\D/', '', $number);
        $telephone = $digits($business->facts['telephone'] ?? '');
        $canWrite = $this->found->canWrite;

        foreach ($this->links as ['link' => $link, 'at' => $at, 'file' => $file, 'page' => $page]) {
            $canWrite = $canWrite || preg_match('/^(mailto|tel):/', $link) === 1;

            // The same number may be written without the prefix of the country.
            if ($telephone !== '' && str_starts_with($link, 'tel:') && ! str_ends_with($telephone, ltrim($number = $digits($link), '0')) && ! str_ends_with($number, ltrim($telephone, '0'))) {
                $this->found->add(new Violation($file, $at, 'telephone', __('Is this number right? The facts of the business have :telephone.', ['telephone' => $business->facts['telephone']]), $link), $page?->id, isQuestion: true);
            }
        }

        if ($about === null) {
            $this->found->add(new Violation('site', '', 'about', __('Which page says who runs the site? People trust a site when they know who is behind it. Name the page in the facts of the business, or write it.')), isQuestion: true);
        }

        if ($contact === null && ! $canWrite) {
            $this->found->add(new Violation('site', '', 'contact', __('How does a visitor reach you? No page has a form to write to you or a link to an email address or a telephone number, and the facts of the business name no contact page.')), isQuestion: true);
        }
    }

    private function reviews(): void
    {
        foreach (Review::due()->get(['pages.id', 'pages.path', 'check_by']) as $page) {
            $this->found->add(new Violation("page {$page->getAttribute('path')}", '', 'review', 'Is the page still right? It was to be checked again by '.$page->check_by.'. When it is, say so in the admin panel, under Page reviews.', $page->check_by), $page->getAttribute('id'), isQuestion: true);
        }
    }

    /**
     * @param  Page|string  $place  a page, or the template that has to change
     * @param  string  $name  and $text: the same in the list of the panel
     */
    private function say(Page|string $place, string $rule, string $message, string $name, string $text, string $at = '', mixed $found = null): void
    {
        $this->found->add(new Violation($place instanceof Page ? "page $place->path" : $place, $at, $rule, $message, $found), $place instanceof Page ? $place->id : null, name: $name, text: $text);
    }
}
