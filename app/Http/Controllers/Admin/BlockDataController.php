<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\LiveData;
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
        $props = $sent->props ?? null;
        $block = is_string($type) ? $registry->blocks[$type] ?? null : null;

        return response()->json(['data' => $block?->data !== null && $props instanceof stdClass && $schemas->check($props, $block->props, 'props') === []
            ? $liveData->ask($block, $props)
            : null]);
    }
}
