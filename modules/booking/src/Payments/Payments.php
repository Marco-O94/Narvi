<?php

namespace Narvi\Booking\Payments;

use App\Measurement;
use App\Models\Integration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Booking\Reservations\Holds;
use Narvi\Booking\Reservations\Reservations;
use Narvi\Payments\PaymentChanged;
use Narvi\Payments\PaymentNews;
use Narvi\Payments\Payments as Engine;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\Providers;
use Narvi\Payments\ProviderUnreachable;

/**
 * The only way to pay a booking. The engine that all modules share asks the provider and writes the payment, and a booking is paid in heard() and nowhere else, which hears
 * from it what became of the money.
 */
final class Payments
{
    private const int TRIES = 5;

    /**
     * Write that somebody is going to pay what is due, in the transaction that makes the booking or that tries again.
     */
    public static function add(Booking $booking, string $choice): Payment
    {
        return Engine::add($booking->payments(), $choice, $booking->is_test, $booking->due_now, $booking->currency);
    }

    public static function start(Payment $payment): Payment
    {
        return Engine::start($payment);
    }

    /**
     * Begin another payment for a booking that is not paid yet, or the first one of a booking that a person made and asks to pay. The place is held again, when it is still
     * free. Call it outside a transaction.
     *
     * @param  string  $choice  of Providers::choices()
     * @return Payment|null null when it is too late for that, the place is gone, or it was paid after all
     *
     * @throws ProviderUnreachable when the last page may still be open
     */
    public static function tryAgain(Booking $booking, string $choice): ?Payment
    {
        $last = $booking->payments()->first();

        if ($last !== null) {
            Engine::close($last, mayCapture: false);
        }

        $payment = DB::transaction(function () use ($booking, $choice): ?Payment {
            $booking = Booking::locked($booking->id);

            if (! self::canTryAgain($booking) || ! Reservations::extend($booking, now()->addMinutes(Holds::MINUTES))) {
                return null;
            }

            self::closeAll($booking);

            return self::add($booking, $choice);
        });

        return $payment === null ? null : self::start($payment);
    }

    public static function canTryAgain(Booking $booking): bool
    {
        $payments = $booking->payments()->get();

        return $booking->status === BookingStatus::Pending && $booking->starts_at > now() && $payments->count() < self::TRIES
            && ! $payments->contains(fn (Payment $payment): bool => in_array($payment->status, [PaymentStatus::Processing, PaymentStatus::Review], true));
    }

    /**
     * The services with which one can pay it. Also while nobody can book, because a person promised the place: only the kind of the keys must be that of the booking.
     *
     * @return array<string, Integration>
     */
    public static function providers(Booking $booking): array
    {
        $providers = app(Providers::class);

        return array_filter($providers->connected(), fn (Integration $connection, string $name): bool => $providers->of($name)?->isTest($connection) === $booking->is_test, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Write that nobody can pay the open payments of a booking any more. Whoever calls it closed the page of the last one, or could not. Money that comes all the same is heard.
     */
    public static function closeAll(Booking $booking): void
    {
        $booking->payments()->whereIn('status', [PaymentStatus::Created, PaymentStatus::Open])->update(['status' => PaymentStatus::Expired, 'check_at' => null]);
    }

    /**
     * For the schedule: ask about the payments that nobody told us of. So a message that never comes loses nothing.
     */
    public static function checkAll(): void
    {
        Engine::checkAll(Payment::class);

        // The process may have ended between the commit and this.
        foreach (Booking::query()->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed])->where('paid_total', '>', 0)->whereNotNull('visit')->lazyById(100) as $booking) {
            rescue(fn () => self::confirm($booking));
        }
    }

    /**
     * What follows for the booking from what became of its money. In the transaction that writes the payment, with the booking and the payment locked.
     */
    public static function heard(PaymentChanged $event): void
    {
        [$booking, $payment] = [$event->payable, $event->payment];

        if (! $payment instanceof Payment || ! $booking instanceof Booking) {
            return;
        }

        if ($event->refund instanceof Refund) {
            Refunds::heard($booking, $event->refund, $event);

            return;
        }

        match ($event->news) {
            PaymentNews::Processing => self::onItsWay($booking),
            PaymentNews::Paid => self::paid($booking, $payment),
            PaymentNews::Failed, PaymentNews::Cancelled => self::notPaid($booking, $payment, $event->was),
            PaymentNews::Review => self::review($booking, $payment),
            PaymentNews::Disputed => $booking->flag('dispute', ['provider' => $payment->provider]),
            // Once: whoever looked at it is not told again each hour.
            PaymentNews::Unreachable => in_array($booking->problem, [null, 'clash'], true) && $booking->history()->where('data->problem', 'unreachable')->doesntExist() && $booking->flag('unreachable', ['provider' => $payment->provider]),
            PaymentNews::Refunded, PaymentNews::RefundFailed => null,
        };
    }

