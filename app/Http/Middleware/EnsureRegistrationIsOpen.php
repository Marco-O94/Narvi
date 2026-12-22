<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Narvi\Core\Modules\AccountPolicy;
use Symfony\Component\HttpFoundation\Response;

class EnsureRegistrationIsOpen
{
    public function __construct(private AccountPolicy $accounts) {}

    /**
     * Hide the registration pages while nobody may register.
     *
     * Fortify registers those routes itself, so they are matched by name here.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('register', 'register.store') && ! $this->accounts->allowsRegistration()) {
            abort(404);
        }

        return $next($request);
    }
}
