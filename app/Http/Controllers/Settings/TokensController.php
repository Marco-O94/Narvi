<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\TokenRequest;
use App\Listing;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Inertia\Inertia;
use Inertia\Response;

class TokensController extends Controller
{
    /**
     * Show the access tokens of the user.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('settings/tokens', [
            'tokens' => Listing::page($request, $request->user()->tokens()->getQuery()->latest('id'), ['name'], User::tokenRow(...)),
            'endpoint' => url('/mcp'),
            'today' => Date::today()->toDateString(),
        ]);
    }

    /**
     * Create a token, and show its secret this once.
     */
    public function store(TokenRequest $request): Response
    {
        $expiresOn = $request->validated('expires_on');

        $token = $request->user()->createToken(
            $request->validated('name'),
            TokenRequest::SCOPES[$request->validated('scope')],
            $expiresOn === null ? null : Date::parse($expiresOn)->endOfDay(),
        );

        // Answers with the page and not with a redirect, which would write the secret to the stored session. Flash data
        // also stays out of the history of the browser.
        Inertia::flash('secret', $token->plainTextToken);

        return $this->index($request);
    }

    /**
     * Revoke a token of the user.
     */
    public function destroy(Request $request, string $token): RedirectResponse
    {
        $request->user()->tokens()->findOrFail($token)->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Token revoked.')]);

        return back();
    }
}
