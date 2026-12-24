<?php

namespace Narvi\Shop\Payments;

use App\Measurement;
use App\Models\Integration;
use App\Site;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Narvi\Shop\Checkout\Cart;
use Narvi\Shop\Checkout\Discount;
use Narvi\Shop\Checkout\Stock;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderEntry;
use Narvi\Shop\Orders\OrderLine;
use Narvi\Shop\Orders\OrderStatus;
use Throwable;

/**
 * The only way to pay an order. An order is paid in settle() and nowhere else, after this server asked the provider: what a browser or a message says
 * only makes it ask. The provider is never asked inside a transaction.
 */
final class Payments
{
    /** How long the pieces wait for somebody who is paying. */
    public const int MINUTES = 45;

    /** How long the page of the provider is open: at least 30 for Stripe, and less than the pieces wait. */
    private const int PAGE_MINUTES = 31;

    /** How long a payment can be on its way, such as a direct debit. */
    private const int PROCESSING_DAYS = 14;

    /** When the schedule asks about an open payment, in minutes after it began. A message mostly comes before. */
    private const array CHECKS = [5, 15, 35];

    /** How long after its page closed a payment that nobody can look up stops nobody any more, in minutes. */
    private const int GRACE_MINUTES = 15;

    private const int TRIES = 5;

    /**
     * Write that somebody is going to pay an order, in the transaction that makes the order or that tries again.
     */
    public static function add(Order $order, string $provider): Payment
    {
        return $order->payments()->create([
            'provider' => $provider, 'is_test' => $order->is_test, 'status' => PaymentStatus::Created, 'amount' => $order->total, 'currency' => $order->currency,
            'closes_at' => now()->addMinutes(self::PAGE_MINUTES), 'check_at' => now()->addMinutes(self::CHECKS[0]),
        ]);
    }

    /**
     * Ask the provider for the page on which the visitor pays. When it gives none the payment failed, and the visitor can try again.
     */
    public static function start(Payment $payment): Payment
    {
        if ($payment->status !== PaymentStatus::Created) {
            return $payment;
        }

        $order = $payment->order;

        try {
            [$provider, $connection] = self::service($payment);
            $page = $provider->start($payment, Site::url($order->path('/return')), Site::url($order->path()), $connection);
            $values = ['status' => PaymentStatus::Open, 'reference' => $page->reference, 'url' => $page->url, 'error' => null];
        } catch (Throwable $exception) {
            $values = ['status' => PaymentStatus::Failed, 'check_at' => null, 'error' => self::reason($exception)];
        }

        DB::transaction(function () use ($payment, $values): void {
            $stored = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            // A double click starts the same payment twice: the one that got the page counts.
            if ($stored->status === PaymentStatus::Created || ($stored->reference === null && $stored->status === PaymentStatus::Failed)) {
                $stored->update($values);
            }
        });

        return $payment->refresh();
    }

    /**
     * Settle the payment, unless somebody just did or the provider does not answer. For a page that a visitor opens or loads again.
     */
    public static function ask(Payment $payment): void
    {
        // One statement, so that of many pages at once only one asks.
        $isFirst = Payment::query()->whereKey($payment->id)->where(fn ($query) => $query->whereNull('asked_at')->orWhere('asked_at', '<=', now()->subSeconds(5)))->update(['asked_at' => now()]) === 1;

        if ($isFirst) {
            rescue(fn () => self::settle($payment), report: fn (Throwable $exception): bool => ! $exception instanceof ProviderUnreachable);
        }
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
        $payment->refresh();

        // Without a reference nobody ever saw a page on which to pay.
        if ($payment->reference === null || $payment->status->isFinal()) {
            return;
        }

        [$provider, $connection] = self::service($payment);
        $payment->update(['asked_at' => now()]);
        $seen = $provider->look($payment, $connection);

        if ($seen->status === SeenStatus::Approved && $mayCapture) {
            $seen = self::mayCapture($payment, $seen) ? $provider->capture($payment, $connection) : new Seen(SeenStatus::Expired, error: 'The order could no longer be paid, so nothing was charged.');
        }

        self::changing($payment->order_id, fn (Order $order) => self::write($order, Payment::query()->lockForUpdate()->findOrFail($payment->id), $seen));
        $payment->refresh();
        self::confirm($payment->order()->firstOrFail());
    }

