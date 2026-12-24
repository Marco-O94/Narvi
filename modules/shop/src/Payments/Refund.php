<?php

namespace Narvi\Shop\Payments;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money that goes back to a buyer.
 *
 * @property string $id the key by which the provider makes only one
 * @property int $order_id
 * @property string|null $payment_id
 * @property RefundStatus $status
 * @property int $amount
 * @property int $shipping the part of the delivery
 * @property list<array{line: int, quantity: int, amount: int, restock: bool}> $lines
 * @property int $free_amount a part that belongs to no line
 * @property list<array{rate: int, goods: int, shipping: int, gross: int, vat: int}> $vat
 * @property string $reason
 * @property string|null $reference
 * @property bool $is_outside made on the site of the provider
 * @property int|null $user_id
 * @property Carbon|null $check_at
 * @property int $checks
 * @property string|null $error
 * @property Carbon|null $done_at it stays when the bank returns it later
 * @property Carbon|null $created_at
 * @property-read Payment|null $payment
 */
#[Table('shop_refunds')]
#[Unguarded]
class Refund extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => RefundStatus::class, 'lines' => 'array', 'vat' => 'array', 'is_outside' => 'boolean', 'check_at' => 'datetime', 'done_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
