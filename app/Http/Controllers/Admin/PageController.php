<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PageRequest;
use App\Http\Requests\Admin\RevisionRequest;
use App\Listing;
use App\LiveData;
use App\Models\Page;
use App\Models\Revision;
use App\PageWarnings;
use App\RevisionConflict;
use App\Rules\PagePath;
use App\Site;
use App\SiteFrame;
use App\StoredText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Pages\PageValidator;
use stdClass;

class PageController extends Controller
{
    /** How many of the versions that wait for a person are at the top of the list. The others are in a view of it. */
    private const int WAITING = 5;

    /**
     * List the pages, drafts included, each once with its languages.
     */
    public function index(Request $request): Response
    {
        $site = Site::current();
        $languages = array_map(strval(...), array_keys((array) $site->languages));
        $views = [
            'check' => ['has_proposal', []],
            'published' => ['has_public', []],
            'drafts' => ['has_draft', []],
            ...array_combine(array_map(fn (string $language): string => "without-$language", $languages), array_map(fn (string $language): array => ['? <> all(in_languages)', [$language]], $languages)),
        ];
        $view = $request->query('view');
        $view = is_string($view) && isset($views[$view]) ? $view : 'all';

        $pages = Page::once()->select(['pages.id', 'version_ids'])->orderByDesc('has_proposal')->orderBy('path');
        $list = Listing::page(
            $request,
            $view === 'all' ? $pages : $pages->whereRaw(...$views[$view]),
            ['words'],
            fn (Page $page): array => $page->getAttribute('version_ids'),
        );
        $versions = Page::query()->select(['id', 'title', 'path', 'language', 'published_at', 'revision', 'updated_at'])->withExists('proposal')
            ->whereKey(array_merge(...$list['data']))->get()->keyBy('id')->map(fn (Page $page): array => [
                'id' => $page->id,
                'title' => $page->title,
                'path' => $page->path,
                'language' => $page->language ?? $site->language,
                'published' => $page->published_at !== null,
                'proposed' => (bool) $page->getAttribute('proposal_exists'),
                'revision' => $page->revision,
                'updatedAt' => $page->updated_at,
            ]);
        $list['data'] = array_map(function (array $ids) use ($versions): array {
            [$page, $others] = [$versions[$ids[0]], array_slice($ids, 1)];

            return [...$page, 'versions' => array_map(fn (int $id): array => $versions[$id], $others)];
        }, $list['data']);

        return Inertia::render('admin/pages/index', [
            'pages' => $list,
            'view' => $view,
            'counts' => ['all' => Page::once()->count(), ...array_map(fn (array $condition): int => Page::once()->whereRaw(...$condition)->count(), $views)],
            'languages' => [$site->language, ...$languages],
            'proposed' => Page::query()->has('proposal')->orderBy('path')->limit(self::WAITING)->get(['id', 'title']),
        ]);
    }

    /**
     * The pages that a link can lead to, and the anchors on each, as JSON, for the link picker of the builder.
     */
    public function links(Request $request): JsonResponse
    {
        return response()->json(Listing::page(
            $request,
            Page::query()
                ->select(['id', 'title', 'path', 'published_at'])
                // The database reads the blocks: they may be large, and those of a draft unfinished.
                ->selectRaw(<<<'SQL'
                    jsonb_path_query_array(blocks, 'strict $.** ? (exists(@.props.anchor)).props.anchor ? (@.type() == "string" && @ != "")') as anchors
                    SQL)
                ->withCasts(['anchors' => 'array'])
                ->orderBy('path'),
            ['title', 'path'],
            fn (Page $page): array => [
                'title' => $page->title,
                'path' => $page->path,
                'published' => $page->published_at !== null,
                'anchors' => array_values(array_unique($page->getAttribute('anchors'))),
            ],
        ));
    }

    public function create(Request $request, BlockRegistry $registry, SiteFrame $frame): Response
    {
        return $this->editor($request, null, $registry, $frame);
    }

    public function store(PageRequest $request): RedirectResponse
    {
        $page = Page::query()->create($request->page());

        Inertia::flash('revision', $page->revision);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Page saved as a draft.')]);

        return redirect()->route('admin.pages.edit', $page);
    }

    public function edit(Request $request, Page $page, BlockRegistry $registry, SiteFrame $frame): Response
    {
        return $this->editor($request, $page, $registry, $frame);
    }

