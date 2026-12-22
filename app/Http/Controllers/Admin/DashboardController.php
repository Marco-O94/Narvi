<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Installation\Checks;
use App\Models\Media;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Site;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Modules\Modules;

class DashboardController extends Controller
{
    /**
     * Show what the site holds, and to an administrator what is left to do.
     */
    public function __invoke(Request $request, BlockRegistry $registry, Modules $modules): Response
    {
        // count(column) leaves out the rows where it is null.
        $pages = Page::query()->toBase()->selectRaw('count(*) as total, count(published_at) as published, count(published_at) filter (where path = ?) as home', ['/'])->sole();
        $installed = count(array_filter($registry->blocks, fn (BlockDefinition $block): bool => $block->installed));

        return Inertia::render('dashboard', [
            'counts' => [
                'published' => $pages->published,
                'drafts' => $pages->total - $pages->published,
                'shippedBlocks' => count($registry->blocks) - $installed,
                'installedBlocks' => $installed,
                'media' => Media::query()->count(),
            ],
            'moduleSummaries' => array_map(fn (array $summary): array => [
                'title' => $summary['title'],
                'href' => route($summary['route'], absolute: false),
                ...$summary['value'](),
            ], array_merge([], ...array_map(array_values(...), array_values($modules->summaries)))),
            'recentPages' => Page::query()
                ->latest('updated_at')
                ->latest('id')
                ->limit(5)
                ->get(['id', 'title', 'path', 'published_at', 'updated_at'])
                ->map(fn (Page $page): array => [
                    'id' => $page->id,
                    'title' => $page->title,
                    'path' => $page->path,
                    'published' => $page->published_at !== null,
                    'updatedAt' => $page->updated_at,
                ]),
            'administration' => $request->user()?->can('administer') === true ? $this->administration($modules, $pages->home > 0) : null,
        ]);
    }

    /**
     * @return array{pendingAccounts: int, setup: array<string, bool>, moduleSetup: list<array{label: string, href: string, done: bool}>}
     */
    private function administration(Modules $modules, bool $homePage): array
    {
        return [
            // Only verified accounts can be approved.
            'pendingAccounts' => User::query()->whereNull('approved_at')->where('needs_approval', true)->whereNotNull('email_verified_at')->count(),
            'setup' => [
                'homePage' => $homePage,
                'header' => Site::current()->header !== [],
                // A module that decides who may register has its own reason to let people in.
                'registrationClosed' => $modules->accountPolicy !== [] || ! Setting::registrationIsOpen(),
                'storageLink' => Checks::storageIsLinked(),
            ],
            'moduleSetup' => array_map(fn (array $step): array => [
                'label' => $step['label'],
                'href' => route($step['route'], absolute: false),
                'done' => $step['done'](),
            ], array_merge([], ...array_map(array_values(...), array_values($modules->setupSteps)))),
        ];
    }
}