    /**
     * It should not happen, because what takes days is left out of the page.
     */
    private static function onItsWay(Booking $booking): void
    {
        if ($booking->status === BookingStatus::Pending) {
            $promised = $booking->hold_until?->toIso8601ZuluString();
            $lead = $booking->starts_at->subMinutes($booking->offer->lead_minutes ?? 0);
            // One that a person made can be inside the lead time already.
            Reservations::extend($booking, now()->addDays(Engine::PROCESSING_DAYS)->min($lead > now() ? $lead : $booking->starts_at));
            $booking->tell('processing', ['held_until' => $promised]);
        }
    }

    private static function paid(Booking $booking, Payment $payment): void
    {
        $data = ['provider' => $payment->provider, 'amount' => $payment->amount, 'currency' => $payment->currency];

        if ($booking->status === BookingStatus::Cancelled) {
            $booking->flag('after_end', $data);

            return;
        }

        // One that is paid and has no place stays expired.
        if ($booking->paid_total > 0 || ! in_array($booking->status, [BookingStatus::Pending, BookingStatus::Expired], true)) {
            $booking->flag('twice', $data);

            return;
        }

        $booking->update(['paid_total' => $payment->amount]);

        if (Reservations::confirm($booking, $data)) {
            DB::afterCommit(fn () => self::confirm($booking));

            return;
        }

        // Another one has the place, or it has begun. A night that is taken cannot be sent later, so the money goes back.
        $booking->update(['to_give_back' => $payment->amount]);
        Reservations::free($booking);

        if ($booking->status === BookingStatus::Pending) {
            $booking->move(BookingStatus::Expired);
        }

        $booking->flag('no_place', $data);
    }

    private static function notPaid(Booking $booking, Payment $payment, ?PaymentStatus $was): void
    {
        // Else the hold runs out by itself, and until then the visitor can try again.
        if ($was === PaymentStatus::Processing && $booking->status === BookingStatus::Pending) {
            // No longer than for anybody who can try again, or as was promised before the money was on its way.
            $promised = $booking->history()->where('what', 'processing')->reorder('id', 'desc')->first()->data['held_until'] ?? null;
            $until = now()->addMinutes(Holds::MINUTES);
            Reservations::keep($booking, $promised === null ? $until : CarbonImmutable::parse($promised)->max($until));
            $booking->tell('payment_failed', ['payment' => $payment->id]);
        }
    }

    private static function review(Booking $booking, Payment $payment): void
    {
        $booking->flag('amount', ['asked' => $payment->amount, 'currency' => $payment->currency, 'received' => $payment->received, 'received_currency' => $payment->received_currency]);
        // Time for a person to look at it before others get the place.
        Reservations::extend($booking, now()->addDay());
    }

    /**
     * Say to the tools that measure the site that somebody bought, once, and then forget the visit.
     */
    private static function confirm(Booking $booking): void
    {
        if ($booking->visit === null || $booking->code() === null) {
            return;
        }

        app(Measurement::class)->confirm('purchase', self::purchase($booking), $booking->visit, $booking->code());
        $booking->update(['visit' => null]);
    }

    /**
     * The event "purchase" of a paid booking, which the page of the thanks says too: with the same number, so a tool counts it once. Never a date, a name or how many people.
     *
     * @return array{order: string, items: list<array{sku: string, quantity: int, value: int}>, value: int, currency: string}
     */
    public static function purchase(Booking $booking): array
    {
        return [
            'order' => (string) $booking->code(),
            'items' => [['sku' => $booking->offer->code ?? 'booking', 'quantity' => 1, 'value' => $booking->total]],
            'value' => $booking->total,
            'currency' => $booking->currency,
        ];
    }
}
