<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuthProvider;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\AbstractUser as ProviderUser;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

class ProviderLoginController extends Controller
{
    /**
     * Send the visitor to the provider's consent screen.
     */
    public function redirect(string $driver): SymfonyRedirectResponse
    {
        return $this->socialite($driver)->redirect();
    }

    /**
     * Sign in the person the provider vouches for, if their email domain is allowed.
     */
    public function callback(Request $request, string $driver): RedirectResponse
    {
        $provider = AuthProvider::usable($driver) ?? abort(404);

        try {
            $account = $this->socialite($driver)->user();
        } catch (Throwable) {
            // Consent denied, expired or forged state, provider unreachable.
            return $this->refuse();
        }

        $email = Str::lower((string) $account->getEmail());

        if (! $account instanceof ProviderUser || $email === '' || ! $this->emailIsVerified($driver, $account) || ! $provider->allows($email)) {
            return $this->refuse();
        }

        $user = $this->userFor($email, $account);

        if ($user->hasEnabledTwoFactorAuthentication()) {
            // Same hand-off Fortify uses after a password login, so the second factor still applies.
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => false]);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(config('fortify.home'));
    }

    private function socialite(string $driver): Provider
    {
        $provider = AuthProvider::usable($driver) ?? abort(404);

        config(["services.$driver" => [
            'client_id' => $provider->client_id,
            'client_secret' => $provider->client_secret,
            'redirect' => route('auth.provider.callback', $driver),
        ]]);

        return Socialite::driver($driver);
    }

    private function emailIsVerified(string $driver, ProviderUser $account): bool
    {
        return match ($driver) {
            'google' => ($account->getRaw()['email_verified'] ?? false) === true,
            // Socialite's GitHub driver only ever returns the primary address when GitHub has verified it.
            'github' => true,
            default => false,
        };
    }

    private function userFor(string $email, ProviderUser $account): User
    {
        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        if ($user === null) {
            $user = User::create([
                'name' => $account->getName() ?: Str::before($email, '@'),
                'email' => $email,
                'password' => Str::password(64),
            ]);
        } elseif ($user->email_verified_at === null) {
            // Nobody proved they own this address yet, so whoever registered it may not be its owner:
            // revoke every way in they may have set up before handing the account to the person
            // the provider vouches for. Their open sessions end with the password change.
            $user->forceFill([
                'password' => Str::password(64),
                'remember_token' => Str::random(60),
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ]);
            $user->passkeys()->delete();
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return $user;
    }

    private function refuse(): RedirectResponse
    {
        return redirect()->route('login')->withErrors([
            'email' => __('This account cannot sign in with that provider.'),
        ]);
    }
}
