<?php

namespace App;

use App\Models\Page;
use Narvi\Core\Modules\Modules;
use Throwable;

/**
 * The addresses of the site that search engines should know: the public pages, then what the modules add.
 */
final class Sitemap
{
    /**
     * shortcut: a sitemap holds 50000 addresses at most, so a larger site lists the pages changed last. Split it with a
     * sitemap index when a site has more.
     */
    public const int MAX_ADDRESSES = 50000;

    /** False when a module failed or there are more addresses than these: one that is missing may still be public. */
    public private(set) bool $isComplete = true;

    /** @var array<string, string|null> when each changed, in ISO 8601, by path. None while search engines are discouraged */
    public private(set) array $addresses = [];

    /** @var array<string, array<string, string>> by module and path, the titles of its pages that are also there as Markdown */
    public private(set) array $titles = [];

    /** @var array<string, array<string, string>> the versions of a page in every language, itself included, by its path: as Page::hreflang() gives them */
    public private(set) array $alternates = [];

    public function __construct(Modules $modules)
    {
        $site = Site::current();

        if ($site->discourage_search) {
            return;
        }

        $pages = Page::query()->toBase()
            ->whereNotNull('published_at')
            ->where('noindex', false)
            ->latest('updated_at')
            ->latest('id')
            ->limit(self::MAX_ADDRESSES)
            ->get(['id', 'path', 'updated_at', 'language', 'translation_group']);
        $groups = [];

        foreach ($pages as $page) {
            $this->addresses[$page->path] = date('c', (int) strtotime($page->updated_at));
            $groups[$page->translation_group ?? $page->id][$page->id] = [$page->language ?? $site->language, $page->path];
        }

        foreach ($groups as $versions) {
            // The oldest first, as in the head of each page.
            ksort($versions);
            $paths = array_column($versions, 1, 0);
            $this->alternates += array_fill_keys($paths, Page::hreflang($paths, $site->language));
        }

        $this->alternates = array_filter($this->alternates);

        foreach ($modules->sitemap as $module => $addresses) {
            try {
                foreach ($addresses() as $address) {
                    if (count($this->addresses) >= self::MAX_ADDRESSES) {
                        break 2;
                    }

                    $this->addresses[$address['path']] ??= ($address['changed_at'] ?? null)?->format('c');

                    if (isset($address['title'])) {
                        $this->titles[$module][$address['path']] = $address['title'];
                    }
                }
            } catch (Throwable $exception) {
                $this->isComplete = false;
                Theme::hourly("sitemap-$module", fn () => report($exception));
            }
        }

        $this->isComplete = $this->isComplete && count($this->addresses) < self::MAX_ADDRESSES;
    }
}