    public function update(PageRequest $request, Page $page): RedirectResponse
    {
        RevisionConflict::check('page', $request->integer('revision'), $page->revision);

        $page->fill($request->page())->save(['keep_redirect' => $request->boolean('keep_redirect')]);

        // The editor stays open: what it sends next is based on this change, and not on one that came after it.
        Inertia::flash('revision', $page->revision);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Page saved.')]);

        return redirect()->route('admin.pages.edit', $page);
    }

    /**
     * Whether the page changed after the revision that an open editor holds, as JSON. The editor asks now and then.
     */
    public function revision(Request $request, int $id): JsonResponse
    {
        return response()->json(Revision::newer($id, $request->integer('revision'), Page::query()->whereKey($id)->value('revision')));
    }

    /**
     * Start the version of a page in another language, as a draft that holds a copy of what is saved.
     */
    public function translate(Request $request, Page $page): RedirectResponse
    {
        ['language' => $language] = $request->validate(['language' => ['required', Rule::in(Site::current()->allLanguages())]]);
        $copy = $page->translation($language);
        self::refuse($copy->languageViolations());

        if (Page::query()->where('path', $copy->path)->exists() || ($copy->path !== '/' && PagePath::isTaken($copy->path))) {
            throw ValidationException::withMessages(['language' => __('The path :path is taken. Move what is there, or choose it as the same page in another language.', ['path' => $copy->path])]);
        }

        $copy->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Draft created. Its text is a copy: translate it.')]);

        return redirect()->route('admin.pages.edit', $copy);
    }

    public function destroy(RevisionRequest $request, Page $page): RedirectResponse
    {
        RevisionConflict::check('page', $request->integer('revision'), $page->revision);

        $page->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Page moved to the trash.')]);

        return back(fallback: route('admin.pages.index'));
    }

    /**
     * Show the page to everyone.
     */
    public function publish(RevisionRequest $request, Page $page, PageValidator $validator): RedirectResponse
    {
        RevisionConflict::check('page', $request->integer('revision'), $page->revision);
        self::refuse($page->publicationViolations($validator));

        $page->update(['published_at' => $page->published_at ?? now()]);

        // The editor stays open here too.
        Inertia::flash('revision', $page->revision);
        self::announce($page, __(':title is now public.', ['title' => $page->title]));

        return back();
    }

