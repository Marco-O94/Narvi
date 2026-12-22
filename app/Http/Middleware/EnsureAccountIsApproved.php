<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsApproved
{
    /**
     * Keep accounts an administrator has not approved out of the panel.
     *
     * An account without approval is not a broken one: it may simply never need the panel,
     * like a customer of a shop module. Approval is about the panel, not about the account.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isApproved() === false) {
            return redirect()->route($request->user()->needs_approval ? 'approval.pending' : 'home');
        }

        return $next($request);
    }
}
