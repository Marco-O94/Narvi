<?php

namespace Narvi\Shop\Payments;

use App\Measurement;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Narvi\Payments\PaymentChanged;
use Narvi\Payments\PaymentNews;
use Narvi\Payments\Payments as Engine;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\ProviderUnreachable;
use Narvi\Shop\Checkout\Cart;
use Narvi\Shop\Checkout\Discount;
use Narvi\Shop\Checkout\Stock;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderEntry;
use Narvi\Shop\Orders\OrderLine;
use Narvi\Shop\Orders\OrderStatus;
use Throwable;

/**
 * The only way to pay an order. The engine that all modules share asks the provider and writes the payment, and an order is paid in heard() and nowhere else, which hears
 * from it what became of the money.
 */
final class Payments
{
    /** How long the pieces wait for somebody who is paying: longer than the page of the provider is open. */
    public const int MINUTES = 45;

    private const int TRIES = 5;

    /**
     * Write that somebody is going to pay an order, in the transaction that makes the order or that tries again.
     */
    public static function add(Order $order, string $choice): Payment
    {
        return Engine::add($order->payments(), $choice, $order->is_test, $order->total, $order->currency);
    }

    /**
     * Ask the provider for the page on which the visitor pays. When it gives none the payment failed, and the visitor can try again.
     */
    public static function start(Payment $payment): Payment
    {
        return Engine::start($payment);
    }

    /**
     * Settle the payment, unless somebody just did or the provider does not answer. For a page that a visitor opens or loads again.
     */
    public static function ask(Payment $payment): void
    {
        Engine::ask($payment);
    }

    /**
     * Ask the provider what became of a payment, and write what follows from it. Safe to call at any time and as often as one likes.
     *
     * @param  bool  $mayCapture  false while the order is being given up: then the money of a buyer who agreed is left where it is
     *
     * @throws ProviderUnreachable when nothing is known
     */
    public static function settle(Payment $payment, bool $mayCapture = true): void
    {
        Engine::settle($payment, $mayCapture);
    }

    /**
     * Begin another payment for an order that is not paid yet.
     *
     * @param  string  $choice  of Providers::choices()
     * @return Payment|null null when it is too late for that, or the order was paid after all
     *
     * @throws ProviderUnreachable when the last page may still be open
     */
    public static function tryAgain(Order $order, string $choice): ?Payment
    {
        if (! self::close($order, mayCapture: false)) {
            return null;
        }

        $payment = self::changing($order->id, function (Order $order) use ($choice): ?Payment {
            $until = now()->addMinutes(self::MINUTES);
            $may = self::canTryAgain($order) && Stock::reserve($order, $until);

            if (! $may) {
                return null;
            }

            $order->update(['pay_until' => $until]);
            self::closeAll($order);

            return self::add($order, $choice);
        });

        return $payment === null ? null : self::start($payment);
    }

    public static function canTryAgain(Order $order): bool
    {
        $payments = $order->payments()->get();
        // Money that was on its way for days and did not arrive gives another day.
        $since = $order->history->last(fn (OrderEntry $entry): bool => $entry->what === 'payment_failed')->at ?? $order->placed_at;

        return $order->status === OrderStatus::Pending && $since > now()->subDay() && $payments->count() < self::TRIES
            && ! $payments->contains(fn (Payment $payment): bool => in_array($payment->status, [PaymentStatus::Processing, PaymentStatus::Review], true));
    }

    /**
     * Cancel an order that nobody paid, such as when the visitor changes the cart. It never takes money.
     *
     * @return bool false when it cannot be cancelled any more, because it is paid or its money is on the way
     *
     * @throws ProviderUnreachable when the last page may still be open
     */
    public static function giveUp(Order $order): bool
    {
        try {
            return self::close($order, mayCapture: false) && self::changing($order->id, fn (Order $order): bool => self::end($order, OrderStatus::Cancelled));
        } catch (ProviderUnreachable $unreachable) {
            // Nobody can pay on a page that closed, so the visitor does not wait until the provider answers again.
            return Engine::isOver($order->payments()->firstOrFail()) ? self::abandon($order, OrderStatus::Cancelled) : throw $unreachable;
        }
    }

