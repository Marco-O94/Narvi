<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PageRequest;
use App\Models\Page;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;

class PageController extends Controller
{
    public function __construct(private readonly BlockRegistry $registry) {}

    /**
     * List every page, drafts included.
     */
    public function index(): Response
    {
        return Inertia::render('admin/pages/index', [
            // shortcut: every page on one screen, paginate when a site has thousands
            'pages' => Page::query()
                ->orderBy('path')
                ->get(['id', 'title', 'path', 'published_at', 'updated_at'])
                ->map(fn (Page $page): array => [
                    'id' => $page->id,
                    'title' => $page->title,
                    'path' => $page->path,
                    'published' => $page->published_at !== null,
                    'updatedAt' => $page->updated_at,
                ]),
        ]);
    }

    public function create(): Response
    {
        return $this->editor(null);
    }

    public function store(PageRequest $request): RedirectResponse
    {
        $page = Page::query()->create($request->page());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Page saved as a draft.')]);

        return redirect()->route('admin.pages.edit', $page);
    }

    public function edit(Page $page): Response
    {
        return $this->editor($page);
    }

    public function update(PageRequest $request, Page $page): RedirectResponse
    {
        $page->update($request->page());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Page saved.')]);

        return redirect()->route('admin.pages.edit', $page);
    }

    public function destroy(Page $page): RedirectResponse
    {
        $page->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Page deleted.')]);

        return redirect()->route('admin.pages.index');
    }

    /**
     * Show the page to everyone.
     */
    public function publish(Page $page, PageValidator $validator): RedirectResponse
    {
        if (($violations = $page->publicationViolations($validator)) !== []) {
            throw ValidationException::withMessages(array_reduce($violations, function (array $errors, Violation $violation): array {
                $errors[$violation->rule === 'path' ? 'path' : 'blocks'.$violation->path][] = $violation->message;

                return $errors;
            }, []));
        }

        $page->update(['published_at' => $page->published_at ?? now()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':title is now public.', ['title' => $page->title])]);

        return back();
    }

    /**
     * Turn the page back into a draft.
     */
    public function unpublish(Page $page): RedirectResponse
    {
        $page->update(['published_at' => null]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':title is now a draft.', ['title' => $page->title])]);

        return back();
    }

    private function editor(?Page $page): Response
    {
        return Inertia::render('admin/pages/edit', [
            'page' => $page === null ? null : [
                'id' => $page->id,
                'title' => $page->title,
                'path' => $page->path,
                'description' => $page->description,
                'blocks' => $page->blocks,
                'published' => $page->published_at !== null,
            ],
            'catalogue' => array_map(fn (BlockDefinition $block): array => [
                'type' => $block->type,
                'version' => $block->version,
                'kind' => $block->kind,
                'title' => $block->title,
                'description' => $block->description,
                'props' => $block->props,
                'children' => $block->children,
            ], array_values($this->registry->blocks)),
        ]);
    }
}
