<?php

namespace Narvi\Payments;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One try to pay for something. Each module that takes money has its own table of them, with a key to what is sold, and a model that extends this one. Only Payments
 * changes it.
 *
 * @property string $id what the provider gets as our reference
 * @property string $provider the name in Providers
 * @property bool $is_test
 * @property PaymentStatus $status
 * @property string|null $method with what on the page of the provider, such as "klarna": what was chosen, and then what the provider says. Null when it is not known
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
 */
#[Unguarded]
#[Hidden(['url'])]
abstract class Payment extends Model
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
     * What the provider needs to show. Called outside a transaction.
     */
    abstract public function asked(): Asked;

    /**
     * What is paid for, locked until the end of the transaction, and before any payment.
     */
    abstract public function payable(): Model;

    /**
     * Keep what is sold while the money of this payment is taken. It is no question: true is a promise, and the pieces or the place are then held for ten more
     * minutes at least. With false nothing is taken.
     *
     * @param  Model  $payable  what payable() gave, still locked
     */
    abstract public function keep(Model $payable): bool;

    /**
     * Write a refund that somebody made on the site of the provider, as RefundStatus::Created and with the reference.
     *
     * @param  Model  $payable  what payable() gave, still locked
     * @param  bool  $mayBeTwice  a person wrote one down by hand with another amount, and it may be this one
     */
    abstract public function found(Model $payable, SeenRefund $seen, bool $mayBeTwice): Refund;

    /**
     * All the payments for the same thing, this one too, the newest first. Money is taken only for the newest.
     *
     * @return Builder<covariant self>
     */
    abstract public function siblings(): Builder;

    /**
     * @return HasMany<covariant Refund, $this>
     */
    abstract public function refunds(): HasMany;
}
