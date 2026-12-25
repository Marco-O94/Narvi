<?php

namespace Narvi\Shop\Tests;

use App\Models\Integration;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Payments\Payment;
use Narvi\Shop\Payments\Payments;
use Narvi\Shop\Payments\Refunds;
use Ramsey\Uuid\Uuid;

require_once __DIR__.'/SellingTestCase.php';

/**
 * Payments and refunds that were open when the site updated from 0.2.0. Their rows are written here by hand as that release wrote them. A key by which a provider
 * does something only once must stay the same, or it would do it twice.
 */
class EarlierPaymentsTest extends SellingTestCase
{
    private const string PAYMENT = '019b4f00-0000-7000-8000-000000000001';

    private const string REFUND = '019b4f00-0000-7000-8000-000000000002';

    /** @var list<Request> */
    private array $asked = [];

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        self::publicCoat();
        $this->add('COAT-M');
        $this->order = $this->order();
        DB::table('shop_payments')->delete();
        Integration::query()->delete();
        Integration::query()->create(['name' => 'shop/stripe', 'settings' => (object) [], 'secrets' => ['key' => 'sk_live_1234567890', 'webhookSecret' => 'whsec_1'], 'connected_at' => now()]);
        Integration::query()->create(['name' => 'shop/paypal', 'settings' => (object) ['environment' => 'live', 'clientId' => 'the-client-id', 'webhookId' => 'WEBHOOK1'], 'secrets' => ['clientSecret' => 'client-secret'], 'connected_at' => now()]);
        Http::preventStrayRequests();
    }

    public function test_a_page_that_was_not_made_yet_is_asked_for_by_the_same_key(): void
    {
        $this->payment('stripe', 'created', ['reference' => null, 'url' => null]);
        $this->answers(['*/v1/checkout/sessions' => ['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/x']]);
        $this->assertSame('open', Payments::start(Payment::query()->sole())->status->value);
        $this->assertSame([self::PAYMENT], $this->asked[0]->header('Idempotency-Key'));
        $data = $this->asked[0]->data();
        $this->assertSame([self::PAYMENT, self::PAYMENT, self::PAYMENT], [$data['client_reference_id'], $data['metadata']['payment'], $data['payment_intent_data']['metadata']['payment']]);
        $this->assertSame(["https://example.com{$this->order->path('/return')}", "https://example.com{$this->order->path()}"], [$data['success_url'], $data['cancel_url']]);
        // Nothing more than 0.2.0 sent: another body with the same key is refused by Stripe.
        $this->assertSame(['mode', 'line_items', 'client_reference_id', 'metadata', 'payment_intent_data', 'customer_email', 'expires_at', 'success_url', 'cancel_url', 'locale', 'adaptive_pricing'], array_keys($data));
    }

    public function test_a_payment_that_was_open_is_settled(): void
    {
        $this->payment('stripe', 'open', ['reference' => 'cs_1']);
        $this->answers(['*/v1/checkout/sessions/cs_1*' => [
            'id' => 'cs_1', 'status' => 'complete', 'payment_status' => 'paid', 'amount_total' => 10000, 'currency' => 'eur', 'livemode' => true, 'metadata' => ['payment' => self::PAYMENT],
            'payment_intent' => ['id' => 'pi_1', 'status' => 'succeeded'],
        ]]);
        $this->assertSame('https://checkout.example.com/x', Payment::query()->sole()->url);
        $this->travel(6)->minutes();
        Payments::checkAll();
        $this->assertSame([OrderStatus::Paid, 1001, null], [$this->order->refresh()->status, $this->order->number, $this->order->problem]);
        $this->assertDatabaseHas('shop_payments', ['id' => self::PAYMENT, 'status' => 'paid', 'charge' => 'pi_1', 'received' => 10000]);
    }

    public function test_money_that_a_buyer_had_agreed_to_is_taken_by_the_same_key(): void
    {
        $this->payment('paypal', 'open', ['reference' => 'PP-1']);
        $order = fn (string $status, array $payments = []): array => ['id' => 'PP-1', 'status' => $status, 'purchase_units' => [['custom_id' => self::PAYMENT, 'amount' => ['currency_code' => 'EUR', 'value' => '100.00'], ...$payments]]];
        $captured = false;
        $this->answers([
            '*/v1/oauth2/token' => ['access_token' => 'token-1', 'expires_in' => 32400],
            '*/v2/checkout/orders/PP-1/capture' => function () use (&$captured) {
                $captured = true;

                return Http::response([], 201);
            },
            '*/v2/checkout/orders/PP-1' => function () use (&$captured, $order) {
                return Http::response($captured ? $order('COMPLETED', ['payments' => ['captures' => [['id' => 'CAP-1', 'status' => 'COMPLETED', 'amount' => ['currency_code' => 'EUR', 'value' => '100.00']]]]]) : $order('APPROVED'));
            },
        ]);
        Payments::settle(Payment::query()->sole());
        $capture = array_find($this->asked, fn (Request $request): bool => str_ends_with($request->url(), '/capture'));
        $this->assertSame([Uuid::uuid5(self::PAYMENT, 'capture')->toString()], $capture?->header('PayPal-Request-Id'));
        $this->assertSame(OrderStatus::Paid, $this->order->refresh()->status);
    }

    public function test_a_refund_without_an_answer_is_asked_again_by_the_same_key(): void
    {
        $this->payment('stripe', 'open', ['reference' => 'cs_1']);
        DB::table('shop_payments')->update(['status' => 'paid', 'received' => 10000, 'received_currency' => 'EUR', 'charge' => 'pi_1', 'paid_at' => now(), 'check_at' => null]);
        DB::table('shop_orders')->update(['status' => 'paid', 'number' => 1001, 'paid_at' => now(), 'pay_until' => null]);
        DB::table('shop_refunds')->insert([
            'id' => self::REFUND, 'order_id' => $this->order->id, 'payment_id' => self::PAYMENT, 'status' => 'created', 'amount' => 2500, 'shipping' => 0, 'lines' => '[]', 'free_amount' => 2500,
            'vat' => '[{"rate": 2200, "goods": 2500, "shipping": 0, "gross": 2500, "vat": 451}]', 'reason' => 'agreement', 'reference' => null, 'is_outside' => false, 'user_id' => null,
            'check_at' => now()->addMinutes(5), 'checks' => 1, 'error' => 'Stripe did not answer.', 'done_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->answers(['*/v1/refunds*' => fn (Request $request) => Http::response($request->method() === 'GET' ? ['data' => []] : ['id' => 're_1', 'amount' => 2500, 'status' => 'succeeded', 'payment_intent' => 'pi_1'])]);
        $this->travel(6)->minutes();
        Refunds::checkAll();
        $made = array_find($this->asked, fn (Request $request): bool => $request->method() === 'POST');
        $this->assertSame([self::REFUND], $made?->header('Idempotency-Key'));
        $this->assertSame(['payment_intent' => 'pi_1', 'amount' => '2500', 'metadata' => ['refund' => self::REFUND]], array_map(fn (mixed $value): mixed => is_int($value) ? (string) $value : $value, $made->data()));
        $this->assertDatabaseHas('shop_refunds', ['id' => self::REFUND, 'status' => 'done', 'reference' => 're_1']);
        $this->assertSame([2500, null], [$this->order->refresh()->refunded_total, $this->order->problem]);
        $this->assertSame(['problem' => null, 'mails' => 1], ['problem' => $this->order->problem, 'mails' => $this->order->mails()->where('kind', 'refunded')->count()]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function payment(string $provider, string $status, array $values): void
    {
        DB::table('shop_payments')->insert([
            'id' => self::PAYMENT, 'order_id' => $this->order->id, 'provider' => $provider, 'is_test' => false, 'status' => $status, 'amount' => 10000, 'currency' => 'EUR',
            'url' => Crypt::encryptString('https://checkout.example.com/x'), 'closes_at' => now()->addMinutes(31), 'check_at' => now()->addMinutes(5), 'checks' => 0, 'created_at' => now(), 'updated_at' => now(), ...$values,
        ]);
    }

    /**
     * @param  array<string, mixed>  $answers
     */
    private function answers(array $answers): void
    {
        Http::fake(array_map(fn (mixed $answer): mixed => function (Request $request) use ($answer): mixed {
            $this->asked[] = $request;

            return is_array($answer) ? Http::response($answer) : $answer($request);
        }, $answers));
    }
}
