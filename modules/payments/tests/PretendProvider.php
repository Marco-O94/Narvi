<?php

namespace Narvi\Payments\Tests;

use App\Models\Integration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Narvi\Payments\Capabilities;
use Narvi\Payments\Handover;
use Narvi\Payments\Heard;
use Narvi\Payments\Payment;
use Narvi\Payments\PaymentProvider;
use Narvi\Payments\ProviderRefused;
use Narvi\Payments\ProviderUnreachable;
use Narvi\Payments\Refund;
use Narvi\Payments\RefundStatus;
use Narvi\Payments\Seen;
use Narvi\Payments\SeenRefund;
use Narvi\Payments\SeenStatus;
use PHPUnit\Framework\Assert;

/**
 * A provider that says what a test sets, and moves no money. It is only here, never in src/. Call reset() before each test.
 */
final class PretendProvider implements PaymentProvider
{
    public static SeenStatus $status = SeenStatus::Open;

    /** Null for what was asked. */
    public static ?int $amount = null;

    public static ?string $currency = null;

    public static bool $isDown = false;

    public static bool $refuses = false;

    /** Whether the visitor paid on the page just before it closes. */
    public static bool $isUsed = false;

    /** What it can do. Null for all but being slow. */
    public static ?Capabilities $can = null;

    /** What it answers about any refund. Null when it knows none. */
    public static ?SeenRefund $refund = null;

    /** How long each answer takes, in milliseconds: with some, processes that ask at once all have their answer before the first one writes. */
    public static int $delay = 0;

    /** The transactions that a test runs in: the one of RefreshDatabase, or 0 for a test of Tests\AtOnce. */
    public static int $level = 1;

    /** @var list<string> what was called, such as "start" */
    public static array $calls = [];

    public static function reset(): void
    {
        [self::$status, self::$amount, self::$currency, self::$isDown, self::$refuses, self::$isUsed, self::$can, self::$refund, self::$delay, self::$level, self::$calls] = [SeenStatus::Open, null, null, false, false, false, null, null, 0, 1, []];
    }

    public function capabilities(): Capabilities
    {
        return self::$can ?? new Capabilities(hostedPage: true, takesByItself: false, holdsForLater: false, closesPage: true, refunds: true, refundsInPart: true, canBeSlow: false, canRefuseSlow: false);
    }

    public function label(string $language): string
    {
        return $language === 'it' ? 'Finto' : 'Pretend';
    }

    public function isTest(Integration $connection): bool
    {
        return ($connection->settings->environment ?? null) !== 'live';
    }

    public function start(Payment $payment, string $return, string $cancel, Integration $connection): Handover
    {
        self::called('start');

        if (self::$refuses) {
            throw new ProviderRefused('It takes no such order.');
        }

        return new Handover("ref-$payment->id", "https://pay.example.com/$payment->id");
    }

    public function look(Payment $payment, Integration $connection): Seen
    {
        self::called('look');

        return $this->seen($payment, $connection);
    }

    public function capture(Payment $payment, Integration $connection): Seen
    {
        self::called('capture');
        self::$status = SeenStatus::Paid;

        return $this->seen($payment, $connection);
    }

    public function close(Payment $payment, Integration $connection): bool
    {
        self::called('close');

        if (self::$isUsed) {
            self::$status = SeenStatus::Paid;
        }

        return ! self::$isUsed;
    }

    public function refund(Refund $refund, Integration $connection): SeenRefund
    {
        self::called('refund');

        if (self::$refuses) {
            throw new ProviderRefused('It takes no such order.');
        }

        return new SeenRefund("refund-$refund->id", RefundStatus::Done, $refund->amount);
    }

    public function lookRefund(Refund $refund, Integration $connection): ?SeenRefund
    {
        self::called('lookRefund');

        return self::$refund;
    }

    public function hear(Request $request, Integration $connection): Heard
    {
        return new Heard((string) $request->input('id'), 'pretend', (string) $request->input('payment'), isDispute: $request->boolean('dispute'), refund: $request->input('refund'));
    }

    private function seen(Payment $payment, Integration $connection): Seen
    {
        return new Seen(self::$status, self::$amount ?? $payment->amount, self::$currency ?? $payment->currency, $this->isTest($connection), $payment->id, "charge-$payment->id");
    }

    private static function called(string $method): void
    {
        self::$calls[] = $method;
        Assert::assertSame(self::$level, DB::transactionLevel(), 'A provider is never asked inside a transaction.');
        usleep(self::$delay * 1000);

        if (self::$isDown) {
            throw new ProviderUnreachable('It did not answer.');
        }
    }
}
