<?php

namespace Narvi\Booking\Payments;

use App\Site;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;
use Narvi\Booking\Bookings;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\Reservations;
use Narvi\Booking\Words;
use Narvi\Payments\Asked;
use Narvi\Payments\Klarna;
use Narvi\Payments\Payment as SharedPayment;
use Narvi\Payments\Providers;
use Narvi\Payments\SeenRefund;
use Narvi\Payments\Stripe;

/**
 * One try to pay a booking.
 *
 * @property int $booking_id
 * @property-read Booking $booking
 */
#[Table('booking_payments')]
class Payment extends SharedPayment
{
    /** How many days ahead one can pay with Klarna. */
    private const int KLARNA_DAYS = 28;

    public function asked(): Asked
    {
        $booking = $this->booking;

        return new Asked(
            $booking->language,
            Words::word('booking.at', $booking->language, ['site' => Site::current()->name]),
            $booking->email,
            $booking->path('/return'),
            $booking->path(),
            klarna: $this->provider === Stripe::NAME ? self::klarna($booking) : null,
            // A place cannot wait for days.
            atOnce: true,
        );
    }

    /**
     * Whether this booking may be paid with Klarna: the owner turned it on for bookings, it is paid in full, and it is over soon.
     */
    public static function klarna(Booking $booking): bool
    {
        // A connection of 0.2.0 has no answer, and that is a no here.
        return Klarna::offers(
            app(Providers::class)->connected()[Stripe::NAME] ?? null,
            Bookings::settings()['klarna'] && $booking->payment === 'full' && $booking->ends_at <= now()->addDays(self::KLARNA_DAYS),
            $booking->currency,
            null,
        ) === true;
    }

    public function payable(): Booking
    {
        return Booking::locked($this->booking_id);
    }

    public function keep(Model $payable): bool
    {
        return $payable instanceof Booking && Reservations::extend($payable, now()->addMinutes(10));
    }

    public function found(Model $payable, SeenRefund $seen, bool $mayBeTwice): Refund
    {
        return $payable instanceof Booking ? Refunds::found($payable, $this, $seen, $mayBeTwice) : throw new LogicException('A payment of the bookings pays a booking.');
    }

    /**
     * @return Builder<self>
     */
    public function siblings(): Builder
    {
        return $this->booking->payments()->getQuery();
    }

    /**
     * @return HasMany<Refund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
