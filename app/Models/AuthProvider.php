<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * An external sign-in provider, configured from the admin panel.
 *
 * @property int $id
 * @property string $driver
 * @property string|null $client_id
 * @property string|null $client_secret
 * @property list<string> $allowed_domains
 * @property bool $enabled
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['driver', 'client_id', 'client_secret', 'allowed_domains', 'enabled'])]
#[Hidden(['client_secret'])]
class AuthProvider extends Model
{
    /**
     * Supported drivers. Both return an email address the provider has verified.
     *
     * @var array<string, string>
     */
    public const array DRIVERS = [
        'google' => 'Google',
        'github' => 'GitHub',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'client_secret' => 'encrypted',
            'allowed_domains' => 'array',
            'enabled' => 'boolean',
        ];
    }

    /**
     * The provider for a driver, only if people can sign in with it right now.
     */
    public static function usable(string $driver): ?self
    {
        $provider = self::query()->where('driver', $driver)->where('enabled', true)->first();

        return $provider?->isComplete() ? $provider : null;
    }

    public function isComplete(): bool
    {
        return array_key_exists($this->driver, self::DRIVERS)
            && filled($this->client_id)
            && filled($this->client_secret)
            && $this->allowed_domains !== [];
    }

    /**
     * Whether an email address belongs to one of the allowed domains. Subdomains do not match.
     */
    public function allows(string $email): bool
    {
        return in_array(Str::lower(Str::afterLast($email, '@')), $this->allowed_domains, true);
    }

    public function label(): string
    {
        return self::DRIVERS[$this->driver] ?? $this->driver;
    }
}
