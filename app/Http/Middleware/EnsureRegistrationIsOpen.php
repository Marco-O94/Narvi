<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRegistrationIsOpen
{
    /**
     * Hide the registration pages while an administrator has closed registration.
     *
     * Fortify registers those routes itself, so they are matched by name here.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('register', 'register.store') && ! Setting::registrationIsOpen()) {
            abort(404);
        }

        return $next($request);
    }
}
