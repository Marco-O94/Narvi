<?php

namespace Narvi\Shop\Customers;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Narvi\Shop\Orders\Order;

/**
 * @property string $token_hash SHA-256 of what the mail holds
 * @property string $email
 * @property string $email_hash
 * @property string $language
 * @property Carbon $expires_at
 */
#[Table('shop_sign_in_links')]
#[Unguarded]
class SignInLink extends Model
{
    public const int MINUTES = 30;

    protected $primaryKey = 'token_hash';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['email' => 'encrypted', 'expires_at' => 'datetime'];
    }

    /**
     * @return string the token, which is only in the mail
     */
    public static function add(string $email, string $language): string
    {
        self::query()->create(['token_hash' => hash('sha256', $token = Str::random(48)), 'email' => $email, 'email_hash' => Order::emailHash($email), 'language' => $language, 'expires_at' => now()->addMinutes(self::MINUTES)]);

        return $token;
    }

    public static function at(string $token, bool $lock = false): ?self
    {
        return self::query()->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->when($lock, fn ($links) => $links->lockForUpdate())->first();
    }
}
