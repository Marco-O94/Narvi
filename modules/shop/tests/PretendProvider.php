<?php

namespace Narvi\Shop\Tests;

use App\Models\Integration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Narvi\Shop\Payments\Handover;
use Narvi\Shop\Payments\Heard;
use Narvi\Shop\Payments\Payment;
use Narvi\Shop\Payments\PaymentProvider;
use Narvi\Shop\Payments\ProviderRefused;
use Narvi\Shop\Payments\ProviderUnreachable;
use Narvi\Shop\Payments\Refund;
use Narvi\Shop\Payments\RefundStatus;
use Narvi\Shop\Payments\Seen;
use Narvi\Shop\Payments\SeenRefund;
use Narvi\Shop\Payments\SeenStatus;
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

    /** @var list<string> what was called, such as "start" */
    public static array $calls = [];

    public static function reset(): void
    {
        [self::$status, self::$amount, self::$currency, self::$isDown, self::$refuses, self::$isUsed, self::$calls] = [SeenStatus::Open, null, null, false, false, false, []];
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

        return null;
    }

    public function hear(Request $request, Integration $connection): Heard
    {
        return new Heard((string) $request->input('id'), 'pretend', (string) $request->input('payment'));
    }

    private function seen(Payment $payment, Integration $connection): Seen
    {
        return new Seen(self::$status, self::$amount ?? $payment->amount, self::$currency ?? $payment->currency, $this->isTest($connection), $payment->id, "charge-$payment->id");
    }

    private static function called(string $method): void
    {
        self::$calls[] = $method;
        // The test runs in one transaction of its own.
        Assert::assertSame(1, DB::transactionLevel(), 'A provider is never asked inside a transaction.');

        if (self::$isDown) {
            throw new ProviderUnreachable('It did not answer.');
        }
    }
}
