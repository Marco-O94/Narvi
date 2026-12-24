<?php

namespace Narvi\Shop\Payments;

use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Narvi\Shop\Checkout\Stock;
use Narvi\Shop\Money;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderStatus;
use Throwable;

/**
 * The only way to give money back. A person decides each refund, and it is written before the provider is asked, with an id by which the provider makes only one:
 * without an answer the same one is asked again, and never a second one is made.
 */
final class Refunds
{
    /** Why, as a person chooses it. "outside" is only for one that was found at the provider. */
    public const array REASONS = ['withdrawal', 'defect', 'agreement', 'cancelled', 'other'];

    /** How long the same refund is asked again. Stripe remembers its id for 24 hours. */
    private const int HOURS = 20;

    /** After these days without any answer nobody waits any more. */
    private const int DAYS = 14;

    /**
     * Give back a part of a paid order, or all of it.
     *
     * @param  int  $seen  how many refunds the person saw, so that a double click or somebody else at the same time makes no second one
     * @param  list<array{line: int, quantity: int, restock: bool}>  $pieces
     * @param  bool  $isElsewhere  a person gave the money back already in another way: the provider is not asked
     *
     * @throws ValidationException
     */
    public static function make(Order $order, int $seen, array $pieces, int $shipping, int $free, string $reason, ?int $userId, bool $isElsewhere = false): Refund
    {
        $refund = self::changing($order->id, function (Order $order) use ($seen, $pieces, $shipping, $free, $reason, $userId, $isElsewhere): Refund {
            $payment = in_array($order->status, [OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Cancelled], true) ? $order->paidBy() : null;

            if ($payment === null) {
                throw self::refusal(__('This order was not paid, so there is nothing to give back.'));
            }

            self::refuseUnlessSeen($order, $seen);

            try {
                $refunded = Refunded::of($order, $earlier = self::valid($order, $payment), $pieces, $shipping, $free);
            } catch (InvalidArgumentException) {
                throw self::refusal(__('That is more than what is left of this order, or nothing. What is left: :left.', ['left' => self::left($order, $earlier, $pieces, $shipping)]));
            }

            return self::add($order, $payment, $refunded, $reason, $userId, $isElsewhere);
        });

        return $isElsewhere ? $refund : self::send($refund);
    }

    /**
     * Give back all of a payment that did not pay the order: the second one, one that came after the end, or one with another amount.
     *
     * @throws ValidationException
     */
    public static function giveBack(Payment $payment, int $seen, ?int $userId, bool $isElsewhere = false): Refund
    {
        $refund = self::changing($payment->order_id, function (Order $order) use ($payment, $seen, $userId, $isElsewhere): Refund {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $left = (int) $payment->received - (int) self::valid($order, $payment)->sum('amount');

            if (! $payment->status->isFinal() || $payment->is($order->paidBy()) || $left < 1) {
                throw self::refusal(__('There is nothing to give back of this payment.'));
            }

            self::refuseUnlessSeen($order, $seen);

            return self::add($order, $payment, $left, 'other', $userId, $isElsewhere);
        });

        return $isElsewhere ? $refund : self::send($refund);
    }

    /**
     * End an order that was not sent, put its pieces back and give back all that is left.
     *
     * @return Refund|null null when nothing was left
     *
     * @throws ValidationException
     */
    public static function cancel(Order $order, ?int $userId): ?Refund
    {
        if ($order->status === OrderStatus::Pending) {
            try {
                $isOver = Payments::giveUp($order);
            } catch (ProviderUnreachable) {
                throw self::refusal(__('The payment service does not answer, and somebody may be paying. Try again in a few minutes.'));
            }

            return $isOver ? null : throw self::refusal(__('It was paid in the meantime, or its money is on the way. Look at it again.'));
        }

        $refund = self::changing($order->id, function (Order $order) use ($userId): ?Refund {
            if ($order->status !== OrderStatus::Paid) {
                throw self::refusal(__('Only an order that is not sent can be cancelled.'));
            }

            $payment = $order->paidBy();
            $order->move(OrderStatus::Cancelled, userId: $userId);
            Stock::giveBack($order);
            $earlier = $payment === null ? collect() : self::valid($order, $payment);

            return $payment === null || $order->total <= $earlier->sum('amount') ? null : self::add($order, $payment, self::everything($order, $earlier), 'cancelled', $userId);
        });

        return $refund === null ? null : self::send($refund);
    }

