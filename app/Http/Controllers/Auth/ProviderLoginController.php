<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuthIdentity;
use App\Models\AuthProvider;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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

        $subject = (string) $account->getId();

        if (! $account instanceof ProviderUser || $email === '' || $subject === ''
            || ! $this->providerVouchesFor($driver, $account, $email) || ! $provider->allows($email)) {
            return $this->refuse();
        }

        $user = $this->userFor($driver, $subject, $email, $account);

        if ($user === null) {
            return $this->refuse();
        }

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

    /**
     * Whether the provider itself stands behind this address belonging to this person.
     */
    private function providerVouchesFor(string $driver, ProviderUser $account, string $email): bool
    {
        $raw = $account->getRaw();
        $domain = Str::afterLast($email, '@');

        return match ($driver) {
            // "hd" is Google's own statement that the account is managed by that domain. Without it the
            // address was only checked once, when the account was made, and may have changed hands since.
            'google' => ($raw['email_verified'] ?? false) === true
                && (in_array($domain, ['gmail.com', 'googlemail.com'], true) || ($raw['hd'] ?? null) === $domain),
            // Socialite's GitHub driver only ever returns the primary address when GitHub has verified it.
            'github' => true,
            default => false,
        };
    }

    /**
     * The user this provider account signs in, or null when the address belongs to another account.
     */
    private function userFor(string $driver, string $subject, string $email, ProviderUser $account): ?User
    {
        $identity = AuthIdentity::query()->where('driver', $driver)->where('subject', $subject)->first();

        if ($identity !== null) {
            return $identity->user;
        }

        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        if ($user !== null && $user->hasVerifiedEmail() && $user->identities()->where('driver', $driver)->exists()) {
            // The address is already tied to a different account at this provider. An unverified
            // user is not protected by this: whoever holds it may not own the address.
            return null;
        }

        return DB::transaction(function () use ($user, $driver, $subject, $email, $account): User {
            return $this->link($user, $driver, $subject, $email, $account);
        });
    }

    /**
     * Tie the provider account to the user with this address, creating or reclaiming the user first.
     */
    private function link(?User $user, string $driver, string $subject, string $email, ProviderUser $account): User
    {
        if ($user === null) {
            $user = User::create([
                'name' => $account->getName() ?: Str::before($email, '@'),
                'email' => $email,
                'password' => Str::password(64),
            ]);
        } elseif ($user->email_verified_at === null) {
            // Nobody proved they own this address yet, so whoever registered it may not be its owner:
            // revoke every way in they may have set up, and every right they were given, before handing
            // the account to the person the provider vouches for. Their open sessions end with the
            // password change.
            $user->forceFill([
                'approved_at' => null,
                'is_admin' => false,
                'password' => Str::password(64),
                'remember_token' => Str::random(60),
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ]);
            $user->passkeys()->delete();
            $user->identities()->delete();
            $user->tokens()->delete();
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        $user->identities()->create(['driver' => $driver, 'subject' => $subject]);

        return $user;
    }

    private function refuse(): RedirectResponse
    {
        return redirect()->route('login')->withErrors([
            'email' => __('This account cannot sign in with that provider.'),
        ]);
    }
}