    /**
     * Begin another payment for an order that is not paid yet.
     *
     * @return Payment|null null when it is too late for that, or the order was paid after all
     *
     * @throws ProviderUnreachable when the last page may still be open
     */
    public static function tryAgain(Order $order, string $provider): ?Payment
    {
        if (! self::close($order, mayCapture: false)) {
            return null;
        }

        $payment = self::changing($order->id, function (Order $order) use ($provider): ?Payment {
            $until = now()->addMinutes(self::MINUTES);
            $may = self::canTryAgain($order) && Stock::reserve($order, $until);

            if (! $may) {
                return null;
            }

            $order->update(['pay_until' => $until]);
            self::closeAll($order);

            return self::add($order, $provider);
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
            return $order->payments()->first()?->closes_at <= now()->subMinutes(self::GRACE_MINUTES) ? self::abandon($order, OrderStatus::Cancelled) : throw $unreachable;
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
     * For the schedule: ask about the payments that nobody told us of, and end the orders that nobody paid. So a message that never comes loses nothing.
     */
    public static function checkAll(): void
    {
        foreach (Payment::query()->where('check_at', '<=', now())->lazyById(100) as $payment) {
            self::check($payment);
        }

        foreach (Order::query()->where('status', OrderStatus::Pending)->where('pay_until', '<=', now())->lazyById(100) as $order) {
            self::expire($order);
        }

        // The process may have ended between the commit and this.
        Order::query()->whereIn('status', [OrderStatus::Paid, OrderStatus::Shipped])->whereNotNull('visit')->lazyById(100)->each(self::confirm(...));
    }

    private static function check(Payment $payment): void
    {
        $isLost = false;

        try {
            self::settle($payment);
        } catch (Throwable $exception) {
            $isLost = true;
            self::unreachable($payment, $exception);
        }

        $payment->refresh();
        $checks = $payment->checks + 1;
        $next = match (true) {
            $payment->status === PaymentStatus::Processing => now()->addDay(),
            // Also when its order ended without an answer.
            $isLost && $payment->created_at > now()->subDays(self::PROCESSING_DAYS) => now()->addHour(),
            ! $payment->status->isUnderWay() => null,
            isset(self::CHECKS[$checks]) => $payment->created_at?->addMinutes(self::CHECKS[$checks]),
            // The end of the order asks once more.
            default => null,
        };
        $payment->update(['checks' => $checks, 'check_at' => $next]);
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
            $payment = $order->payments()->firstOrFail();
            self::unreachable($payment, $exception);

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

        if ($payment !== null && $payment->status === PaymentStatus::Open) {
            // First what is true, because it may be paid.
            self::settle($payment, $mayCapture);

            if ($payment->status === PaymentStatus::Open) {
                [$provider, $connection] = self::service($payment);

                if (! $provider->close($payment, $connection)) {
                    self::settle($payment, $mayCapture);
                }
            }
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
     * Whether the money of a buyer who agreed may be taken: the order still waits for exactly this payment, and its pieces are there.
     */
    private static function mayCapture(Payment $payment, Seen $seen): bool
    {
        return self::changing($payment->order_id, function (Order $order) use ($payment, $seen): bool {
            $until = now()->addMinutes(10);
            $may = $order->status === OrderStatus::Pending && self::isWhatWeAsked($payment, $seen) && $order->payments()->value('id') === $payment->id && Stock::reserve($order, $order->pay_until?->max($until) ?? $until);

            if ($may) {
                $order->update(['pay_until' => $order->pay_until?->max($until) ?? $until]);
            }

            return $may;
        });
    }

    private static function isWhatWeAsked(Payment $payment, Seen $seen): bool
    {
        return $seen->amount === $payment->amount && $seen->currency === $payment->currency && $seen->isTest === $payment->is_test && $seen->ours === $payment->id;
    }

    /**
     * What the provider says, with the order and the payment locked.
     */
    private static function write(Order $order, Payment $payment, Seen $seen): void
    {
        if ($payment->status->isFinal() || in_array($seen->status, [SeenStatus::Open, SeenStatus::Approved], true)) {
            return;
        }

        $payment->fill(['error' => $seen->error, 'charge' => $seen->charge ?? $payment->charge]);

        if (in_array($seen->status, [SeenStatus::Failed, SeenStatus::Expired], true)) {
            $wasProcessing = $payment->status === PaymentStatus::Processing;
            $payment->fill(['status' => $seen->status === SeenStatus::Failed ? PaymentStatus::Failed : PaymentStatus::Expired, 'check_at' => null])->save();

            if ($wasProcessing && $order->status === OrderStatus::Pending) {
                // The pieces waited for days: from now on they wait as for anybody who can try again. The order waits for a day, because the buyer has to
                // read the mail first.
                Stock::reserve($order, now()->addMinutes(self::MINUTES));
                $order->update(['pay_until' => now()->addDay()]);
                $order->tell('payment_failed', ['payment' => $payment->id]);
            }

            return;
        }

        $payment->fill(['received' => $seen->amount, 'received_currency' => $seen->currency]);

        if (! self::isWhatWeAsked($payment, $seen)) {
            $payment->fill(['status' => PaymentStatus::Review, 'check_at' => null])->save();
            $order->flag('amount', ['asked' => $payment->amount, 'currency' => $payment->currency, 'received' => $seen->amount, 'received_currency' => $seen->currency]);

            if ($order->status === OrderStatus::Pending) {
                // Time for a person to look at it before others get the pieces.
                self::wait($order, now()->addDay());
            }

            return;
        }

        if ($seen->status === SeenStatus::Processing) {
            $isNew = $payment->status !== PaymentStatus::Processing;
            $payment->fill(['status' => PaymentStatus::Processing, 'check_at' => now()->addDay()])->save();

            if ($isNew && $order->status === OrderStatus::Pending) {
                self::wait($order, now()->addDays(self::PROCESSING_DAYS));
                Cart::ordered($order);
                $order->tell('processing');
            }

            return;
        }

        $payment->fill(['status' => PaymentStatus::Paid, 'paid_at' => now(), 'check_at' => null])->save();

        match ($order->status) {
            OrderStatus::Pending, OrderStatus::Expired => self::pay($order, $payment),
            OrderStatus::Paid, OrderStatus::Shipped => $order->flag('twice', ['provider' => $payment->provider, 'amount' => $payment->amount]),
            OrderStatus::Cancelled => $order->flag('after_end', ['provider' => $payment->provider, 'amount' => $payment->amount]),
        };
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

    private static function unreachable(Payment $payment, Throwable $exception): void
    {
        if (! $exception instanceof ProviderUnreachable) {
            report($exception);
        }

        $payment->update(['error' => self::reason($exception)]);

        if ($payment->created_at <= now()->subDay()) {
            // Once: whoever looked at it is not told again each hour.
            self::changing($payment->order_id, fn (Order $order) => $order->problem === null && $order->history()->where('data->problem', 'unreachable')->doesntExist() && $order->flag('unreachable', ['provider' => $payment->provider]));
        }
    }

    /**
     * What a person reads. The message of any other exception can hold what must not be stored.
     */
    public static function reason(Throwable $exception): string
    {
        return $exception instanceof ProviderRefused || $exception instanceof ProviderUnreachable ? mb_substr($exception->getMessage(), 0, 500) : 'The provider could not be asked. The log of the application says why.';
    }

    /**
     * @return array{PaymentProvider, Integration}
     *
     * @throws ProviderUnreachable also when the keys are now of the other kind: a test key knows nothing of a real payment
     */
    public static function service(Payment $payment): array
    {
        $providers = app(Providers::class);
        $provider = $providers->of($payment->provider);
        $connection = $providers->connected()[$payment->provider] ?? null;

        if ($provider === null || $connection === null || $provider->isTest($connection) !== $payment->is_test) {
            throw new ProviderUnreachable('It is no longer connected with the keys of this payment.');
        }

        return [$provider, $connection];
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
