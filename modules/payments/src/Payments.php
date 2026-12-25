<?php

namespace Narvi\Payments;

use App\Models\Integration;
use App\Site;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

/**
 * The only way to a paid payment, for every module that takes money. That happens in settle() and nowhere else, after this server asked the provider: what a browser or a
 * message says only makes it ask. The provider is never asked inside a transaction. What follows from it for what is sold is said with PaymentChanged.
 */
final class Payments
{
    /** How long a payment can be on its way, such as a direct debit. */
    public const int PROCESSING_DAYS = 14;

    /** How long the page of the provider is open: at least 30 for Stripe. What is sold must be held for longer. */
    private const int PAGE_MINUTES = 31;

    /** When the schedule asks about an open payment, in minutes after it began. A message mostly comes before. */
    private const array CHECKS = [5, 15, 35];

    /** How long after its page closed a payment that nobody can look up stops nobody any more, in minutes. */
    private const int GRACE_MINUTES = 15;

    /** How long after its page closed somebody can still finish on a page behind it: Klarna gives a buyer 3 hours. */
    private const int BEHIND_HOURS = 4;

    /**
     * Write that somebody is going to pay, in the transaction that writes what they pay for or that tries again.
     *
     * @template T of Payment
     *
     * @param  HasMany<T, covariant Model>  $payments  those of what they pay for
     * @param  string  $choice  of Providers::choices(): a provider, or Klarna
     * @param  int  $amount  computed on this server, in the smallest unit of the currency
     * @return T
     */
    public static function add(HasMany $payments, string $choice, bool $isTest, int $amount, string $currency): Payment
    {
        return $payments->create([
            'provider' => Providers::behind($choice), 'method' => $choice === Klarna::NAME ? $choice : null, 'is_test' => $isTest, 'status' => PaymentStatus::Created, 'amount' => $amount, 'currency' => $currency,
            'closes_at' => now()->addMinutes(self::PAGE_MINUTES), 'check_at' => now()->addMinutes(self::CHECKS[0]),
        ]);
    }

    /**
     * Ask the provider for the page on which the visitor pays. When it gives none the payment failed, and the visitor can try again.
     *
     * @template T of Payment
     *
     * @param  T  $payment
     * @return T
     */
    public static function start(Payment $payment): Payment
    {
        if ($payment->status !== PaymentStatus::Created) {
            return $payment;
        }

        $asked = $payment->asked();

        try {
            [$provider, $connection] = self::service($payment);
            $can = $provider->capabilities();

            if ($asked->atOnce && $can->canBeSlow && ! $can->canRefuseSlow) {
                throw new ProviderRefused('With this payment service the money can take days, and here it must come at once.');
            }

            $page = $provider->start($payment, Site::url($asked->return), Site::url($asked->cancel), $connection);
            $values = ['status' => PaymentStatus::Open, 'reference' => $page->reference, 'url' => $page->url, 'error' => null];
        } catch (Throwable $exception) {
            $values = ['status' => PaymentStatus::Failed, 'check_at' => null, 'error' => self::reason($exception)];
        }

        DB::transaction(function () use ($payment, $values): void {
            $stored = self::locked($payment);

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
        $isFirst = $payment->newQuery()->whereKey($payment->id)->where(fn ($query) => $query->whereNull('asked_at')->orWhere('asked_at', '<=', now()->subSeconds(5)))->update(['asked_at' => now()]) === 1;

        if ($isFirst) {
            rescue(fn () => self::settle($payment), report: fn (Throwable $exception): bool => ! $exception instanceof ProviderUnreachable);
        }
    }

    /**
     * Ask the provider what became of a payment, and write what follows from it. Safe to call at any time and as often as one likes.
     *
     * @param  bool  $mayCapture  false while it is being given up: then the money of who agreed is left where it is
     * @return Seen|null what the provider said, null when there was nothing to ask
     *
     * @phpstan-impure
     *
     * @throws ProviderUnreachable when nothing is known
     */
    public static function settle(Payment $payment, bool $mayCapture = true): ?Seen
    {
        $payment->refresh();

        // Without a reference nobody ever saw a page on which to pay.
        if ($payment->reference === null || $payment->status->isFinal()) {
            return null;
        }

        [$provider, $connection] = self::service($payment);
        $payment->update(['asked_at' => now()]);
        $seen = $provider->look($payment, $connection);

        if ($seen->status === SeenStatus::Approved && $mayCapture) {
            if ($provider->capabilities()->takesByItself) {
                throw new LogicException("\"$payment->provider\" says that it takes the money by itself, and waits for somebody to take it.");
            }

            $seen = self::mayCapture($payment, $seen) ? $provider->capture($payment, $connection) : new Seen(SeenStatus::Expired, error: 'It could no longer be paid, so nothing was charged.');
        }

        self::changing($payment, fn (Model $payable, Payment $payment) => self::write($payable, $payment, $seen));
        $payment->refresh();

        return $seen;
    }

    /**
     * Make sure that nobody can pay it any more, but for money that is on its way. Look at its state afterwards: it may just have been paid.
     *
     * @param  bool  $mayCapture  as for settle()
     *
     * @throws ProviderUnreachable when its page may still be open
     */
    public static function close(Payment $payment, bool $mayCapture): void
    {
        if ($payment->status !== PaymentStatus::Open) {
            return;
        }

        // First what is true, because it may be paid.
        $seen = self::settle($payment, $mayCapture);

        if ($payment->status === PaymentStatus::Open) {
            [$provider, $connection] = self::service($payment);

            if (! $provider->close($payment, $connection)) {
                self::settle($payment, $mayCapture);
            } elseif ($seen?->mayStillPay === true) {
                // It is asked about again: see check().
                self::changing($payment, fn (Model $payable, Payment $payment) => self::write($payable, $payment, new Seen(SeenStatus::Expired, mayStillPay: true)));
                $payment->refresh();
            }
        }
    }

    /**
     * Whether the page of the provider is closed for so long that nobody can be paying there, also when the provider does not answer.
     */
    public static function isOver(Payment $payment): bool
    {
        return $payment->closes_at <= now()->subMinutes(self::GRACE_MINUTES);
    }

    /**
     * For the schedule of a module: ask about its payments that nobody told us of, so a message that never comes loses nothing. One that goes wrong stops no other.
     *
     * @param  class-string<Payment>  $payment  the model of the module
     */
    public static function checkAll(string $payment): void
    {
        foreach ($payment::query()->where('check_at', '<=', now())->lazyById(100) as $one) {
            rescue(fn () => self::check($one));
        }
    }

    public static function check(Payment $payment): void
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
            // Also when what it pays for ended without an answer.
            $isLost && $payment->created_at > now()->subDays(self::PROCESSING_DAYS) => now()->addHour(),
            // One that expired may still be paid on a page behind it, and no message says so.
            ! $payment->status->isUnderWay() => $payment->check_at > now() && $payment->closes_at > now()->subHours(self::BEHIND_HOURS) ? $payment->check_at : null,
            isset(self::CHECKS[$checks]) => $payment->created_at?->addMinutes(self::CHECKS[$checks]),
            // Its module closes it at the end, which asks once more.
            default => null,
        };
        $payment->update(['checks' => $checks, 'check_at' => $next]);
    }

