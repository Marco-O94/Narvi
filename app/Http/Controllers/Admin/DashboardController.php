<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Installation\Check;
use App\Installation\Checks;
use App\Models\Media;
use App\Models\Page;
use App\Models\Proposal;
use App\Models\Setting;
use App\Models\User;
use App\Site;
use App\Updates\Index;
use App\Updates\Installation;
use App\Updates\Status;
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
    public function __invoke(Request $request, BlockRegistry $registry, Modules $modules, Installation $installation, Index $index, Status $updates): Response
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
            // The oldest first. The others come up as these are answered.
            'proposals' => Page::query()->whereHas('proposal')->orderBy(Proposal::query()->select('id')->whereColumn('page_id', 'pages.id'))->limit(5)->get(['id', 'title']),
            'administration' => $request->user()?->can('administer') === true ? [
                ...$this->administration($modules, $pages->home > 0),
                'update' => $this->update($installation, $index, $updates),
            ] : null,
        ]);
    }

    /**
     * The release that waits, from what the site already knows: the dashboard contacts nobody.
     *
     * @return array{version: string, state: 'available'|'security'|'failed'}|null
     */
    private function update(Installation $installation, Index $index, Status $updates): ?array
    {
        if ($installation->mode() === 'off') {
            return null;
        }

        $releases = $index->newerThan($installation->version);
        $failure = $updates->failure();

        // A newer release is the way out of a failure, unless the site waits for a person on the server.
        if ($failure !== null && ($failure['state'] === 'broken' || version_compare($releases[0]['version'] ?? '0', $failure['to'], '<='))) {
            return ['version' => $failure['to'], 'state' => 'failed'];
        }

        return $releases === [] ? null : [
            'version' => $releases[0]['version'],
            'state' => array_any($releases, fn (array $release): bool => $release['security']) ? 'security' : 'available',
        ];
    }

    /**
     * @return array{pendingAccounts: int, setup: array<string, bool>, moduleSetup: list<array{label: string, href: string, done: bool}>, rendering: Check|null}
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
            'rendering' => Checks::renderingProblem(),
        ];
    }
}
