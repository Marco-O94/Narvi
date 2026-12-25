<?php

namespace Narvi\Payments;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Gives money back, for every module that takes money. The module writes the refund before the provider is asked, with an id by which the provider makes only one: without
 * an answer the same one is asked again, and never a second one is made. What follows from it is said with PaymentChanged.
 */
final class Refunds
{
    /** How long the same refund is asked again. Stripe remembers its id for 24 hours. */
    private const int HOURS = 20;

    /** After these days without any answer nobody waits any more. */
    private const int DAYS = 14;

    /**
     * Refuse a refund that the provider could not make, before it is written.
     *
     * @throws ValidationException
     */
    public static function refuseUnlessPossible(Payment $payment, int $amount): void
    {
        try {
            [$provider] = Payments::service($payment);
        } catch (ProviderUnreachable) {
            throw self::refusal(__('The provider is not connected with the keys of this payment. Connect it, or give the money back in another way and write that down here.'));
        }

        $can = $provider->capabilities();

        if (! $can->refunds) {
            throw self::refusal(__('This payment service gives no money back from here. Do it in another way and write that down here.'));
        }

        if (! $can->refundsInPart && $amount !== $payment->received) {
            throw self::refusal(__('This payment service gives back only the whole amount. Give a part back in another way and write that down here.'));
        }
    }

    /**
     * Ask the provider to make a refund that was just written, after the commit. Its status says what became of it.
     *
     * @template T of Refund
     *
     * @param  T  $refund
     * @return T
     */
    public static function send(Refund $refund): Refund
    {
        try {
            [$provider, $connection] = Payments::service($refund->payment()->firstOrFail());
            // After a try without an answer look first: PayPal does not say for how long it remembers the id.
            $seen = ($refund->wasRecentlyCreated ? null : $provider->lookRefund($refund, $connection)) ?? $provider->refund($refund, $connection);
            self::answered($refund, $seen->status, $seen->reference, $seen->error);
        } catch (ProviderRefused $refused) {
            // Only of the first try is it sure that nothing was made: an earlier one without an answer may have worked, and now the keys are wrong.
            $refund->wasRecentlyCreated ? self::answered($refund, RefundStatus::Failed, null, $refused->getMessage()) : self::unanswered($refund, $refused);
        } catch (Throwable $exception) {
            self::unanswered($refund, $exception);
        }

        return $refund->refresh();
    }

    /**
     * A person gave the money back already in another way: no provider is asked. Call it in the transaction that writes the refund.
     */
    public static function done(Refund $refund): void
    {
        self::answered($refund, RefundStatus::Done, null, null);
        $refund->refresh();
    }

    /**
     * What the provider says of a refund, which may be one that somebody made on its site. For a message, which only makes this server ask.
     *
     * @throws ProviderUnreachable
     */
    public static function settle(Payment $payment, string $reference): void
    {
        [$provider, $connection] = Payments::service($payment);
        $seen = $provider->lookRefund($payment->refunds()->make(['reference' => $reference])->setRelation('payment', $payment), $connection);

        if ($seen === null) {
            return;
        }

        DB::transaction(function () use ($payment, $seen): void {
            $payable = $payment->payable();
            $payment = $payment->newQuery()->lockForUpdate()->findOrFail($payment->id);
            $all = $payment->refunds()->lockForUpdate()->get();
            $refund = $all->first(fn (Refund $refund): bool => $refund->reference === $seen->reference || $refund->id === $seen->ours);

            if ($refund === null) {
                if ($all->contains(fn (Refund $refund): bool => $refund->status === RefundStatus::Created && $refund->reference === null)) {
                    // It may be this one, whose answer is not written yet.
                    throw new ProviderUnreachable('A refund of this payment is still without its answer.');
                }

                if ($seen->status === RefundStatus::Failed) {
                    return;
                }

                // What a person wrote down as given back elsewhere, and had given back on the site of the provider.
                $written = $all->filter(fn (Refund $refund): bool => $refund->is_outside && $refund->reference === null && $refund->status === RefundStatus::Done);
                $refund = $written->firstWhere('amount', $seen->amount) ?? $payment->found($payable, $seen, $written->isNotEmpty());
            }

            self::write($payable, $payment, $refund, $seen->status, $seen->reference, $seen->error);
        });
    }

