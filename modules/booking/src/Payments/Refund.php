<?php

namespace Narvi\Booking\Payments;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Narvi\Booking\Reservations\Booking;
use Narvi\Payments\Refund as SharedRefund;

/**
 * Money that goes back to who booked.
 *
 * @property int $booking_id
 * @property string $reason
 * @property int|null $user_id
 * @property-read Payment|null $payment
 * @property-read Booking $booking
 */
#[Table('booking_refunds')]
class Refund extends SharedRefund
{
    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
