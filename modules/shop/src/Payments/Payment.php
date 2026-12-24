<?php

namespace Narvi\Shop\Payments;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Narvi\Shop\Orders\Order;

/**
 * One try to pay an order. Only Payments changes it.
 *
 * @property string $id what the provider gets as our reference
 * @property int $order_id
 * @property string $provider the name in Providers
 * @property bool $is_test
 * @property PaymentStatus $status
 * @property int $amount what was asked, in the smallest unit of the currency
 * @property string $currency
 * @property int|null $received what the provider says that it got
 * @property string|null $received_currency
 * @property string|null $reference what the provider calls it, once its page exists
 * @property string|null $charge what a refund names
 * @property string|null $url the page of the provider
 * @property Carbon $closes_at when that page ends
 * @property Carbon|null $check_at when the schedule asks the provider next
 * @property int $checks
 * @property Carbon|null $asked_at when anybody asked last
 * @property string|null $error in plain words, for the panel
 * @property Carbon|null $paid_at
 * @property Carbon|null $created_at
 * @property-read Order $order
 */
#[Table('shop_payments')]
#[Unguarded]
#[Hidden(['url'])]
class Payment extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_test' => 'boolean', 'status' => PaymentStatus::class, 'url' => 'encrypted', 'closes_at' => 'datetime', 'check_at' => 'datetime', 'asked_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
