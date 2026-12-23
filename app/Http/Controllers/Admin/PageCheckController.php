<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\PageWarnings;
use App\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Pages\PageValidator;

class PageCheckController extends Controller
{
    /**
     * Say what stops unsaved blocks from being published, and what is likely a mistake in them, as validate_page of the MCP server does.
     * With "part" they are those of the header or the footer of the site, which are stored without a section around them.
     */
    public function __invoke(Request $request, PageValidator $validator, BlockRegistry $registry): JsonResponse
    {
        // From the raw body because input() turns {} into [], trims strings and replaces empty ones with null.
        $sent = json_decode($request->getContent());
        $blocks = $sent->blocks ?? null;
        $path = $sent->path ?? null;
        $violations = $validator->check($blocks);

        if ($violations === [] && ! in_array($sent->part ?? null, Site::BLOCKS, true)) {
            $violations = $validator->inSections($blocks)[2];
        }

        return response()->json([
            'violations' => $violations,
            'warnings' => $violations === [] ? PageWarnings::for($blocks, $registry, is_string($path) ? $path : null) : [],
        ]);
    }
}
