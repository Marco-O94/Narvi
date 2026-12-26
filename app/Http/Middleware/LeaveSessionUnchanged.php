<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * For what the panel asks for in the background. A request writes back the whole session it read at its start, so one that
 * runs next to a save would remove the errors or the message that the save left for the next screen.
 */
class LeaveSessionUnchanged
{
    /**
     * @param  Closure(Request): Response  $next
     * @param  string|null  $kind  "prefetch" on routes that people also open: only what the panel loads ahead of a click. "idle" on
     *                             what a screen asks for by itself, with nobody there: the session ends in time all the same
     */
    public function handle(Request $request, Closure $next, ?string $kind = null): Response
    {
        $response = $next($request);

        // A redirect, such as the one to the password, leaves in the session the address to come back to.
        if ($kind === 'prefetch' && (! $request->prefetch() || $response->isRedirection())) {
            return $response;
        }

        // Set after the checks of the request, which it would change. StartSession then writes nothing.
        $request->attributes->set('precognitive', true);

        // The session still counts as used: who only edits must not be signed out. The other drivers cannot do it in one step.
        if ($kind !== 'idle' && config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('id', $request->session()->getId())
                ->update(['last_activity' => now()->getTimestamp()]);
        }

        return $response;
    }
}
