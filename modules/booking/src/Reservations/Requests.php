<?php

namespace Narvi\Booking\Reservations;

use App\RevisionConflict;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Narvi\Booking\Refused;

/**
 * What a person answers to a visitor who asked for a booking. Without an answer Holds ends it.
 */
final class Requests
{
    /**
     * It is confirmed at once when nothing is due online, and else it waits for its payment as one that a person made.
     *
     * @param  CarbonInterface|null  $payUntil  how long the place waits for the money, when something is due online
     * @param  int|null  $revision  the one that the person saw
     *
     * @throws Refused when it was answered or taken back already, or its time to answer is over
     * @throws ValidationException when it is not the revision that was seen
     */
    public static function accept(Booking $booking, ?CarbonInterface $payUntil = null, ?int $userId = null, ?int $revision = null): Booking
    {
        return DB::transaction(function () use ($booking, $payUntil, $userId, $revision): Booking {
            $booking = self::waiting($booking, $revision);

            if ($booking->due_now > 0 && $payUntil === null) {
                throw new Refused('payment');
            }

            $booking->update(['answered_at' => now()]);
            $booking->tell('accepted', userId: $userId);

            if ($booking->due_now === 0) {
                return Reservations::confirm($booking) ? $booking : throw new Refused('ended');
            }

            $booking->move(BookingStatus::Pending);

            return Reservations::keep($booking, $payUntil->min($booking->starts_at)) ? $booking : throw new Refused('ended');
        });
    }

    /**
     * Its place is free at once.
     *
     * @param  string  $reason  which the visitor reads
     * @param  int|null  $revision  as for accept()
     *
     * @throws Refused
     * @throws ValidationException
     */
    public static function refuse(Booking $booking, string $reason, ?int $userId = null, ?int $revision = null): Booking
    {
        return DB::transaction(function () use ($booking, $reason, $userId, $revision): Booking {
            $booking = self::waiting($booking, $revision);
            $booking->update(['answered_at' => now(), 'refusal' => $reason]);
            Reservations::free($booking);
            $booking->move(BookingStatus::Refused, userId: $userId);

            return $booking;
        });
    }

    private static function waiting(Booking $booking, ?int $revision): Booking
    {
        $booking = Booking::locked($booking->id);

        // Its place is not its own any more once the time is over, also before the schedule says so.
        if ($booking->status !== BookingStatus::Requested || $booking->hold_until <= now()) {
            throw new Refused('ended');
        }

        if ($revision !== null) {
            RevisionConflict::check('booking', $revision, $booking->revision, 'booking_get_booking');
        }

        return $booking;
    }
}
