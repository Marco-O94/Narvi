<?php

namespace App\Http\Controllers\Admin;

use App\Dashboard;
use App\Http\Controllers\Controller;
use App\Installation\Check;
use App\Installation\Checks;
use App\Models\BlockReview;
use App\Models\Media;
use App\Models\Page;
use App\Models\Proposal;
use App\Models\Setting;
use App\Models\User;
use App\RevisionConflict;
use App\Site;
use App\Updates\Index;
use App\Updates\Installation;
use App\Updates\Status;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Modules\Modules;

class DashboardController extends Controller
{
    /**
     * Show what the site holds, and to an administrator what is left to do, in the layout that the site chose.
     */
    public function __invoke(Request $request, Dashboard $dashboard, BlockRegistry $registry, Modules $modules, Installation $installation, Index $index, Status $updates): Response
    {
        // count(column) leaves out the rows where it is null.
        $pages = Page::query()->toBase()->selectRaw(<<<'SQL'
            count(*) as total,
            count(published_at) as published,
            count(published_at) filter (where path = ?) as home,
            count(*) filter (where exists (select from proposals where proposals.page_id = pages.id)) as proposals
            SQL, ['/'])->sole();
        $installed = count(array_filter($registry->blocks, fn (BlockDefinition $block): bool => $block->installed));

        /** @var User $user behind the middleware "auth" */
        $user = $request->user();
        $administers = $user->can('administer');
        // Read once: the revision goes with the layout that is shown.
        $site = Site::current();
        $sections = $dashboard->sections($site);

        return Inertia::render('dashboard', [
            'sections' => $sections,
            'lists' => (object) $dashboard->lists($site, $user),
            'customise' => $administers ? $this->customise($site, $dashboard, $modules) : null,
            'counts' => [
                'published' => $pages->published,
                'drafts' => $pages->total - $pages->published,
                'proposals' => $pages->proposals,
                'shippedBlocks' => count($registry->blocks) - $installed,
                'installedBlocks' => $installed,
                'media' => Media::query()->count(),
            ],
            'moduleSummaries' => array_merge([], ...array_map(fn (string $module, array $summaries): array => array_map(fn (array $summary): array => [
                'title' => $summary['title'],
                'icon' => $modules->included[$module]['icon'] ?? null,
                'href' => route($summary['route'], $summary['query'], absolute: false),
                ...$summary['value'](),
            ], array_values($summaries)), array_keys($modules->summaries), $modules->summaries)),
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
            'administration' => $administers ? [
                ...$this->administration($modules, $site, $pages->home > 0, in_array('core/server-rendering', Dashboard::placed($sections), true)),
                'update' => $this->release($installation, $index, $updates),
            ] : null,
        ]);
    }

    /**
     * Store the layout for everybody who uses the panel.
     */
    public function update(Request $request, Dashboard $dashboard): RedirectResponse
    {
        $request->validate(['revision' => ['required', 'integer']]);
        $sections = $request->input('sections');
        $site = Site::current();

        if (($violations = $dashboard->violations($sections, $site)) !== []) {
            throw ValidationException::withMessages(array_column(array_map(fn (Violation $violation): array => [$violation->file.$violation->path, $violation->message], $violations), 1, 0));
        }

        RevisionConflict::check('site', $request->integer('revision'), $site->revision);
        Dashboard::save($site, $sections);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Dashboard saved. Everybody who uses the panel sees it now.')]);

        return redirect()->route('dashboard');
    }

    /**
     * Take one component off, for everybody: what "Set up your site" and the warning about rendering have a button for.
     */
    public function close(Dashboard $dashboard, string $component): RedirectResponse
    {
        $site = Site::current();
        $title = $dashboard->components($site)[$component]['title'] ?? abort(404);
        Dashboard::close($site, $component);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('":title" is no longer on the dashboard. Customise brings it back.', ['title' => __($title)])]);

        return redirect()->route('dashboard');
    }

    /**
     * What an administrator needs to change the layout.
     *
     * @return array{components: list<array{name: string, title: string, description: string, icon: string|null}>, default: list<array{columns: list<list<string>>, wide?: true}>, maxSections: int, revision: int}
     */
    private function customise(Site $site, Dashboard $dashboard, Modules $modules): array
    {
        $components = $dashboard->components($site);

        return [
            'components' => array_map(fn (string $name, array $component): array => [
                'name' => $name,
                'title' => $component['title'],
                'description' => $component['description'],
                // The panel has those of the core.
                'icon' => $component['module'] === null ? null : $modules->included[$component['module']]['icon'] ?? null,
            ], array_keys($components), $components),
            'default' => Dashboard::default(),
            'maxSections' => Dashboard::MAX_SECTIONS,
            'revision' => $site->revision,
        ];
    }

    /**
     * The release that waits, from what the site already knows: the dashboard contacts nobody.
     *
     * @return array{version: string, state: 'available'|'security'|'failed'}|null
     */
    private function release(Installation $installation, Index $index, Status $updates): ?array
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
     * @return array{pendingAccounts: int, waitingBlocks: int, failingBlocks: int, setup: array<string, bool>, moduleSetup: list<array{label: string, href: string, done: bool}>, rendering: Check|null, fonts: Check|null}
     */
    private function administration(Modules $modules, Site $site, bool $homePage, bool $warnsAboutRendering): array
    {
        return [
            'pendingAccounts' => User::waiting()->count(),
            'waitingBlocks' => app(BlockRegistry::class)->waiting(),
            'failingBlocks' => BlockReview::failing(app(BlockRegistry::class)),
            'setup' => [
                'homePage' => $homePage,
                'header' => $site->header !== [],
                // A module that decides who may register has its own reason to let people in.
                'registrationClosed' => $modules->accountPolicy !== [] || ! Setting::registrationIsOpen(),
                'storageLink' => Checks::storageIsLinked(),
            ],
            'moduleSetup' => array_map(fn (array $step): array => [
                'label' => $step['label'],
                'href' => route($step['route'], absolute: false),
                'done' => $step['done'](),
            ], array_merge([], ...array_map(array_values(...), array_values($modules->setupSteps)))),
            // It asks the renderer, which can take seconds to say nothing: not for who closed the warning.
            'rendering' => $warnsAboutRendering ? Checks::renderingProblem() : null,
            'fonts' => Checks::fontsProblem($site),
        ];
    }
}
