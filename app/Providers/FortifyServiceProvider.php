<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Models\AuthProvider;
use App\PanelLanguage;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse as FailedPasswordResetResponseContract;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Responses\FailedPasswordResetResponse;
use Laravel\Fortify\Http\Responses\LogoutResponse;
use Laravel\Fortify\Http\Responses\SuccessfulPasswordResetLinkRequestResponse;
use Narvi\Core\Modules\AccountPolicy;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(LogoutResponseContract::class, fn (): LogoutResponse => new class extends LogoutResponse
        {
            public function toResponse($request)
            {
                Inertia::clearHistory();

                return parent::toResponse($request);
            }
        });

        // Neither answer tells a stranger who has an account. Asking twice within a minute would too: only an account is told to wait.
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, fn () => new SuccessfulPasswordResetLinkRequestResponse(PasswordBroker::RESET_LINK_SENT));
        $this->app->bind(FailedPasswordResetResponseContract::class, fn () => new FailedPasswordResetResponse(PasswordBroker::INVALID_TOKEN));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
            'canRegister' => app(AccountPolicy::class)->allowsRegistration(),
            'providers' => AuthProvider::query()->where('enabled', true)->get()
                ->filter(fn (AuthProvider $provider): bool => $provider->isComplete())
                ->map(fn (AuthProvider $provider): array => ['driver' => $provider->driver, 'label' => $provider->label()])
                ->values(),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return $this->limit(5, $request->session()->get('login.id'), $request->filled('recovery_code') ? 'recovery_code' : 'code');
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return $this->limit(5, $throttleKey, Fortify::username());
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return $this->limit(
                10,
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }

    /**
     * Limit the attempts in a minute, and say how long to wait: at the field of a form, or else in the answer 429 with its headers.
     */
    private function limit(int $attempts, mixed $key, ?string $field = null): Limit
    {
        // The limiter runs before SetPanelLanguage.
        return Limit::perMinute($attempts)->by($key)->response(fn (Request $request, array $headers) => PanelLanguage::during($request, function () use ($request, $headers, $field): never {
            $message = __('Too many attempts. Try again in :seconds seconds.', ['seconds' => $headers['Retry-After']]);

            throw $field === null || $request->expectsJson()
                ? new ThrottleRequestsException($message, headers: $headers)
                : ValidationException::withMessages([$field => $message])->status(429);
        }));
    }
}
