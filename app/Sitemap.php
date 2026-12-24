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

    public function __construct(Modules $modules)
    {
        if (Site::current()->discourage_search) {
            return;
        }

        $pages = Page::query()->toBase()
            ->whereNotNull('published_at')
            ->where('noindex', false)
            ->latest('updated_at')
            ->latest('id')
            ->limit(self::MAX_ADDRESSES)
            ->get(['path', 'updated_at']);

        foreach ($pages as $page) {
            $this->addresses[$page->path] = date('c', (int) strtotime($page->updated_at));
        }

        foreach ($modules->sitemap as $module => $addresses) {
            try {
                foreach ($addresses() as $address) {
                    if (count($this->addresses) >= self::MAX_ADDRESSES) {
                        break 2;
                    }

                    $this->addresses[$address['path']] ??= ($address['changed_at'] ?? null)?->format('c');
                }
            } catch (Throwable $exception) {
                $this->isComplete = false;
                Theme::hourly("sitemap-$module", fn () => report($exception));
            }
        }

        $this->isComplete = $this->isComplete && count($this->addresses) < self::MAX_ADDRESSES;
    }
}
