<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Whether a change behind the RequirePassword middleware would ask for the password now. What is sent with it is lost then, so a
     * screen leads to the password first, with a link to a route behind the same middleware, and shows the change afterwards.
     */
    protected static function isLocked(Request $request): bool
    {
        return now()->getTimestamp() - (int) $request->session()->get('auth.password_confirmed_at', 0) >= (int) config('auth.password_timeout', 10800);
    }
}
