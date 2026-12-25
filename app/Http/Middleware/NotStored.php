<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * For the pages about what one visitor buys, in any module: no cache, no history and no search engine keeps them, and no other site learns their address. One with a secret in it
 * is not even said to this site, which writes down where a visitor came from.
 */
final class NotStored
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Without HTTPS the browser cannot encrypt, and Inertia would stop updating the address.
        Inertia::encryptHistory($request->isSecure());
        $response = $next($request);
        $response->setEtag(null);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex');
        // Not "no-referrer": the forms of the page would come without an origin.
        $response->headers->set('Referrer-Policy', $request->route('secret') === null && $request->route('token') === null ? 'same-origin' : 'strict-origin');

        return $response;
    }
}
