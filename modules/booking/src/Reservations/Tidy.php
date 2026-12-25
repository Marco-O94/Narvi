<?php

namespace Narvi\Booking\Reservations;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Narvi\Payments\PaymentMessage;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\Seller;

/**
 * Deletes, once a day, what the bookings no longer need. What was ever confirmed stays, and so does all that money came for.
 */
final class Tidy
{
    /** The days that a booking stays which nobody paid, or which was only a test. */
    private const int UNPAID_DAYS = 30;

    /** The days that a mail stays after it was sent or given up. */
    private const int MAIL_DAYS = 30;

    public static function run(): void
    {
        DB::table('booking_mails')->where('status', '!=', 'waiting')->where('created_at', '<=', now()->subDays(self::MAIL_DAYS))->delete();
        PaymentMessage::tidy();
        self::deleteUnpaid(now()->subDays(self::UNPAID_DAYS));

        Booking::query()->whereNull('anonymised_at')->where('ends_at', '<=', now()->subYears(Seller::current()['keep_years']))->whereNotIn('status', BookingStatus::OPEN)
            ->chunkById(500, fn ($bookings) => $bookings->each(fn (Booking $booking) => $booking->anonymise()));
    }

    /**
     * What must not stay while the module is off, when nothing of it runs. What was ever confirmed stays with its place, and so does all that money came for or may still come for.
     */
    public static function turnOff(): void
    {
        // Nobody can pay these any more. One whose provider was never asked again waits until the module is on: money may be there.
        $waiting = Booking::query()->whereIn('status', [BookingStatus::Requested, BookingStatus::Pending])
            ->whereDoesntHave('payments', fn (Builder $payments) => $payments->whereIn('status', [PaymentStatus::Created, PaymentStatus::Open, PaymentStatus::Processing, PaymentStatus::Review]));

        foreach ($waiting->lockForUpdate()->get() as $booking) {
            Reservations::free($booking);
            $booking->move(BookingStatus::Expired);
        }

        // Also those with links to bookings that wait, because nobody waits for them any more.
        DB::table('booking_mails')->where('status', '!=', 'waiting')->orWhere('kind', 'bookings')->delete();
        self::deleteUnpaid(now());
        Booking::query()->whereNotNull('visit')->update(['visit' => null]);
    }

    /**
     * The bookings that ended without being paid or confirmed, and those that were only a test, up to a moment.
     */
    public static function deleteUnpaid(CarbonInterface $until): void
    {
        $unpaid = Booking::query()->whereIn('status', [BookingStatus::Expired, BookingStatus::Cancelled, BookingStatus::Refused])->whereNull('confirmed_at')->whereNull('problem')->where('ended_at', '<=', $until)
            // Money came for it all the same, or may still come.
            ->whereDoesntHave('payments', fn (Builder $payments) => $payments->whereIn('status', [PaymentStatus::Paid, PaymentStatus::Review, PaymentStatus::Processing])->orWhereNotNull('check_at'));

        foreach ([$unpaid, Booking::query()->where('is_test', true)->where('placed_at', '<=', $until)] as $query) {
            foreach ($query->lazyById(100) as $booking) {
                // The database keeps a booking that has a payment, so that nobody deletes money by accident.
                DB::transaction(function () use ($booking): void {
                    $booking->refunds()->delete();
                    $booking->payments()->delete();
                    $booking->delete();
                });
            }
        }
    }
}
