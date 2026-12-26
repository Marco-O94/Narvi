<?php

namespace App\Http\Middleware;

use App\Http\PanelErrorPage;
use App\PanelLanguage;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetPanelLanguage
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! PanelErrorPage::isPanel($request)) {
            return $next($request);
        }

        return PanelLanguage::during($request, fn (): Response => $next($request));
    }
}
