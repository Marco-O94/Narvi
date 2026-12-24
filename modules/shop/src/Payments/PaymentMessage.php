<?php

namespace Narvi\Shop\Payments;

use App\Models\Integration;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * That a provider sent a message, by which a second copy is known. Its text is not kept.
 *
 * @property int $id
 * @property string $provider
 * @property string $message_id
 * @property string $type
 * @property string|null $payment_id
 * @property Carbon $received_at
 * @property Carbon|null $handled_at
 */
#[Table('shop_payment_messages')]
#[Unguarded]
class PaymentMessage extends Model
{
    public $timestamps = false;

    /**
     * Those that came since the provider has its present keys. The ones of before say nothing about the signing secret of now.
     *
     * @return Builder<self>
     */
    public static function since(string $provider, Integration $connection): Builder
    {
        return self::query()->where('provider', $provider)->where('received_at', '>=', $connection->connected_at);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['received_at' => 'datetime', 'handled_at' => 'datetime'];
    }
}
