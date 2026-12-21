<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PageBlocksRequest;
use Illuminate\Http\JsonResponse;
use Narvi\Core\Blocks\BlockRegistry;

class PagePreviewController extends Controller
{
    /**
     * Expand unsaved blocks into the tree the public site would show.
     */
    public function __invoke(PageBlocksRequest $request, BlockRegistry $registry): JsonResponse
    {
        return response()->json(['blocks' => array_map($registry->expand(...), $request->blocks())]);
    }
}