    /**
     * Turn the page back into a draft.
     */
    public function unpublish(RevisionRequest $request, Page $page): RedirectResponse
    {
        RevisionConflict::check('page', $request->integer('revision'), $page->revision);

        $page->update(['published_at' => null]);

        // The editor stays open here too.
        Inertia::flash('revision', $page->revision);
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':title is now a draft.', ['title' => $page->title])]);

        return back();
    }

    /**
     * Bring back a state from the history, public or draft as it was. The state it replaces goes to the history.
     */
    public function restore(RevisionRequest $request, Page $page, int $restore, PageValidator $validator): RedirectResponse
    {
        RevisionConflict::check('page', $request->integer('revision'), $page->revision);

        $page->fill($page->at($restore) ?? abort(404));
        self::refuse($page->stateViolations($validator));
        $page->save(['summary' => "restored revision $restore"]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Revision :revision restored.', ['revision' => $restore])]);

        return redirect()->route('admin.pages.edit', $page);
    }

    /**
     * List the deleted pages, the last one first.
     */
    public function trash(Request $request): Response
    {
        return Inertia::render('admin/pages/trash', [
            'pages' => Listing::page(
                $request,
                Page::onlyTrashed()->select(['id', 'title', 'path', 'published_at', 'revision', 'deleted_at'])->latest('deleted_at')->latest('id'),
                ['title', 'path'],
                fn (Page $page): array => [
                    'id' => $page->id,
                    'title' => $page->title,
                    'path' => $page->path,
                    'published' => $page->published_at !== null,
                    'revision' => $page->revision,
                    'deletedAt' => $page->deleted_at,
                ],
            ),
            'days' => Page::TRASH_DAYS,
        ]);
    }

    /**
     * Take a page out of the trash, public or draft as it was.
     */
    public function recover(RevisionRequest $request, int $trashed, PageValidator $validator): RedirectResponse
    {
        $page = Page::onlyTrashed()->findOrFail($trashed);
        RevisionConflict::check('page', $request->integer('revision'), $page->revision);
        self::refuse($page->stateViolations($validator));

        $page->restore();

        Inertia::flash('toast', ['type' => 'success', 'message' => $page->published_at === null
            ? __(':title is back, as a draft.', ['title' => $page->title])
            : __(':title is back, and public.', ['title' => $page->title]),
        ]);

        return back(fallback: route('admin.pages.trash'));
    }

    /**
     * Remove a page of the trash for good.
     */
    public function purge(RevisionRequest $request, int $trashed): RedirectResponse
    {
        $page = Page::onlyTrashed()->findOrFail($trashed);
        RevisionConflict::check('page', $request->integer('revision'), $page->revision);

        $page->forceDelete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Page deleted for good.')]);

        return back(fallback: route('admin.pages.trash'));
    }

    /**
     * @param  list<Violation>  $violations
     */
    public static function refuse(array $violations): void
    {
        if ($violations !== []) {
            throw ValidationException::withMessages(array_reduce($violations, function (array $errors, Violation $violation): array {
                $errors[match (true) {
                    $violation->file === 'theme' => "theme$violation->path",
                    in_array($violation->rule, ['path', 'language'], true) => $violation->rule,
                    default => "blocks$violation->path",
                }][] = StoredText::ofViolation($violation->message);

                return $errors;
            }, []));
        }
    }

    /**
     * Say that a page is public, and what of it visitors do not see because no administrator approved it.
     */
    public static function announce(Page $page, string $message): void
    {
        $held = array_column(PageWarnings::held($page->blocks, app(BlockRegistry::class)), 'found');

        Inertia::flash('toast', $held === []
            ? ['type' => 'success', 'message' => $message]
            : ['type' => 'warning', 'message' => $message.' '.__('Visitors do not see :held until an administrator approves it.', ['held' => implode(', ', $held)])]);
    }

    /**
     * What is shown around the blocks in the builder, as visitors get it. Also for the layout "blank", which a person can change there before a save.
     *
     * @return array{before: list<stdClass>, after: list<stdClass>, title: string, href: string|null}|null null for a page without a template
     */
    private static function templateAround(Page $page, Site $site, SiteFrame $frame): ?array
    {
        $name = $frame->templateOf((clone $page)->fill(['layout' => 'template']));

        return $name === null ? null : [
            ...array_map(fn (array $blocks): array => app(LiveData::class)->expand($blocks, $site->language, $page, runs: true), $frame->template($name, $site)),
            'title' => __(app(Modules::class)->templates()[$name]['title']),
            'href' => Gate::allows('administer') ? route('admin.site.template.edit', explode('/', $name), absolute: false) : null,
        ];
    }

    private function editor(Request $request, ?Page $page, BlockRegistry $registry, SiteFrame $frame): Response
    {
        $modules = app(Modules::class);
        $main = Site::current();
        $site = $main->in($page?->language);

        return Inertia::render('admin/pages/edit', [
            'page' => $page === null ? null : [
                'id' => $page->id,
                'title' => $page->title,
                'path' => $page->path,
                'seo_title' => $page->seo_title,
                'description' => $page->description,
                'share_image' => $page->share_image,
                'noindex' => $page->noindex,
                'layout' => $page->layout,
                'appearance' => $page->appearance,
                'theme' => $page->theme,
                'language' => $site->language,
                'versions' => $page->versions($main),
                'blocks' => $page->blocks,
                'published' => $page->published_at !== null,
                'proposed' => $page->proposal()->exists(),
                'revision' => $page->revision,
            ],
            // What the modules keep about the page, in the Page tab. Each saves its own part.
            'moduleParts' => $page === null ? [] : array_map(
                fn (string $module, array $part): array => ['name' => "$module/{$part['component']}", 'props' => $part['props']($page), 'last' => $part['last']],
                array_keys($modules->pageTabs),
                $modules->pageTabs,
            ),
            'history' => $page === null ? null : Revision::listing($request, $page->id),
            'catalogue' => $registry->catalogue(),
            'frame' => [...$frame->of($site, $page, runs: true), 'template' => $page === null ? null : self::templateAround($page, $site, $frame)],
            // For the preview of what search engines and shared links show.
            'site' => ['url' => Site::url(''), 'name' => $site->name, 'description' => $site->description, 'share_image' => $site->share_image, 'discourage_search' => $site->discourage_search, 'languages' => $main->allLanguages()],
            'canEditSite' => Gate::allows('administer'),
        ]);
    }
}
