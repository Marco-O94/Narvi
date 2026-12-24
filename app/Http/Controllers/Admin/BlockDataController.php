<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\LiveData;
use App\Models\Page;
use App\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\SchemaValidator;
use stdClass;

class BlockDataController extends Controller
{
    /**
     * What the source of a block answers to these props, for the builder. Null when visitors would not see the block.
     */
    public function __invoke(Request $request, BlockRegistry $registry, SchemaValidator $schemas, LiveData $liveData): JsonResponse
    {
        // From the raw body because input() turns {} into [], trims strings and replaces empty ones with null.
        $sent = json_decode($request->getContent());
        $type = $sent->type ?? null;
        $language = $sent->language ?? null;
        $page = $sent->page ?? null;
        $props = $sent->props ?? null;
        $block = is_string($type) ? $registry->blocks[$type] ?? null : null;

        return response()->json(['data' => $block?->data !== null && $props instanceof stdClass && $schemas->check($props, $block->props, 'props') === []
            ? $liveData->ask($block, $props, is_string($language) ? $language : Site::current()->language, is_int($page) ? Page::query()->find($page) : null)
            : null]);
    }
}
