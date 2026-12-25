<?php

namespace Narvi\Booking\Payments;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Narvi\Booking\Reservations\Booking;
use Narvi\Payments\Money;
use Narvi\Payments\PaymentChanged;
use Narvi\Payments\PaymentNews;
use Narvi\Payments\Refunds as Engine;
use Narvi\Payments\RefundStatus;
use Narvi\Payments\SeenRefund;

/**
 * The only way to give money of a booking back. A person decides each refund, and it is written here before the engine that all modules share asks the provider for it.
 */
final class Refunds
{
    /** Why, as a person chooses it. "outside" is only for one that was found at the provider. */
    public const array REASONS = ['cancelled', 'withdrawal', 'no_place', 'agreement', 'other'];

    /**
     * Give back a part of what was paid online for a booking, or all of it. It changes neither its state nor its place.
     *
     * @param  int  $seen  how many refunds the person saw, so that a double click or somebody else at the same time makes no second one
     * @param  value-of<self::REASONS>  $reason
     * @param  bool  $isElsewhere  a person gave the money back already in another way: the provider is not asked
     *
     * @throws ValidationException
     */
    public static function make(Booking $booking, int $seen, int $amount, string $reason, ?int $userId, bool $isElsewhere = false): Refund
    {
        return self::write($booking->id, fn (Booking $booking): Payment => $booking->paidBy() ?? throw self::refusal(__('This booking was not paid online, so there is nothing to give back.')), $seen, $amount, $reason, $userId, $isElsewhere);
    }

    /**
     * Give back all of a payment that did not pay the booking: the second one, one that came after it was cancelled, or one with another amount.
     *
     * @throws ValidationException
     */
    public static function giveBack(Payment $payment, int $seen, ?int $userId, bool $isElsewhere = false): Refund
    {
        return self::write($payment->booking_id, function (Booking $booking) use ($payment): Payment {
            $payment = Payment::query()->findOrFail($payment->id);

            return $payment->status->isFinal() && ! $payment->is($booking->paidBy()) ? $payment : throw self::refusal(__('There is nothing to give back of this payment.'));
        }, $seen, null, 'other', $userId, $isElsewhere);
    }

    /**
     * For the schedule: ask again about the refunds without an answer, and about those that take days.
     */
    public static function checkAll(): void
    {
        Engine::checkAll(Payment::class);
    }

    /**
     * What follows for the booking from what became of a refund. In the transaction that writes the refund, with the booking, the payment and the refund locked.
     */
    public static function heard(Booking $booking, Refund $refund, PaymentChanged $event): void
    {
        if ($event->news === PaymentNews::Unreachable) {
            if (in_array($booking->problem, [null, 'clash'], true)) {
                $booking->flag('refund', ['amount' => $refund->amount]);
            }

            return;
        }

        $data = ['amount' => $refund->amount, 'currency' => $event->payment->received_currency ?? $booking->currency, 'refund' => $refund->id];
        $booking->update(['refunded_total' => (int) $booking->paidBy()?->refunds()->where('status', RefundStatus::Done)->sum('amount')]);

        if ($event->news === PaymentNews::RefundFailed) {
            $booking->flag('refund', $data);
        }

        if ($event->news === PaymentNews::Refunded) {
            $booking->tell('refunded', $data, $refund->user_id);
        }
    }

    /**
     * Write one that somebody made on the site of the provider. For Payment::found().
     */
    public static function found(Booking $booking, Payment $payment, SeenRefund $seen, bool $mayBeTwice): Refund
    {
        $refund = self::add($payment, $seen->amount, 'outside', null, true, $seen->reference);

        if ($mayBeTwice) {
            $booking->flag('refund', ['amount' => $seen->amount, 'currency' => $payment->received_currency ?? $booking->currency]);
        }

        return $refund;
    }

    /**
     * @param  callable(Booking): Payment  $payment  with the booking locked
     * @param  int|null  $amount  null for all that is left
     */
    private static function write(int $booking, callable $payment, int $seen, ?int $amount, string $reason, ?int $userId, bool $isElsewhere): Refund
    {
        $refund = DB::transaction(function () use ($booking, $payment, $seen, $amount, $reason, $userId, $isElsewhere): Refund {
            $booking = Booking::locked($booking);
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment($booking)->id);

            if ($booking->refunds()->count() !== $seen) {
                throw self::refusal(__('There is another refund since you opened this page. Look at it before you make one more.'));
            }

            $left = (int) $payment->received - (int) $payment->refunds()->where('status', '!=', RefundStatus::Failed)->sum('amount');
            $amount ??= $left;

            if ($amount < 1 || $amount > $left) {
                throw self::refusal(__('That is more than what is left of this payment, or nothing. What is left: :left.', ['left' => Money::text($left, $payment->received_currency ?? $payment->currency)]));
            }

            if (! $isElsewhere) {
                Engine::refuseUnlessPossible($payment, $amount);
            }

            $refund = self::add($payment, $amount, $reason, $userId, $isElsewhere);

            if ($isElsewhere) {
                Engine::done($refund);
            }

            return $refund;
        });

        return $isElsewhere ? $refund : Engine::send($refund);
    }

    private static function add(Payment $payment, int $amount, string $reason, ?int $userId, bool $isOutside, ?string $reference = null): Refund
    {
        return $payment->refunds()->create([
            'booking_id' => $payment->booking_id, 'status' => RefundStatus::Created, 'amount' => $amount, 'reason' => $reason, 'user_id' => $userId, 'reference' => $reference,
            'is_outside' => $isOutside, 'checks' => 0, 'check_at' => now()->addMinutes(5),
        ]);
    }

    private static function refusal(string $message): ValidationException
    {
        return ValidationException::withMessages(['refund' => $message]);
    }
}
