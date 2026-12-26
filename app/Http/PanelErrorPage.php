<?php

namespace App\Http;

use App\PanelLanguage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * What the panel and the sign-in pages show in production in place of the plain error page of Laravel. It gets the status
 * and nothing about the exception.
 */
final class PanelErrorPage
{
    public static function render(Response $response, Request $request): Response
    {
        $status = $response->getStatusCode();

        if (! app()->isProduction()
            || ! in_array($status, [403, 404, 410, 419, 429, 500, 503], true)
            // During an update the assets may be missing: errors/503.blade.php needs none.
            || app()->isDownForMaintenance()
            || $request->expectsJson()
            // What /mcp answers to a client that did not ask for JSON.
            || $response instanceof JsonResponse
            // The browser shows a message instead, and what was typed stays on screen: see http-errors.ts.
            || ($request->inertia() && ! $request->isMethod('GET'))
            || ! self::isPanel($request)) {
            return $response;
        }

        return rescue(function () use ($request, $response, $status): Response {
            // The error may come before SetPanelLanguage and HandleInertiaRequests.
            $page = PanelLanguage::during($request, fn (): Response => Inertia::render('error', ['status' => $status, 'panelLanguage' => app()->getLocale()])->toResponse($request)->setStatusCode($status));
            $page->headers->add(array_intersect_key($response->headers->all(), ['retry-after' => null]));

            return $page;
        }, $response);
    }

    /**
     * Whether a request is for the panel or for a sign-in page.
     */
    public static function isPanel(Request $request): bool
    {
        return $request->is('admin', 'admin/*', 'settings', 'settings/*') || array_any(
            $request->route()?->gatherMiddleware() ?? [],
            fn (mixed $middleware): bool => is_string($middleware) && preg_match('/^(auth|guest)(:|$)/', $middleware) === 1,
        );
    }
}
