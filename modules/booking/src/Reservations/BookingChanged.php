<?php

namespace Narvi\Booking\Reservations;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something happened to a booking. It is sent inside the transaction that changes it, so a listener only writes to the database: what it writes is then there exactly when
 * the change is.
 */
final readonly class BookingChanged
{
    use Dispatchable;

    /**
     * @param  string  $what  as in the history of the booking: "placed", a state, "accepted" (a request, before the state that follows), "moved", "assigned", "processing", "payment_failed", "refunded" or "problem", and from the panel
     *                        "paid_outside", "no_show", "came", "problem_ended", "kept" (nothing more goes back) or "secret" (its page has another address)
     * @param  array<string, mixed>  $data  amounts, times and codes, never a name or an address
     */
    public function __construct(public Booking $booking, public string $what, public array $data = []) {}
}
