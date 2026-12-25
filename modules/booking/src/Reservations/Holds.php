<?php

namespace Narvi\Booking\Reservations;

use App\RevisionConflict;
use Illuminate\Support\Facades\DB;
use Narvi\Booking\Payments\Payments;
use Narvi\Payments\Payments as Engine;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\ProviderUnreachable;
use Throwable;

/**
 * Ends the bookings that nobody paid, and the requests that nobody answered. A hold is over at its last instant without any of this, because Reservations does not count it any more: here is only what follows.
 */
final class Holds
{
    /** How long a place waits for somebody who is paying: longer than the page of the provider is open. */
    public const int MINUTES = 45;

    /**
     * For the schedule. One that goes wrong stops no other.
     */
    public static function run(): void
    {
        foreach (Booking::query()->whereIn('status', [BookingStatus::Requested, BookingStatus::Pending])->where('hold_until', '<=', now())->lazyById(100) as $booking) {
            rescue(fn () => self::expire($booking));
        }
    }

    /**
     * Cancel a booking that nobody paid or accepted yet, such as when the visitor chooses again. It never takes money. Call it outside a transaction.
     *
     * @param  int|null  $revision  as for Cancelling::cancel()
     * @return bool false when it cannot be given up any more, because it is paid or its money is on the way
     *
     * @throws ProviderUnreachable when the last page may still be open
     */
    public static function giveUp(Booking $booking, ?int $userId = null, ?int $revision = null): bool
    {
        $payment = $booking->payments()->first();
        $isLost = false;

        try {
            if ($payment !== null) {
                Engine::close($payment, mayCapture: false);
            }
        } catch (ProviderUnreachable $unreachable) {
            // Nobody can pay on a page that closed, so nobody waits until the provider answers again.
            $isLost = Engine::isOver($payment) ? true : throw $unreachable;
        }

        return self::end($booking, BookingStatus::Cancelled, $isLost, $userId, $revision);
    }

    private static function expire(Booking $booking): void
    {
        // Those before it may have taken minutes, and whoever booked can be paying again since.
        if (! $booking->refresh()->isWaiting() || $booking->hold_until > now()) {
            return;
        }

        $payment = $booking->payments()->first();
        $isLost = false;

        try {
            if ($payment !== null) {
                Engine::close($payment, mayCapture: true);
            }
        } catch (Throwable $exception) {
            Engine::unreachable($payment, $exception);

            if ($payment->created_at > now()->subDay()) {
                // Asked again in an hour. Its place is free meanwhile, because its occupancy is over.
                Booking::query()->whereKey($booking->id)->where('status', BookingStatus::Pending)->update(['hold_until' => now()->addHour()]);

                return;
            }

            $isLost = true;
        }

        self::end($booking, BookingStatus::Expired, $isLost);
    }

    /**
     * @param  bool  $isLost  nobody knows what became of its payment, so it is asked about again: money that was there all the same is not lost
     */
    private static function end(Booking $booking, BookingStatus $to, bool $isLost, ?int $userId = null, ?int $revision = null): bool
    {
        return DB::transaction(function () use ($booking, $to, $isLost, $userId, $revision): bool {
            $booking = Booking::locked($booking->id);
            $isOnItsWay = $booking->payments()->where('status', PaymentStatus::Processing)->exists();

            // While its page was closed somebody may have paid it, or tried again. Money that is still on its way when the hold is over can come late.
            if (! $booking->isWaiting() || ($to === BookingStatus::Expired ? $booking->hold_until > now() : $isOnItsWay)) {
                return false;
            }

            if ($revision !== null) {
                RevisionConflict::check('booking', $revision, $booking->revision, 'booking_get_booking');
            }

            Payments::closeAll($booking);

            if ($isLost) {
                $booking->payments()->first()?->update(['check_at' => now()->addHour()]);
            }

            Reservations::free($booking);
            $booking->move($to, userId: $userId);

            return true;
        });
    }
}
