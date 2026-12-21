<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Page;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Pages\PageValidator;
use stdClass;

class PageController extends Controller
{
    /**
     * Show the published page at the requested path.
     */
    public function __invoke(Request $request, PageValidator $validator, BlockRegistry $registry): Response
    {
        $page = Page::query()
            ->where('path', '/'.ltrim($request->path(), '/'))
            ->whereNotNull('published_at')
            ->first();

        if ($page === null) {
            abort_unless($request->routeIs('home'), 404);

            return Inertia::render('welcome');
        }

        $meta = ['title' => $page->title, 'description' => $page->description];

        return Inertia::render('site/page', [
            ...$meta,
            'blocks' => array_map($registry->expand(...), $this->validBlocks($page, $validator)),
        ])->withViewData($meta);
    }

    /**
     * The blocks that are still valid: one may have been changed or removed since the page was saved,
     * and losing one block is better for a visitor than losing the page.
     *
     * @return list<stdClass>
     */
    private function validBlocks(Page $page, PageValidator $validator): array
    {
        $violations = $validator->check($page->blocks);

        if ($violations === []) {
            return $page->blocks;
        }

        Log::error("Page [$page->path] has blocks that are not valid, left out of the public site.", ['violations' => $violations]);

        return array_values(array_filter(
            $page->blocks,
            fn (int $index): bool => ! array_any(
                $violations,
                fn ($violation): bool => $violation->path === '' || str_starts_with($violation->path.'/', "/$index/"),
            ),
            ARRAY_FILTER_USE_KEY,
        ));
    }
}
