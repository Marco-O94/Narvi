<?php

namespace Narvi\Shop\Checkout;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Pieces that wait for the payment of an order. Once "expires_at" has passed it counts for nothing, also when nobody deleted it.
 *
 * @property int $id
 * @property int $order_id
 * @property int $variant_id
 * @property int $quantity
 * @property Carbon $expires_at
 */
#[Table('shop_reservations')]
#[Fillable(['order_id', 'variant_id', 'quantity', 'expires_at'])]
class Reservation extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }
}
