<?php

namespace Narvi\Booking\Mails;

use App\Site;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Narvi\Booking\Bookings;
use Narvi\Booking\Payments\Payments;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingChanged;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Core\Mails\WaitingMail;
use Narvi\Payments\Seller;

/**
 * A mail of the bookings. What is not in the booking is in its data.
 *
 * @property int|null $booking_id
 * @property-read Booking|null $booking
 */
#[Table('booking_mails')]
class Mail extends WaitingMail
{
    /** Those that begin with "own_" are for who takes the bookings, and the others for who booked. */
    public const array KINDS = ['confirmation', 'pay', 'payment_failed', 'moved', 'cancelled', 'refunded', 'no_place', 'withdrawal', 'bookings', 'requested', 'refused', 'unanswered', 'unpaid', 'taken_back', 'own_request', 'own_booking', 'own_cancelled', 'own_withdrawal', 'own_problem'];

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * Write one. Without an address, as for somebody who called and gave none, there is none.
     *
     * @param  value-of<self::KINDS>  $kind
     * @param  array<string, mixed>|null  $data
     */
    public static function add(string $kind, string $key, ?string $to, string $language, ?Booking $booking = null, ?array $data = null): void
    {
        if ($to !== null) {
            self::query()->createOrFirst(['kind' => $kind, 'key' => $key], ['booking_id' => $booking?->id, 'to' => $to, 'language' => $language, 'data' => $data, 'status' => 'waiting', 'try_at' => now(), 'created_at' => now()]);
        }
    }

    /**
     * The listener of BookingChanged.
     */
    public static function about(BookingChanged $changed): void
    {
        ['booking' => $booking, 'what' => $what, 'data' => $data] = get_object_vars($changed);
        $id = (string) $booking->id;
        $problem = $what === 'problem' ? $data['problem'] : null;
        $isByHand = $booking->source === 'panel';

        [$kind, $key, $says] = match (true) {
            // A person asks for the payment. Whoever booked on the site is on the page where one pays already.
            $what === 'placed' && $isByHand && $booking->due_now > 0 => ['pay', $id, null],
            $what === 'placed' && $booking->is_request => ['requested', $id, null],
            // Accepted, and to pay online first.
            $what === 'pending' => ['pay', $id, null],
            $what === 'refused' => ['refused', $id, null],
            // Whoever asked waits for news. Whoever did not finish to pay on the site knows it.
            $what === 'expired' && $booking->is_request && $booking->paid_total === 0 => [$booking->isUnanswered() ? 'unanswered' : 'unpaid', $id, $booking->isMoneyUnsure() ? ['is_unsure' => true] : null],
            $what === 'confirmed' => ['confirmation', $id, null],
            $what === 'payment_failed' => ['payment_failed', (string) $data['payment'], null],
            $what === 'moved' => ['moved', "$id-$booking->revision", ['from' => $data['from']]],
            $what === 'cancelled' && $booking->isTakenBack() => ['taken_back', $id, null],
            // Whoever gave it up before paying knows, but not whoever got a mail with the page to pay.
            $what === 'cancelled' && ($booking->confirmed_at !== null || $isByHand || $booking->is_request) => ['cancelled', $id, ['back' => $booking->leftToGiveBack()]],
            $what === 'refunded' => ['refunded', (string) $data['refund'], ['amount' => $data['amount'], 'currency' => $data['currency']]],
            $problem === 'no_place' => ['no_place', $id, null],
            $problem === 'withdrawal' => ['withdrawal', $id, null],
            default => [null, '', null],
        };

        if ($kind !== null) {
            self::add($kind, $key, $booking->email, $booking->language, $booking, $says);
        }

        match (true) {
            $what === 'placed' && $booking->is_request => self::tellOwner('own_request', $id, $booking),
            // Whoever wrote it down at the desk, or accepted it, knows it.
            $what === 'confirmed' && ((! $isByHand && ! $booking->is_request) || $booking->due_now > 0) => self::tellOwner('own_booking', $id, $booking),
            $what === 'cancelled' && ($data['by'] ?? null) === 'visitor' => self::tellOwner('own_cancelled', $id, $booking),
            $problem === 'withdrawal' => self::tellOwner('own_withdrawal', $id, $booking),
            $problem !== null => self::tellOwner('own_problem', (string) Str::uuid(), $booking, ['problem' => $problem]),
            default => null,
        };
    }

    /**
     * @param  value-of<self::KINDS>  $kind
     * @param  array<string, mixed>|null  $data
     */
    private static function tellOwner(string $kind, string $key, Booking $booking, ?array $data = null): void
    {
        self::add($kind, $key, Bookings::settings()['emails_to'] ?? Seller::current()['seller']['email'], Site::current()->language, $booking, $data);
    }

    /**
     * What came since has a mail of its own, or whoever would read this did it.
     */
    public function isCurrent(): bool
    {
        $booking = $this->booking;

        if ($booking === null) {
            return true;
        }

        $isBooked = in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Completed], true);

        return match ($this->kind) {
            'requested', 'own_request' => $booking->status === BookingStatus::Requested && $booking->isHeld(),
            'pay' => $this->canBePaid(),
            // When nobody can pay it any more, it says so: nobody else tells who thought that the money was on its way. An accepted request gets "unpaid".
            'payment_failed' => $this->canBePaid()
                || (! $booking->is_request && in_array($booking->status, [BookingStatus::Pending, BookingStatus::Expired], true) && $booking->paid_total === 0 && ! $booking->isMoneyUnsure()),
            'unpaid' => $booking->status === BookingStatus::Expired && $booking->paid_total === 0,
            'confirmation', 'own_booking' => $isBooked,
            'moved' => in_array($booking->status, BookingStatus::OPEN, true),
            'own_withdrawal' => $isBooked && $booking->problem !== null,
            'own_problem' => $booking->problem !== null,
            default => true,
        };
    }

    /**
     * Whether whoever booked can still pay it. A place can be held for some minutes more after the last try, or after the booking began.
     */
    public function canBePaid(): bool
    {
        return $this->booking !== null && $this->booking->isHeld() && Payments::canTryAgain($this->booking);
    }

    protected function letter(): Letter
    {
        return new Letter($this);
    }

    protected static function counters(): string
    {
        return 'booking_counters';
    }
}
