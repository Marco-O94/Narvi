<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PageRequest;
use App\Models\Page;
use App\PageWarnings;
use App\Site;
use App\SiteFrame;
use App\StoredText;
use App\Theme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;
use stdClass;

class PageCheckController extends Controller
{
    /**
     * Say what stops unsaved blocks from being published, and what is likely a mistake in them, as validate_page of the MCP server does.
     * With "part" they are those of the header or the footer of the site, which are stored without a section around them, or of a "template" of pages.
     * With "fields" it also says why a save would refuse these values of the page, which "id" names when it exists.
     */
    public function __invoke(Request $request, PageValidator $validator, BlockRegistry $registry, SiteFrame $frame): JsonResponse
    {
        // From the raw body because input() turns {} into [], trims strings and replaces empty ones with null.
        $sent = json_decode($request->getContent());
        $blocks = $sent->blocks ?? null;
        $path = $sent->path ?? null;
        $violations = ($sent->part ?? null) === 'template' ? $validator->checkTemplate($blocks) : $validator->check($blocks);

        if ($violations === [] && ! in_array($sent->part ?? null, Site::BLOCKS, true)) {
            $violations = $validator->inSections($blocks, ($sent->layout ?? null) === 'blank')[2];
        }

        $fields = $request->input('fields');
        $id = $request->input('id');

        // What is stored says which template it is inside, and the layout is the one on the screen.
        $stored = (is_int($id) ? Page::query()->find($id) : null) ?? new Page;
        $stored->layout = in_array($sent->layout ?? null, Page::LAYOUTS, true) ? $sent->layout : $stored->layout;

        $theme = $sent->theme ?? null;
        $page = new Page(['layout' => 'blank', 'theme' => $theme instanceof stdClass ? $theme : null]);
        $themeErrors = [];

        foreach ($page->themeViolations() as $violation) {
            $themeErrors[$violation->file.$violation->path] = StoredText::ofViolation($violation->message);
        }

        return response()->json([
            // The colours that the builder draws the page with.
            ...$page->theme === null || $themeErrors !== [] ? [] : ['tokens' => Theme::tokens($page->look(Site::current()))],
            ...(is_array($fields) ? ['fields' => (object) [...$themeErrors, ...array_map(
                fn (array $messages): string => $messages[0],
                Validator::make($fields, Arr::only(
                    PageRequest::written($stored->exists ? $stored : null),
                    array_keys($fields),
                ))->errors()->messages(),
            )]] : []),
            'violations' => array_map(fn (Violation $violation): Violation => new Violation($violation->file, $violation->path, $violation->rule, StoredText::ofViolation($violation->message), $violation->found), $violations),
            'warnings' => $violations === [] ? PageWarnings::for($blocks, $registry, is_string($path) ? $path : null, $frame->around($stored)) : [],
        ]);
    }
}
