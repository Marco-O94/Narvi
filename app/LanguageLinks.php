<?php

namespace App;

use App\Models\Page;
use App\Models\Redirect;
use Narvi\Core\Modules\Modules;
use stdClass;
use Throwable;

/**
 * The page that a visitor reads, in each language of the site: what a block with the source "core/languages" shows, what the hint above the
 * header offers and what search engines get.
 */
final readonly class LanguageLinks
{
    public function __construct(private Modules $modules) {}

    /**
     * Each language leads to the public version of the page in it, or else to its public home page. One with neither is left out.
     *
     * @param  string  $language  that of the page
     * @param  Page|null  $page  null at an address without a page, and in the builder for the header, the footer and a page that was never saved
     * @return array{label: string, labelLanguage: string, languages: list<array{language: string, name: string, href: string, current: bool}>}|null null without another language to choose
     */
    public function __invoke(stdClass $props, string $language, ?Page $page): ?array
    {
        $site = Site::current();

        if ((array) $site->languages === []) {
            return null;
        }

        $versions = $page?->exists === true ? $page->publicPaths($site) : [];
        $homes = Page::homePaths($site);
        // The header is around many pages, each with its own versions: its builder shows every language.
        $else = $page === null && request()->is('admin/*') ? '/' : null;
        $languages = [];

        foreach ($site->allLanguages() as $one) {
            $path = $one === $language
                ? $page->path ?? $homes[$one] ?? '/'
                : $versions[$one] ?? $this->ofModule($page, $one) ?? $homes[$one] ?? $else;

            if ($path !== null) {
                $languages[] = ['language' => $one, 'name' => Languages::ownName($one), 'href' => $path, 'current' => $one === $language];
            }
        }

        if (! array_any($languages, fn (array $one): bool => ! $one['current'])) {
            return null;
        }

        // Not a prop: a header can be around the pages of every language.
        ['words' => $label, 'lang' => $labelLanguage] = app(PublicPage::class)->words('languages', $site->in($language));

        return ['label' => $label, 'labelLanguage' => $labelLanguage ?? $language, 'languages' => $languages];
    }

    /**
     * Where visitors find what is at each of these paths in another language of the site: a page, or something of a module. Without what they do
     * not find in it.
     *
     * @param  list<string>  $paths
     * @return array<string, string>
     */
    public function paths(array $paths, string $language): array
    {
        // As a visit looks for them: "/chi-siamo/" opens the page at "/chi-siamo".
        $forms = array_filter(array_combine($paths, array_map(Redirect::form(...), $paths)), is_string(...));
        $found = $forms === [] ? [] : Page::pathsIn(array_values(array_unique($forms)), $language);

        foreach (array_unique(array_diff($forms, array_keys($found))) as $form) {
            $found[$form] = $this->ofModule(new Page(['path' => $form]), $language);
        }

        return array_filter(array_map(fn (string $form): ?string => $found[$form], $forms), is_string(...));
    }

    /**
     * Where visitors find a page in each language of the site, itself included when it is public: its versions, or what the module that shows it
     * says.
     *
     * @return array<string, string> the paths, by language
     */
    public function versions(Page $page, Site $site): array
    {
        return $page->exists ? $page->publicPaths($site) : $this->ofModules($page, $site);
    }

    /**
     * Where search engines find each version of a page, itself included: what Page::alternates() says, also for a page of a module.
     *
     * @return array<string, string> the paths, by language and "x-default"
     */
    public function alternates(Page $page, Site $site): array
    {
        return match (true) {
            $page->exists => $page->alternates($site),
            $page->noindex || $site->discourage_search => [],
            default => Page::hreflang($this->ofModules($page, $site, isListed: true), $site->language),
        };
    }

    /**
     * @return array<string, string>
     */
    private function ofModules(Page $page, Site $site, bool $isListed = false): array
    {
        $paths = [];

        foreach ($site->allLanguages() as $language) {
            $paths[$language] = $language === ($page->language ?? $site->language) ? $page->path : $this->ofModule($page, $language, $isListed);
        }

        return array_filter($paths, is_string(...));
    }

    private function ofModule(?Page $page, string $language, bool $isListed = false): ?string
    {
        foreach ($page === null || $page->exists ? [] : $this->modules->translations as $module => $pathIn) {
            // One that fails says nothing: the others and the page around the link stay.
            $path = rescue(
                fn (): ?string => $pathIn($page, $language, $isListed),
                fn (Throwable $exception) => Theme::hourly("translations-$module", fn () => report($exception)),
                report: false,
            );

            if ($path !== null) {
                return $path;
            }
        }

        return null;
    }
}