    /**
     * End an order whose payment cannot be looked up, and keep asking about it: money that was there all the same is not lost.
     */
    private static function abandon(Order $order, OrderStatus $to): bool
    {
        return self::changing($order->id, function (Order $order) use ($to): bool {
            $hasEnded = self::end($order, $to);

            if ($hasEnded) {
                $order->payments()->first()?->update(['check_at' => now()->addHour()]);
            }

            return $hasEnded;
        });
    }

    /**
     * For the schedule: ask about the payments that nobody told us of, and end the orders that nobody paid. So a message that never comes loses nothing. An order that goes
     * wrong stops no other.
     */
    public static function checkAll(): void
    {
        Engine::checkAll(Payment::class);

        foreach (Order::query()->where('status', OrderStatus::Pending)->where('pay_until', '<=', now())->lazyById(100) as $order) {
            rescue(fn () => self::expire($order));
        }

        // The process may have ended between the commit and this.
        foreach (Order::query()->whereIn('status', [OrderStatus::Paid, OrderStatus::Shipped])->whereNotNull('visit')->lazyById(100) as $order) {
            rescue(fn () => self::confirm($order));
        }
    }

    private static function expire(Order $order): void
    {
        try {
            if (! self::close($order, mayCapture: true)) {
                // The money is still on its way after all this time. The payment is asked about once a day.
                Order::query()->whereKey($order->id)->where('status', OrderStatus::Pending)->update(['pay_until' => now()->addDay()]);

                return;
            }
        } catch (Throwable $exception) {
            Engine::unreachable($order->payments()->firstOrFail(), $exception);

            // After a day nobody waits any more. Money may still arrive, and then the order is paid late.
            $order->placed_at > now()->subDay() ? $order->update(['pay_until' => now()->addHour()]) : self::abandon($order, OrderStatus::Expired);

            return;
        }

        self::changing($order->id, fn (Order $order): bool => $order->pay_until <= now() && self::end($order, OrderStatus::Expired));
    }

    /**
     * Make sure that nobody can pay the last payment of an order any more, but for money that is on its way.
     *
     * @param  bool  $mayCapture  as for settle()
     * @return bool false when the order is not waiting for a payment, also because it was just paid
     */
    private static function close(Order $order, bool $mayCapture): bool
    {
        $payment = $order->payments()->first();

        if ($payment !== null) {
            Engine::close($payment, $mayCapture);
        }

        $order->refresh();

        return $order->status === OrderStatus::Pending && $payment?->status !== PaymentStatus::Processing;
    }

    /**
     * End an order that nobody paid, with its reservations.
     */
    private static function end(Order $order, OrderStatus $to): bool
    {
        if ($order->status !== OrderStatus::Pending || $order->payments()->where('status', PaymentStatus::Processing)->exists()) {
            return false;
        }

        self::closeAll($order);
        Discount::release($order);
        Stock::giveBack($order);
        $order->move($to);

        return true;
    }

    private static function closeAll(Order $order): void
    {
        $order->payments()->whereIn('status', [PaymentStatus::Created, PaymentStatus::Open])->update(['status' => PaymentStatus::Expired, 'check_at' => null]);
    }

    /**
     * What follows for the order from what became of its money. In the transaction that writes the payment, with the order and the payment locked.
     */
    public static function heard(PaymentChanged $event): void
    {
        [$order, $payment] = [$event->payable, $event->payment];

        if (! $payment instanceof Payment || ! $order instanceof Order) {
            return;
        }

        if ($event->refund instanceof Refund) {
            Refunds::heard($order, $event->refund, $event);

            return;
        }

        match ($event->news) {
            PaymentNews::Processing => self::onItsWay($order),
            PaymentNews::Paid => self::paid($order, $payment),
            PaymentNews::Failed, PaymentNews::Cancelled => self::notPaid($order, $payment, $event->was),
            PaymentNews::Review => self::review($order, $payment),
            PaymentNews::Disputed => $order->flag('dispute', ['provider' => $payment->provider]),
            // Once: whoever looked at it is not told again each hour.
            PaymentNews::Unreachable => $order->problem === null && $order->history()->where('data->problem', 'unreachable')->doesntExist() && $order->flag('unreachable', ['provider' => $payment->provider]),
            PaymentNews::Refunded, PaymentNews::RefundFailed => null,
        };
    }

