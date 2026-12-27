<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Proposal;
use App\PageWarnings;
use App\PublicPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The version of a public page that an agent proposes, which a person compares with the public one.
 */
class ProposalController extends Controller
{
    public function show(Page $page, BlockRegistry $registry): Response
    {
        $proposal = $page->proposal()->with('user:id,name')->firstOrFail();

        return Inertia::render('admin/pages/proposal', [
            'page' => [...$page->only(['id', 'title', 'path']), 'published' => $page->published_at !== null],
            'proposal' => [
                'id' => $proposal->id,
                'outdated' => $proposal->revision !== $page->revision,
                'keepRedirect' => $proposal->keep_redirect,
                'user' => $proposal->user?->name,
                'token' => $proposal->token_name,
                'createdAt' => $proposal->created_at,
            ],
            'changes' => $proposal->changes($page),
            // The preview leaves them out, as the public page would.
            'held' => array_map(fn (Violation $held): array => ['type' => $held->found, 'message' => $held->message], PageWarnings::held($proposal->content->blocks, $registry)),
            // To say what each block is, and where.
            'catalogue' => $registry->catalogue(),
            'blocks' => ['now' => $page->blocks, 'proposed' => $proposal->content->blocks],
        ]);
    }

    /**
     * The page as visitors would see it, with the fallback of each block whose code came in at runtime: none runs in a preview.
     */
    public function preview(Request $request, Page $page, PublicPage $public): SymfonyResponse
    {
        return $public->show($request, $page->fill([...(array) $page->proposal()->firstOrFail()->content, 'noindex' => true]));
    }

    public function accept(Page $page, int $proposal, PageValidator $validator): RedirectResponse
    {
        $proposal = $this->find($page, $proposal);
        $page->fill((array) $proposal->content);

        // It may have waited for days: a block or the path may be gone since.
        PageController::refuse($page->publicationViolations($validator));
        $proposal->accept($page);

        PageController::announce($page, __('Visitors now see the new version of :title.', ['title' => $page->title]));

        return redirect()->route('admin.pages.edit', $page);
    }

    public function destroy(Page $page, int $proposal): RedirectResponse
    {
        $this->find($page, $proposal)->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Proposed version refused. The page did not change.')]);

        return redirect()->route('admin.pages.index');
    }

    private function find(Page $page, int $proposal): Proposal
    {
        return $page->proposal()->whereKey($proposal)->first()
            ?? throw ValidationException::withMessages(['proposal' => __('This version is no longer waiting: somebody answered it, or a newer one took its place. Reload to see what there is now.')]);
    }
}
