<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RevisionRequest;
use App\Http\Requests\Admin\SiteRequest;
use App\Listing;
use App\Models\Redirect;
use App\Models\Revision;
use App\RevisionConflict;
use App\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Pages\PageValidator;

class SiteController extends Controller
{
    public function edit(Request $request, BlockRegistry $registry): Response
    {
        return Inertia::render('admin/site', [
            'site' => get_object_vars(Site::current()),
            'redirects' => Listing::page($request, Redirect::query()->whereHas('page')->with('page:id,path,title,published_at')->orderBy('path'), ['path'], fn (Redirect $redirect): array => [
                'id' => $redirect->id,
                'path' => $redirect->path,
                'page' => $redirect->page->only(['id', 'path', 'title']),
                'published' => $redirect->page->published_at !== null,
            ], 'redirects_'),
            'history' => Revision::history(null),
            'catalogue' => $registry->catalogue(),
        ]);
    }

    public function update(SiteRequest $request): RedirectResponse
    {
        $site = Site::current();
        RevisionConflict::check('site', $request->integer('revision'), $site->revision);

        // The editor stays open: what it sends next is based on this change, and not on one that came after it.
        Inertia::flash('revision', $site->save($request->site()));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Site saved.')]);

        return redirect()->route('admin.site.edit');
    }

    /**
     * Bring back a state from the history. The state it replaces goes to the history.
     */
    public function restore(RevisionRequest $request, int $restore, PageValidator $validator): RedirectResponse
    {
        $site = Site::current();
        RevisionConflict::check('site', $request->integer('revision'), $site->revision);

        $values = Revision::content(null, $restore) ?? abort(404);

        if (($violations = Site::violations($values, $validator)) !== []) {
            $errors = [];

            foreach ($violations as $violation) {
                $errors[$violation->file.$violation->path][] = $violation->message;
            }

            throw ValidationException::withMessages($errors);
        }

        $site->save($values, "restored revision $restore");

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Revision :revision restored.', ['revision' => $restore])]);

        return redirect()->route('admin.site.edit');
    }

    public function storeRedirect(Request $request): RedirectResponse
    {
        ['path' => $path, 'target' => $target] = $request->validate(Redirect::rules(), Redirect::messages());

        Redirect::add($path, $target);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Redirect added.')]);

        return back(fallback: route('admin.site.edit'));
    }

    /**
     * Stop sending the visitors of a path to the page it leads to.
     */
    public function destroyRedirect(Redirect $redirect): RedirectResponse
    {
        // The one of a page in the trash is not shown, and comes back with the page.
        abort_unless($redirect->page()->exists(), 404);

        $redirect->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Redirect deleted.')]);

        return back(fallback: route('admin.site.edit'));
    }
}