    /**
     * Write down that the provider could not be asked, and say so once a day has gone by.
     */
    public static function unreachable(Payment $payment, Throwable $exception): void
    {
        if (! $exception instanceof ProviderUnreachable) {
            report($exception);
        }

        $payment->update(['error' => self::reason($exception)]);

        if ($payment->created_at <= now()->subDay()) {
            self::changing($payment, fn (Model $payable, Payment $payment) => PaymentChanged::dispatch($payable, $payment, PaymentNews::Unreachable));
        }
    }

    public static function dispute(Payment $payment): void
    {
        self::changing($payment, fn (Model $payable, Payment $payment) => PaymentChanged::dispatch($payable, $payment, PaymentNews::Disputed));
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
     * Whether the money of who agreed may be taken: exactly this payment is still waited for, and what is sold is there and is kept.
     */
    private static function mayCapture(Payment $payment, Seen $seen): bool
    {
        return DB::transaction(function () use ($payment, $seen): bool {
            $payable = $payment->payable();

            return self::isWhatWeAsked($payment, $seen) && $payment->siblings()->value('id') === $payment->id && $payment->keep($payable);
        });
    }

    private static function isWhatWeAsked(Payment $payment, Seen $seen): bool
    {
        return $seen->amount === $payment->amount && $seen->currency === $payment->currency && $seen->isTest === $payment->is_test && $seen->ours === $payment->id;
    }

    /**
     * What the provider says, with what is paid for and the payment locked. The same news twice changes nothing.
     */
    private static function write(Model $payable, Payment $payment, Seen $seen): void
    {
        if ($payment->status->isFinal() || in_array($seen->status, [SeenStatus::Open, SeenStatus::Approved], true)) {
            return;
        }

        $was = $payment->status;
        $payment->fill(['error' => $seen->error, 'charge' => $seen->charge ?? $payment->charge, 'method' => $seen->method ?? $payment->method]);

        if (! in_array($seen->status, [SeenStatus::Failed, SeenStatus::Expired], true)) {
            $payment->fill(['received' => $seen->amount, 'received_currency' => $seen->currency]);
        }

        [$status, $news, $values] = match (true) {
            $seen->status === SeenStatus::Failed => [PaymentStatus::Failed, PaymentNews::Failed, ['check_at' => null]],
            $seen->status === SeenStatus::Expired => [PaymentStatus::Expired, PaymentNews::Cancelled, ['check_at' => $seen->mayStillPay ? now()->addHour() : null]],
            ! self::isWhatWeAsked($payment, $seen) => [PaymentStatus::Review, PaymentNews::Review, ['check_at' => null]],
            $seen->status === SeenStatus::Processing => [PaymentStatus::Processing, PaymentNews::Processing, ['check_at' => now()->addDay()]],
            default => [PaymentStatus::Paid, PaymentNews::Paid, ['check_at' => null, 'paid_at' => now()]],
        };
        $payment->fill(['status' => $status, ...$values])->save();

        if ($status !== $was) {
            PaymentChanged::dispatch($payable, $payment, $news, $was);
        }
    }

    /**
     * @template T of Payment
     *
     * @param  T  $payment
     * @param  callable(Model, T): mixed  $change  with both locked, what is paid for first
     */
    private static function changing(Payment $payment, callable $change): void
    {
        DB::transaction(function () use ($payment, $change): void {
            $payable = $payment->payable();
            $change($payable, self::locked($payment));
        });
    }

    /**
     * @template T of Payment
     *
     * @param  T  $payment
     * @return T
     */
    private static function locked(Payment $payment): Payment
    {
        return $payment->newQuery()->lockForUpdate()->findOrFail($payment->id);
    }
}
