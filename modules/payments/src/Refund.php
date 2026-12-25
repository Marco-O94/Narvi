<?php

namespace Narvi\Payments;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money of a payment that goes back. Each module that takes money has its own table of them. The module writes one, with all that it stands for, and from then on
 * only Refunds changes it.
 *
 * @property string $id the key by which the provider makes only one
 * @property string|null $payment_id
 * @property RefundStatus $status
 * @property int $amount
 * @property string|null $reference
 * @property bool $is_outside made on the site of the provider, or in another way
 * @property Carbon|null $check_at
 * @property int $checks
 * @property string|null $error
 * @property Carbon|null $done_at it stays when the bank returns it later
 * @property Carbon|null $created_at
 * @property-read Payment|null $payment
 */
#[Unguarded]
abstract class Refund extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => RefundStatus::class, 'is_outside' => 'boolean', 'check_at' => 'datetime', 'done_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<covariant Payment, $this>
     */
    abstract public function payment(): BelongsTo;
}
