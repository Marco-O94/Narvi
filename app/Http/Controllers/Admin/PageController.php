<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PageRequest;
use App\Http\Requests\Admin\RevisionRequest;
use App\Listing;
use App\Models\Page;
use App\Models\Revision;
use App\RevisionConflict;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;

class PageController extends Controller
{
    /**
     * List the pages, drafts included.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('admin/pages/index', [
            'pages' => Listing::page(
                $request,
                Page::query()->select(['id', 'title', 'path', 'published_at', 'revision', 'updated_at'])->orderBy('path'),
                ['title', 'path'],
                fn (Page $page): array => [
                    'id' => $page->id,
                    'title' => $page->title,
                    'path' => $page->path,
                    'published' => $page->published_at !== null,
                    'revision' => $page->revision,
                    'updatedAt' => $page->updated_at,
                ],
            ),
        ]);
    }

    public function create(BlockRegistry $registry): Response
    {
        return $this->editor(null, $registry);
    }

    public function store(PageRequest $request): RedirectResponse
    {
        $page = Page::query()->create($request->page());

        Inertia::flash('revision', $page->revision);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Page saved as a draft.')]);

        return redirect()->route('admin.pages.edit', $page);
    }

    public function edit(Page $page, BlockRegistry $registry): Response
    {
        return $this->editor($page, $registry);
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
        $this->refuseInvalid($page, $validator);

        $page->update(['published_at' => $page->published_at ?? now()]);

        // The editor stays open here too.
        Inertia::flash('revision', $page->revision);
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':title is now public.', ['title' => $page->title])]);

        return back();
    }

    /**
     * Turn the page back into a draft.
     */
    public function unpublish(RevisionRequest $request, Page $page): RedirectResponse
    {
        RevisionConflict::check('page', $request->integer('revision'), $page->revision);

        $page->update(['published_at' => null]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':title is now a draft.', ['title' => $page->title])]);

        return back();
    }

    /**
     * Bring back a state from the history, public or draft as it was. The state it replaces goes to the history.
     */
    public function restore(RevisionRequest $request, Page $page, int $restore, PageValidator $validator): RedirectResponse
    {
        RevisionConflict::check('page', $request->integer('revision'), $page->revision);

        $page->fill(Revision::content($page->id, $restore) ?? abort(404));
        $this->refuseInvalid($page, $validator);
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
        $this->refuseInvalid($page, $validator);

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

    private function refuseInvalid(Page $page, PageValidator $validator): void
    {
        if (($violations = $page->publicationViolations($validator)) !== []) {
            throw ValidationException::withMessages(array_reduce($violations, function (array $errors, Violation $violation): array {
                $errors[$violation->rule === 'path' ? 'path' : 'blocks'.$violation->path][] = $violation->message;

                return $errors;
            }, []));
        }
    }

    private function editor(?Page $page, BlockRegistry $registry): Response
    {
        return Inertia::render('admin/pages/edit', [
            'page' => $page === null ? null : [
                'id' => $page->id,
                'title' => $page->title,
                'path' => $page->path,
                'description' => $page->description,
                'share_image' => $page->share_image,
                'noindex' => $page->noindex,
                'blocks' => $page->blocks,
                'published' => $page->published_at !== null,
                'revision' => $page->revision,
            ],
            'history' => $page === null ? [] : Revision::history($page->id),
            'catalogue' => $registry->catalogue(),
        ]);
    }
}
