<?php

namespace Narvi\Shop\Payments;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Narvi\Payments\Refund as SharedRefund;

/**
 * Money that goes back to a buyer.
 *
 * @property int $order_id
 * @property int $shipping the part of the delivery
 * @property list<array{line: int, quantity: int, amount: int, restock: bool}> $lines
 * @property int $free_amount a part that belongs to no line
 * @property list<array{rate: int, goods: int, shipping: int, gross: int, vat: int}> $vat
 * @property string $reason
 * @property int|null $user_id
 * @property-read Payment|null $payment
 */
#[Table('shop_refunds')]
class Refund extends SharedRefund
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...parent::casts(), 'lines' => 'array', 'vat' => 'array'];
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