    /**
     * For the schedule of a module: ask again about its refunds without an answer, and about those that take days. One that goes wrong stops no other.
     *
     * @param  class-string<Payment>  $payment  the model of the module
     */
    public static function checkAll(string $payment): void
    {
        foreach ((new $payment)->refunds()->getRelated()->newQuery()->whereIn('status', [RefundStatus::Created, RefundStatus::Pending])->where('check_at', '<=', now())->lazyById(100) as $refund) {
            rescue(fn () => self::check($refund));
        }
    }

    public static function check(Refund $refund): void
    {
        $isNew = $refund->created_at > now()->subHours(self::HOURS);

        if ($refund->status === RefundStatus::Created && $isNew) {
            self::send($refund);

            return;
        }

        if (! in_array($refund->status, [RefundStatus::Created, RefundStatus::Pending], true)) {
            return;
        }

        try {
            [$provider, $connection] = Payments::service($refund->payment()->firstOrFail());
            $seen = $provider->lookRefund($refund, $connection);

            if ($seen !== null) {
                self::answered($refund, $seen->status, $seen->reference, $seen->error);
            } elseif ($refund->status === RefundStatus::Created) {
                self::answered($refund, RefundStatus::Failed, null, 'The provider never got it, so nothing was given back. Try again.');
            } else {
                $refund->update(['check_at' => now()->addDay()]);
            }
        } catch (Throwable $exception) {
            self::unanswered($refund, $exception);
        }
    }

    /**
     * Nobody knows whether the money went back, so nothing else may be made of it: the same refund is asked again.
     */
    private static function unanswered(Refund $refund, Throwable $exception): void
    {
        if (! $exception instanceof ProviderUnreachable && ! $exception instanceof ProviderRefused) {
            report($exception);
        }

        if ($refund->created_at <= now()->subDays(self::DAYS) && $refund->status === RefundStatus::Created) {
            self::answered($refund, RefundStatus::Failed, null, 'The provider did not answer for days. Look on its site whether the money went back, before you do anything else.');

            return;
        }

        $isNew = $refund->created_at > now()->subHours(self::HOURS);
        $refund->update(['error' => Payments::reason($exception), 'checks' => $refund->checks + 1, 'check_at' => $isNew ? now()->addMinutes(5) : now()->addHours(6)]);

        if (! $isNew) {
            self::changing($refund, fn (Model $payable, Payment $payment, Refund $refund) => PaymentChanged::dispatch($payable, $payment, PaymentNews::Unreachable, refund: $refund));
        }
    }

    private static function answered(Refund $refund, RefundStatus $status, ?string $reference, ?string $error): void
    {
        self::changing($refund, fn (Model $payable, Payment $payment, Refund $refund) => self::write($payable, $payment, $refund, $status, $reference, $error));
    }

    /**
     * What became of a refund, with what was paid for, the payment and the refund locked. The same news twice changes nothing.
     */
    private static function write(Model $payable, Payment $payment, Refund $refund, RefundStatus $status, ?string $reference, ?string $error): void
    {
        $was = $refund->status;
        $refund->fill(['reference' => $reference ?? $refund->reference, 'error' => $error]);

        // One that is done can only fail later. News that came late, such as "pending", says nothing new.
        if ($status === $was || ($was === RefundStatus::Done && $status !== RefundStatus::Failed)) {
            $refund->fill($was === RefundStatus::Pending ? ['check_at' => now()->addDay()] : [])->save();

            return;
        }

        $isFirst = $refund->done_at === null;
        $refund->fill(['status' => $status, 'done_at' => $refund->done_at ?? ($status === RefundStatus::Done ? now() : null), 'check_at' => $status === RefundStatus::Pending ? now()->addDay() : null])->save();

        $news = match ($status) {
            RefundStatus::Done => PaymentNews::Refunded,
            RefundStatus::Failed => PaymentNews::RefundFailed,
            default => null,
        };

        if ($news !== null) {
            PaymentChanged::dispatch($payable, $payment, $news, refund: $refund, isFirst: $isFirst);
        }
    }

    /**
     * @param  callable(Model, Payment, Refund): mixed  $change  with all three locked, in this order
     */
    private static function changing(Refund $refund, callable $change): void
    {
        DB::transaction(function () use ($refund, $change): void {
            $payment = $refund->payment()->firstOrFail();
            $payable = $payment->payable();
            $change($payable, $payment->newQuery()->lockForUpdate()->findOrFail($payment->id), $refund->newQuery()->lockForUpdate()->findOrFail($refund->id));
        });
    }

    private static function refusal(string $message): ValidationException
    {
        return ValidationException::withMessages(['refund' => $message]);
    }
}
