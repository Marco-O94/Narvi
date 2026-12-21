<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Site;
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

        abort_unless($page !== null || $request->routeIs('home'), 404);

        $site = Site::current();

        if ($page === null) {
            return Inertia::render('site/placeholder', [
                'title' => $site->name,
                'canOpenPanel' => $request->user()?->isApproved() === true,
            ])->withViewData(['title' => $site->name, 'language' => $site->language]);
        }

        $meta = [
            'title' => $page->path === '/' && $page->title === $site->name ? $site->name : "$page->title · $site->name",
            'description' => in_array($page->description, [null, ''], true) ? $site->description : $page->description,
        ];

        return Inertia::render('site/page', [
            ...$meta,
            'header' => array_map($registry->expand(...), $this->validBlocks('header', $site->header, $validator)),
            'blocks' => array_map($registry->expand(...), $this->validBlocks("page $page->path", $page->blocks, $validator)),
            'footer' => array_map($registry->expand(...), $this->validBlocks('footer', $site->footer, $validator)),
        ])->withViewData([...$meta, 'language' => $site->language]);
    }

    /**
     * The blocks that are still valid: one may have been changed or removed since they were saved,
     * and losing one block is better for a visitor than losing the page.
     *
     * @param  string  $owner  where the blocks are stored, for the log
     * @param  list<stdClass>  $blocks
     * @return list<stdClass>
     */
    private function validBlocks(string $owner, array $blocks, PageValidator $validator): array
    {
        $violations = $validator->check($blocks);

        if ($violations === []) {
            return $blocks;
        }

        Log::error("The $owner has blocks that are not valid, left out of the public site.", ['violations' => $violations]);

        return array_values(array_filter(
            $blocks,
            fn (int $index): bool => ! array_any(
                $violations,
                fn ($violation): bool => $violation->path === '' || str_starts_with($violation->path.'/', "/$index/"),
            ),
            ARRAY_FILTER_USE_KEY,
        ));
    }
}