    /**
     * What the provider says of a refund, which may be one that somebody made on its site. For a message, which only makes this server ask.
     *
     * @throws ProviderUnreachable
     */
    public static function settle(Payment $payment, string $reference): void
    {
        [$provider, $connection] = Payments::service($payment);
        $seen = $provider->lookRefund((new Refund(['reference' => $reference]))->setRelation('payment', $payment), $connection);

        if ($seen === null) {
            return;
        }

        self::changing($payment->order_id, function (Order $order) use ($payment, $seen): void {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $all = Refund::query()->where('payment_id', $payment->id)->lockForUpdate()->get();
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
                $refund = $written->firstWhere('amount', $seen->amount);

                if ($refund === null) {
                    $refund = self::found($order, $payment, $seen);

                    if ($written->isNotEmpty()) {
                        // It may be in the books twice, with two amounts.
                        $order->flag('refund', ['amount' => $seen->amount, 'currency' => $payment->received_currency ?? $order->currency]);
                    }
                }
            }

            self::write($order, $refund, $seen->status, $seen->reference, $seen->error);
        });
    }

    /**
     * For the schedule: ask again about the refunds without an answer, and about those that take days.
     */
    public static function checkAll(): void
    {
        foreach (Refund::query()->whereIn('status', [RefundStatus::Created, RefundStatus::Pending])->where('check_at', '<=', now())->lazyById(100) as $refund) {
            self::check($refund);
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

    private static function send(Refund $refund): Refund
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
            self::changing($refund->order_id, fn (Order $order) => $order->problem === null && $order->flag('refund', ['amount' => $refund->amount]));
        }
    }

    private static function answered(Refund $refund, RefundStatus $status, ?string $reference, ?string $error): void
    {
        self::changing($refund->order_id, function (Order $order) use ($refund, $status, $reference, $error): void {
            Payment::query()->whereKey($refund->payment_id)->lockForUpdate()->first();
            self::write($order, Refund::query()->lockForUpdate()->findOrFail($refund->id), $status, $reference, $error);
        });
    }

    /**
     * What became of a refund, with the order, the payment and the refund locked. The same news twice changes nothing.
     */
    private static function write(Order $order, Refund $refund, RefundStatus $status, ?string $reference, ?string $error): void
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
        $data = ['amount' => $refund->amount, 'currency' => $refund->payment->received_currency ?? $order->currency, 'refund' => $refund->id];
        self::count($order);

        if ($status === RefundStatus::Failed) {
            $order->flag('refund', $data);
        }

        if ($status === RefundStatus::Done) {
            if ($isFirst && ($back = self::toRestock($order, $refund)) !== []) {
                Stock::giveBack($order, $back);
            }

            $order->tell('refunded', $data, $refund->user_id);
        }
    }

    /**
     * The pieces of a refund that go back into the stock. Not those that came back with an earlier one, whose money then did not arrive.
     *
     * @return array<int, int> by the id of the line
     */
    private static function toRestock(Order $order, Refund $refund): array
    {
        $restocked = fn (Refund $refund): array => array_filter($refund->lines, fn (array $line): bool => $line['restock']);
        $done = self::valid($order, $refund->payment)->where('status', RefundStatus::Done)->flatMap($restocked);
        $back = [];

        foreach ($restocked($refund) as ['line' => $id, 'quantity' => $quantity]) {
            $back[$id] = min($quantity, max(0, (int) $done->where('line', $id)->sum('quantity') - (int) $order->lines->find($id)?->restocked));
        }

        return array_filter($back);
    }

    /**
     * Add up what was given back of the order, from the refunds that are done.
     */
    private static function count(Order $order): void
    {
        $payment = $order->paidBy();
        $done = $payment === null ? collect() : self::valid($order, $payment)->where('status', RefundStatus::Done);
        $order->update(['refunded_total' => (int) $done->sum('amount')]);

        foreach ($order->lines as $line) {
            $rows = $done->flatMap(fn (Refund $refund): array => $refund->lines)->where('line', $line->id);
            $line->update(['refunded_quantity' => (int) $rows->sum('quantity'), 'refunded' => (int) $rows->sum('amount')]);
        }
    }

    /**
     * The refunds of a payment that did not fail, also those that are not done yet.
     *
     * @return Collection<int, Refund>
     */
    private static function valid(Order $order, Payment $payment): Collection
    {
        return $order->refunds()->where('payment_id', $payment->id)->where('status', '!=', RefundStatus::Failed)->get();
    }

    /**
     * What a person can still give back, of all that they asked for.
     *
     * @param  Collection<int, Refund>  $earlier
     * @param  list<array{line: int, quantity: int, restock: bool}>  $pieces
     */
    private static function left(Order $order, Collection $earlier, array $pieces, int $shipping): string
    {
        $left = [Money::text($order->total - (int) $earlier->sum('amount'), $order->currency)];

        if ($shipping > 0) {
            $left[] = __(':amount of the delivery', ['amount' => Money::text($order->shipping_total - (int) $earlier->sum('shipping'), $order->currency)]);
        }

        foreach ($order->lines->whereIn('id', array_column($pieces, 'line')) as $line) {
            $left[] = "{$order->leftOf($line)} × $line->title ($line->sku)";
        }

        return implode(', ', $left);
    }

    /**
     * All that is left of an order.
     *
     * @param  Collection<int, Refund>  $earlier
     */
    private static function everything(Order $order, Collection $earlier): Refunded
    {
        if ($earlier->sum('free_amount') > 0) {
            // It took from the articles or from the delivery, and nobody knows from which.
            return Refunded::of($order, $earlier, [], free: $order->total - (int) $earlier->sum('amount'));
        }

        $rows = $earlier->flatMap(fn (Refund $refund): array => $refund->lines);
        $pieces = [];

        foreach ($order->lines as $line) {
            if (($left = $line->quantity - (int) $rows->where('line', $line->id)->sum('quantity')) > 0) {
                // The stock has them back already.
                $pieces[] = ['line' => $line->id, 'quantity' => $left, 'restock' => false];
            }
        }

        return Refunded::of($order, $earlier, $pieces, $order->shipping_total - (int) $earlier->sum('shipping'));
    }

    /**
     * One that somebody made on the site of the provider.
     */
    private static function found(Order $order, Payment $payment, SeenRefund $seen): Refund
    {
        $refunded = $seen->amount;

        if ($payment->is($order->paidBy())) {
            try {
                $refunded = Refunded::of($order, self::valid($order, $payment), [], free: $seen->amount);
            } catch (InvalidArgumentException) {
                // More than the order: it is written without a VAT, and a person looks at it.
                $order->flag('refund', ['amount' => $seen->amount, 'currency' => $order->currency]);
            }
        }

        return self::add($order, $payment, $refunded, 'outside', null, isOutside: true, reference: $seen->reference);
    }

    /**
     * @param  Refunded|int  $refunded  an amount alone when it is no part of the order
     */
    private static function add(Order $order, Payment $payment, Refunded|int $refunded, string $reason, ?int $userId, bool $isElsewhere = false, bool $isOutside = false, ?string $reference = null): Refund
    {
        if (! $isElsewhere && ! $isOutside) {
            try {
                Payments::service($payment);
            } catch (ProviderUnreachable) {
                throw self::refusal(__('The provider is not connected with the keys of this payment. Connect it, or give the money back in another way and write that down here.'));
            }
        }

        $amount = is_int($refunded) ? $refunded : $refunded->amount;
        $refund = $order->refunds()->create([
            'payment_id' => $payment->id, 'status' => RefundStatus::Created, 'amount' => $amount, 'reason' => $reason, 'user_id' => $userId, 'reference' => $reference,
            'shipping' => is_int($refunded) ? 0 : $refunded->shipping, 'lines' => is_int($refunded) ? [] : $refunded->lines, 'vat' => is_int($refunded) ? [] : $refunded->vat,
            'free_amount' => is_int($refunded) ? $amount : $refunded->free, 'is_outside' => $isElsewhere || $isOutside, 'checks' => 0, 'check_at' => now()->addMinutes(5),
        ]);

        if ($isElsewhere) {
            self::write($order, $refund, RefundStatus::Done, null, null);
        }

        return $refund;
    }

    private static function refuseUnlessSeen(Order $order, int $seen): void
    {
        if ($order->refunds()->count() !== $seen) {
            throw self::refusal(__('There is another refund since you opened this page. Look at it before you make one more.'));
        }
    }

    private static function refusal(string $message): ValidationException
    {
        return ValidationException::withMessages(['refund' => $message]);
    }

    /**
     * @template T
     *
     * @param  Closure(Order): T  $change  with the order locked
     * @return T
     */
    private static function changing(int $order, Closure $change): mixed
    {
        return DB::transaction(fn (): mixed => $change(Order::locked($order)));
    }
}
