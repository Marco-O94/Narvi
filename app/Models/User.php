<?php

namespace App\Models;

use App\Site;
use Database\Factories\UserFactory;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;
use Narvi\Core\Modules\AccountPolicy;
use SensitiveParameter;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property bool $is_admin
 * @property Carbon|null $approved_at
 * @property bool $needs_approval
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property string|null $language that of the panel for this account: see App\PanelLanguage. Null is that of the browser
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'tokens'])]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    protected static function booted(): void
    {
        // Here and not where people register: a module may create accounts too.
        // Not an arrow function: returning false would cancel the creation.
        static::creating(function (User $user): void {
            $user->needs_approval ??= app(AccountPolicy::class)->needsApproval();
        });

        // The table of Sanctum has no foreign key to do it.
        static::deleted(fn (User $user) => $user->tokens()->delete());
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'approved_at' => 'datetime',
            'needs_approval' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * With the name of the site, not of the application: an authenticator app would list every Narvi site as the same.
     */
    public function twoFactorQrCodeUrl(): string
    {
        return app(TwoFactorAuthenticationProvider::class)->qrCodeUrl(Site::current()->name, $this->email, Fortify::currentEncrypter()->decrypt($this->two_factor_secret));
    }

    /**
     * The language of the mails about the account itself, such as the one for a new password. Null leaves that of the page they were asked for on.
     */
    public function preferredLocale(): ?string
    {
        return $this->language;
    }

    /**
     * Once the answer is sent: how long the mail takes, or that it fails, which goes to the log, would tell a stranger that the account is there.
     */
    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        // The language of the page is gone by then.
        $notification = (new ResetPassword($token))->locale($this->preferredLocale() ?? app()->getLocale());

        defer(fn () => $this->notify($notification));
    }

    /**
     * Whether an administrator has let this account into the panel.
     */
    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    /**
     * The accounts that an administrator can let in now. Only verified ones can be approved.
     *
     * @return Builder<self>
     */
    public static function waiting(): Builder
    {
        return self::query()->whereNull('approved_at')->where('needs_approval', true)->whereNotNull('email_verified_at');
    }

    /**
     * Give this account every right. Only a command may call it: no request may ever set these.
     */
    public function makeAdministrator(): void
    {
        $this->forceFill([
            'is_admin' => true,
            'approved_at' => $this->approved_at ?? $this->freshTimestamp(),
            'email_verified_at' => $this->email_verified_at ?? $this->freshTimestamp(),
        ])->save();
    }

    /**
     * An access token as the panel lists it.
     *
     * @return array{id: int, name: string, scope: string, lastUsedAt: string|null, expiresAt: string|null, expired: bool}
     */
    public static function tokenRow(PersonalAccessToken $token): array
    {
        return [
            'id' => $token->id,
            'name' => $token->name,
            // Each scope includes the ones before it: see TokenRequest::SCOPES.
            'scope' => (string) array_last($token->abilities),
            'lastUsedAt' => $token->last_used_at?->diffForHumans(),
            'expiresAt' => $token->expires_at?->toDateString(),
            'expired' => $token->expires_at?->isPast() ?? false,
        ];
    }

    /**
     * @return HasMany<AuthIdentity, $this>
     */
    public function identities(): HasMany
    {
        return $this->hasMany(AuthIdentity::class);
    }
}
