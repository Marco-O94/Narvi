<?php

namespace App;

use App\Models\Page;
use Narvi\Core\Modules\Modules;
use stdClass;

/**
 * The page that a visitor reads, in each language of the site: what a block with the source "core/languages" shows.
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

    private function ofModule(?Page $page, string $language): ?string
    {
        foreach ($page === null || $page->exists ? [] : $this->modules->translations as $pathIn) {
            if (($path = $pathIn($page, $language)) !== null) {
                return $path;
            }
        }

        return null;
    }
}
