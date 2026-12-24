<?php

namespace Narvi\Seo;

use App\Http\Controllers\Site\PageController;
use App\Models\Integration;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The file that proves to IndexNow that the site speaks for itself.
 */
class IndexNowKeyController
{
    public function __invoke(Request $request, string $key): Response
    {
        return $key === IndexNow::key() && Integration::connected(IndexNow::NAME) !== null
            ? response($key)->header('Content-Type', 'text/plain; charset=UTF-8')
            : app(PageController::class)($request);
    }
}