    private static function onItsWay(Order $order): void
    {
        if ($order->status === OrderStatus::Pending) {
            self::wait($order, now()->addDays(Engine::PROCESSING_DAYS));
            Cart::ordered($order);
            $order->tell('processing');
        }
    }

    private static function paid(Order $order, Payment $payment): void
    {
        match ($order->status) {
            OrderStatus::Pending, OrderStatus::Expired => self::pay($order, $payment),
            OrderStatus::Paid, OrderStatus::Shipped => $order->flag('twice', ['provider' => $payment->provider, 'amount' => $payment->amount]),
            OrderStatus::Cancelled => $order->flag('after_end', ['provider' => $payment->provider, 'amount' => $payment->amount]),
        };
        DB::afterCommit(fn () => self::confirm($order));
    }

    private static function pay(Order $order, Payment $payment): void
    {
        Discount::claim($order);
        $isAllThere = $order->is_test || Stock::take($order);
        $order->move(OrderStatus::Paid, ['provider' => $payment->provider, 'amount' => $payment->amount]);
        Cart::ordered($order);

        if (! $isAllThere) {
            $order->flag('stock', ['missing' => $order->lines->filter(fn (OrderLine $line): bool => $line->taken < $line->quantity && $line->available_on === null)->mapWithKeys(fn (OrderLine $line): array => [$line->sku => $line->quantity - $line->taken])->all()]);
        }
    }

    private static function notPaid(Order $order, Payment $payment, ?PaymentStatus $was): void
    {
        if ($was === PaymentStatus::Processing && $order->status === OrderStatus::Pending) {
            // The pieces waited for days: from now on they wait as for anybody who can try again. The order waits for a day, because the buyer has to
            // read the mail first.
            Stock::reserve($order, now()->addMinutes(self::MINUTES));
            $order->update(['pay_until' => now()->addDay()]);
            $order->tell('payment_failed', ['payment' => $payment->id]);
        }
    }

    private static function review(Order $order, Payment $payment): void
    {
        $order->flag('amount', ['asked' => $payment->amount, 'currency' => $payment->currency, 'received' => $payment->received, 'received_currency' => $payment->received_currency]);

        if ($order->status === OrderStatus::Pending) {
            // Time for a person to look at it before others get the pieces.
            self::wait($order, now()->addDay());
        }
    }

    /**
     * Keep the pieces longer, or less long. When they are gone the order waits without them.
     */
    private static function wait(Order $order, CarbonInterface $until): void
    {
        Stock::reserve($order, $until);
        $order->update(['pay_until' => $until]);
    }

    /**
     * Say to the tools that measure the site that somebody bought, once, and then forget the visit. The order carries it from the request in which the buyer
     * agreed to that: without a yes there is none.
     */
    private static function confirm(Order $order): void
    {
        if ($order->visit === null || $order->number === null) {
            return;
        }

        app(Measurement::class)->confirm('purchase', self::purchase($order), $order->visit, (string) $order->number);
        $order->update(['visit' => null]);
    }

    /**
     * The event "purchase" of a paid order, which the page of the thanks says too: with the same number, so a tool counts it once.
     *
     * @return array{order: string, items: list<array{sku: string, quantity: int, value: int}>, value: int, currency: string}
     */
    public static function purchase(Order $order): array
    {
        return [
            'order' => (string) $order->number,
            'items' => array_values($order->lines->map(fn (OrderLine $line): array => ['sku' => $line->sku, 'quantity' => $line->quantity, 'value' => $line->unit_price])->all()),
            'value' => $order->total,
            'currency' => $order->currency,
        ];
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
