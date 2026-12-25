<?php

namespace Narvi\Booking\Reservations;

use App\RevisionConflict;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Narvi\Booking\Refused;
use Narvi\Payments\Money;
use Narvi\Payments\ProviderUnreachable;

/**
 * Cancels bookings and says what comes back. It gives no money back: that waits for an administrator.
 */
final class Cancelling
{
    /**
     * What comes back of what was paid online when it is cancelled at a moment, by the conditions that were accepted. All in all: see comesBack().
     */
    public static function of(Booking $booking, CarbonInterface $at): int
    {
        $step = array_find($booking->cancellation, fn (array $step): bool => $at <= CarbonImmutable::parse($step['until']));

        return $step === null ? 0 : Money::divide($booking->paid_total * $step['percent'], 100);
    }

    /**
     * The same, less what went back already: what a visitor is told.
     */
    public static function comesBack(Booking $booking, CarbonInterface $at): int
    {
        return max(0, self::of($booking, $at) - $booking->wentBack());
    }

    /**
     * Cancel a booking and free its place at once, also while the money is not back yet. Call it outside a transaction, because one that is not paid has a page to close.
     *
     * @param  bool  $isByVisitor  who booked it: until the start, and what comes back is of()
     * @param  int|null  $giveBack  what the site gives back, null for all that was paid online
     * @param  int|null  $revision  the one that a person of the site saw: with another one, such as after money came, nothing is cancelled
     *
     * @throws Refused when it is over, was paid in the meantime, or a page on which one can pay may still be open
     * @throws ValidationException when it is not the revision that was seen
     */
    public static function cancel(Booking $booking, bool $isByVisitor, ?int $giveBack = null, ?int $userId = null, ?int $revision = null): Booking
    {
        if ($booking->refresh()->status === BookingStatus::Pending) {
            try {
                return Holds::giveUp($booking, $userId, $revision) ? $booking->refresh() : throw new Refused('ended');
            } catch (ProviderUnreachable) {
                throw new Refused('busy');
            }
        }

        return DB::transaction(function () use ($booking, $isByVisitor, $giveBack, $userId, $revision): Booking {
            $booking = Booking::locked($booking->id);

            if ($booking->status !== BookingStatus::Confirmed || ($isByVisitor && ($booking->starts_at <= now() || $booking->withdrawn_at !== null))) {
                throw new Refused('ended');
            }

            if ($revision !== null) {
                RevisionConflict::check('booking', $revision, $booking->revision, 'booking_get_booking');
            }

            $back = $isByVisitor ? self::of($booking, now()) : min($booking->paid_total, max(0, $giveBack ?? $booking->paid_total));
            $booking->update(['to_give_back' => $back]);
            Reservations::free($booking);
            $booking->move(BookingStatus::Cancelled, ['by' => $isByVisitor ? 'visitor' : 'site', 'give_back' => $back, 'currency' => $booking->currency], $userId);

            return $booking;
        });
    }

    /**
     * Write down that who booked withdraws from the contract. Nothing else changes: a person looks at it, cancels it and gives the money back. The second time says nothing new.
     */
    public static function withdraw(Booking $booking): void
    {
        DB::transaction(function () use ($booking): void {
            $booking = Booking::locked($booking->id);

            if ($booking->canBeWithdrawn()) {
                $booking->update(['withdrawn_at' => now()]);
                $booking->flag('withdrawal');
            }
        });
    }
}
