<?php

namespace Narvi\Shop\Payments;

use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Narvi\Payments\Money;
use Narvi\Payments\PaymentChanged;
use Narvi\Payments\PaymentNews;
use Narvi\Payments\ProviderUnreachable;
use Narvi\Payments\Refunds as Engine;
use Narvi\Payments\RefundStatus;
use Narvi\Payments\SeenRefund;
use Narvi\Shop\Checkout\Stock;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderStatus;

/**
 * The only way to give money of an order back. A person decides each refund, and it is written here, with its pieces and its VAT, before the engine that all modules share
 * asks the provider for it.
 */
final class Refunds
{
    /** Why, as a person chooses it. "outside" is only for one that was found at the provider. */
    public const array REASONS = ['withdrawal', 'defect', 'agreement', 'cancelled', 'other'];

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

        return $isElsewhere ? $refund : Engine::send($refund);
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

        return $isElsewhere ? $refund : Engine::send($refund);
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

        return $refund === null ? null : Engine::send($refund);
    }

    /**
     * For the schedule: ask again about the refunds without an answer, and about those that take days.
     */
    public static function checkAll(): void
    {
        Engine::checkAll(Payment::class);
    }

    public static function check(Refund $refund): void
    {
        Engine::check($refund);
    }

    /**
     * What follows for the order from what became of a refund. In the transaction that writes the refund, with the order, the payment and the refund locked.
     */
    public static function heard(Order $order, Refund $refund, PaymentChanged $event): void
    {
        if ($event->news === PaymentNews::Unreachable) {
            if ($order->problem === null) {
                $order->flag('refund', ['amount' => $refund->amount]);
            }

            return;
        }

        $data = ['amount' => $refund->amount, 'currency' => $event->payment->received_currency ?? $order->currency, 'refund' => $refund->id];
        self::count($order);

        if ($event->news === PaymentNews::RefundFailed) {
            $order->flag('refund', $data);
        }

        if ($event->news === PaymentNews::Refunded) {
            if ($event->isFirst && ($back = self::toRestock($order, $refund)) !== []) {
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
     * Write one that somebody made on the site of the provider. For Payment::found().
     */
    public static function found(Order $order, Payment $payment, SeenRefund $seen, bool $mayBeTwice): Refund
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

        $refund = self::add($order, $payment, $refunded, 'outside', null, isOutside: true, reference: $seen->reference);

        if ($mayBeTwice) {
            // It may be in the books twice, with two amounts.
            $order->flag('refund', ['amount' => $seen->amount, 'currency' => $payment->received_currency ?? $order->currency]);
        }

        return $refund;
    }

    /**
     * @param  Refunded|int  $refunded  an amount alone when it is no part of the order
     */
    private static function add(Order $order, Payment $payment, Refunded|int $refunded, string $reason, ?int $userId, bool $isElsewhere = false, bool $isOutside = false, ?string $reference = null): Refund
    {
        $amount = is_int($refunded) ? $refunded : $refunded->amount;

        if (! $isElsewhere && ! $isOutside) {
            Engine::refuseUnlessPossible($payment, $amount);
        }

        $refund = $order->refunds()->create([
            'payment_id' => $payment->id, 'status' => RefundStatus::Created, 'amount' => $amount, 'reason' => $reason, 'user_id' => $userId, 'reference' => $reference,
            'shipping' => is_int($refunded) ? 0 : $refunded->shipping, 'lines' => is_int($refunded) ? [] : $refunded->lines, 'vat' => is_int($refunded) ? [] : $refunded->vat,
            'free_amount' => is_int($refunded) ? $amount : $refunded->free, 'is_outside' => $isElsewhere || $isOutside, 'checks' => 0, 'check_at' => now()->addMinutes(5),
        ]);

        if ($isElsewhere) {
            Engine::done($refund);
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
