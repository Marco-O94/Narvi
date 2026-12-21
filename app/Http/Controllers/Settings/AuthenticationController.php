<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AuthProviderUpdateRequest;
use App\Models\AuthProvider;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticationController extends Controller
{
    /**
     * Show the external sign-in providers.
     */
    public function edit(): Response
    {
        $stored = AuthProvider::query()->get()->keyBy('driver');

        return Inertia::render('settings/authentication', [
            'providers' => collect(AuthProvider::DRIVERS)->map(fn (string $label, string $driver): array => [
                'driver' => $driver,
                'label' => $label,
                'enabled' => (bool) $stored->get($driver)?->enabled,
                'clientId' => $stored->get($driver)?->client_id,
                // The secret itself never leaves the server.
                'hasSecret' => filled($stored->get($driver)?->client_secret),
                'allowedDomains' => $stored->get($driver)->allowed_domains ?? [],
                'callbackUrl' => route('auth.provider.callback', $driver),
            ])->values(),
        ]);
    }

    /**
     * Save one provider's settings.
     */
    public function update(AuthProviderUpdateRequest $request, string $driver): RedirectResponse
    {
        $provider = AuthProvider::query()->firstOrNew(['driver' => $driver]);

        $provider->fill($request->safe()->only(['enabled', 'client_id', 'allowed_domains']));

        if (filled($request->validated('client_secret'))) {
            $provider->client_secret = $request->validated('client_secret');
        }

        $provider->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':provider settings saved.', ['provider' => $provider->label()])]);

        return back();
    }
}
