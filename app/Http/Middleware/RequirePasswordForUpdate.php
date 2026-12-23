<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RequirePassword;

/**
 * Asks for the password, and remembers that what was sent is lost: the person comes back to the screen and has to be told.
 */
class RequirePasswordForUpdate extends RequirePassword
{
    /** The name in the session. */
    public const string INTERRUPTED = 'updates.interrupted';

    public function handle($request, Closure $next, $redirectToRoute = null, $passwordTimeoutSeconds = null)
    {
        if ($this->shouldConfirmPassword($request)) {
            $request->session()->put(self::INTERRUPTED, true);
        }

        return parent::handle($request, $next, $redirectToRoute, $passwordTimeoutSeconds);
    }
}
