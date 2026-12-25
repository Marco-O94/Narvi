<?php

namespace Narvi\Shop\Tests;

use App\Models\Integration;
use App\Models\User;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Narvi\Payments\PaymentMessage;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\PayPal;
use Narvi\Payments\RefundStatus;
use Narvi\Payments\Stripe;
use Narvi\Shop\Checkout\Reservation;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Payments\Payment;
use Narvi\Shop\Payments\Payments;
use Narvi\Shop\Payments\Refunds;
use Narvi\Shop\Product;
use Narvi\Shop\Shop;
use Symfony\Component\HttpFoundation\Response;

require_once __DIR__.'/SellingTestCase.php';

/**
 * Stripe and PayPal, with answers in the form of their documentation. No test reaches them.
 */
class OnlineProvidersTest extends SellingTestCase
{
    private const string SECRET = 'whsec_the-signing-secret';

    private const string PAYPAL = 'https://api-m.paypal.com';

    private const string CLIENT = 'the-client-id';

    private Product $coat;

    /** @var array<string, mixed> what the provider answers, by "METHOD path" without the host, the longest that fits. A closure gets the request */
    private array $answers = [];

    /** @var list<Request> */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->coat = self::publicCoat();
        self::price($this->coat, ['price' => 12900]);
        DB::table('shop_variants')->where('sku', 'COAT-M')->update(['stock' => 5]);
        Integration::query()->delete();
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake(function (Request $request): mixed {
            $this->assertSame(1, DB::transactionLevel(), 'A provider is never asked inside a transaction.');
            $this->asked[] = $request;
            $name = $request->method().' '.parse_url($request->url(), PHP_URL_PATH);
            $answer = $this->answers[$name] ?? $this->fail("Nobody expects $name.");

            return match (true) {
                $answer instanceof Closure => $answer($request),
                is_int($answer) => Http::response(['error' => ['type' => 'api_error', 'message' => 'anna@example.com sk_live_secret']], $answer),
                default => Http::response($answer),
            };
        });
    }

    public function test_stripe_makes_its_page_and_the_order_is_paid_only_when_stripe_says_so(): void
    {
        $order = $this->orderedWithStripe(2);
        $payment = $order->payments()->firstOrFail();
        $asked = $this->asked[0];
        $this->assertSame([$payment->id], $asked->header('Idempotency-Key'));
        $this->assertSame(['Bearer sk_live_1234567890'], $asked->header('Authorization'));
        $this->assertSame(['2026-12-16.endive'], $asked->header('Stripe-Version'));
        $data = $asked->data();
        $this->assertSame([(string) $order->total, 'eur', '1'], [(string) $data['line_items'][0]['price_data']['unit_amount'], $data['line_items'][0]['price_data']['currency'], (string) $data['line_items'][0]['quantity']]);
        $this->assertSame('Order at Rossi', $data['line_items'][0]['price_data']['product_data']['name']);
        $this->assertSame([$payment->id, $payment->id, 'false', 'en'], [$data['metadata']['payment'], $data['payment_intent_data']['metadata']['payment'], $data['adaptive_pricing']['enabled'], $data['locale']]);
        $this->assertSame((string) $payment->closes_at->getTimestamp(), (string) $data['expires_at']);
        $this->assertGreaterThanOrEqual(now()->addMinutes(30)->getTimestamp(), $payment->closes_at->getTimestamp());
        $this->assertSame("https://example.com{$order->path('/return')}", $data['success_url']);
        $this->assertStringNotContainsString('Via Roma', $asked->body());

        // Coming back proves nothing, and neither does a message.
        $this->answerSession($payment, ['status' => 'open', 'payment_status' => 'unpaid']);
        $this->get($order->path('/return?paid=1'))->assertRedirect($order->path());
        $this->stripeSays('checkout.session.completed', $this->checkout($payment))->assertOk();
        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);

        $this->answerSession($payment);
        $this->stripeSays('checkout.session.completed', $this->checkout($payment), 'evt_2')->assertOk()->assertContent('');
        $this->assertSame([OrderStatus::Paid, 1001], [$order->refresh()->status, $order->number]);
        $this->assertSame([PaymentStatus::Paid, 'pi_1', $order->total], [$payment->refresh()->status, $payment->charge, $payment->received]);
        $this->assertSame(['COAT-M' => 3, 'COAT-L' => 0], self::stock($this->coat));
        $this->assertNotNull(Integration::connected('shop/stripe')?->worked_at);
    }

    public function test_the_signature_of_stripe(): void
    {
        $payment = $this->orderedWithStripe()->payments()->firstOrFail();
        $this->answerSession($payment);
        $asked = count($this->asked);
        $log = Log::spy();
        $body = (string) json_encode($this->event('checkout.session.completed', $this->checkout($payment)));
        $sign = fn (int $time, string $secret = self::SECRET): string => hash_hmac('sha256', "$time.$body", $secret);
        $now = now()->getTimestamp();
        $old = $now - 301;

        foreach ([
            '', 'v1=', "t=$now", "t=$now,v1=", "t=$now,v1=".$sign($now, 'whsec_other'), "t=$now,v0={$sign($now)}", "t=$now,secret={$sign($now)},payload={$sign($now)}", "t=$old,v1={$sign($old)}",
            't='.($now + 301).",v1={$sign($now + 301)}", "t=x$now,v1=".hash_hmac('sha256', "x$now.$body", self::SECRET), "t=$now,v1={$sign($now - 1)}",
        ] as $header) {
            $this->message('stripe', $body, ['Stripe-Signature' => $header])->assertStatus(400);
        }

        // Not one character of the body may change.
        $this->message('stripe', "$body ", ['Stripe-Signature' => "t=$now,v1={$sign($now)}"])->assertStatus(400);
        $this->assertSame([0, $asked], [PaymentMessage::query()->count(), count($this->asked)]);
        $log->shouldHaveReceived('warning')->once();

        // Two while a secret is replaced, among names that prove nothing.
        $this->message('stripe', $body, ['Stripe-Signature' => "t=$now, v0=x, v1={$sign($now, 'whsec_other')}, v1={$sign($now)}, destination=x"])->assertOk();
        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
    }

    public function test_a_message_that_comes_twice_late_or_without_an_answer(): void
    {
        $order = $this->orderedWithStripe();
        $payment = $order->payments()->firstOrFail();
        $says = fn (string $id): TestResponse => $this->stripeSays('checkout.session.completed', $this->checkout($payment), $id);

        // Stripe tries again after these.
        $this->answers["GET /v1/checkout/sessions/$payment->reference"] = 500;
        $says('evt_1')->assertStatus(503);
        $this->answers["GET /v1/checkout/sessions/$payment->reference"] = fn () => throw new ConnectionException('to https://api.stripe.com with sk_live_1234567890');
        $says('evt_1')->assertStatus(503);
        $this->assertNull(PaymentMessage::query()->sole()->handled_at);
        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);

        // Two at once: while the first asks, the second pays.
        $isFirst = true;
        $this->answers["GET /v1/checkout/sessions/$payment->reference"] = function () use (&$isFirst, $says, $payment): mixed {
            if ($isFirst) {
                $isFirst = false;
                $says('evt_1')->assertOk();
            }

            return Http::response($this->checkout($payment));
        };
        $says('evt_1')->assertOk();
        $this->assertSame([OrderStatus::Paid, 1001, null], [$order->refresh()->status, $order->number, $order->problem]);
        $this->assertSame(['COAT-M' => 4, 'COAT-L' => 0], self::stock($this->coat));

        // The same one again asks nothing.
        $asked = count($this->asked);
        $says('evt_1')->assertOk();
        $this->assertSame([$asked, 1], [count($this->asked), PaymentMessage::query()->count()]);

        // One that never came: the schedule asks. The money comes after the order ended.
        $late = $this->orderedWithStripe();
        $other = $late->payments()->firstOrFail();
        $this->answerSession($other, ['status' => 'expired', 'payment_status' => 'unpaid']);
        $this->travel(50)->minutes();
        Payments::checkAll();
        $this->assertSame(OrderStatus::Expired, $late->refresh()->status);
        $this->answerSession($other);
        $this->stripeSays('checkout.session.async_payment_succeeded', $this->checkout($other), 'evt_3')->assertOk();
        $this->assertSame([OrderStatus::Paid, 1002], [$late->refresh()->status, $late->number]);
    }

    public function test_another_amount_another_currency_or_a_test_never_pays(): void
    {
        foreach ([['amount_total' => 1], ['currency' => 'usd'], ['livemode' => false], ['metadata' => ['payment' => 'another']], ['payment_status' => 'no_payment_required', 'amount_total' => 0]] as $index => $wrong) {
            $order = $this->orderedWithStripe();
            $payment = $order->payments()->firstOrFail();
            $this->answerSession($payment, $wrong);
            $this->stripeSays('checkout.session.completed', $this->checkout($payment), "evt_$index")->assertOk();
            $this->assertSame([OrderStatus::Pending, 'amount', null], [$order->refresh()->status, $order->problem, $order->number]);
            $this->assertSame(PaymentStatus::Review, $payment->refresh()->status);
            Reservation::query()->delete();
        }
    }

    public function test_money_on_its_way_with_stripe(): void
    {
        $order = $this->orderedWithStripe();
        $payment = $order->payments()->firstOrFail();
        $this->answerSession($payment, ['payment_status' => 'unpaid', 'payment_intent' => ['id' => 'pi_1', 'status' => 'processing']]);
        $this->stripeSays('checkout.session.completed', $this->checkout($payment))->assertOk();
        $this->assertSame([PaymentStatus::Processing, OrderStatus::Pending], [$payment->refresh()->status, $order->refresh()->status]);
        $this->answerSession($payment, ['payment_status' => 'unpaid', 'payment_intent' => ['id' => 'pi_1', 'status' => 'requires_payment_method']]);
        $this->stripeSays('checkout.session.async_payment_failed', $this->checkout($payment), 'evt_2')->assertOk();
        $this->assertSame(PaymentStatus::Failed, $payment->refresh()->status);
    }

    public function test_what_is_not_ours_changes_nothing(): void
    {
        $this->message('stripe', '{}')->assertNotFound();
        $order = $this->orderedWithStripe();
        $this->message('nobody', '{}')->assertNotFound();
        $this->message('paypal', '{}')->assertNotFound();
        $this->message('stripe', str_repeat('x', 1_000_001))->assertStatus(413);
        // Another site with the same account.
        $this->stripeSays('checkout.session.completed', ['id' => 'cs_other', 'metadata' => ['payment' => "x' or 1=1"], 'payment_intent' => 'pi_other'])->assertOk();
        $this->stripeSays('invoice.paid', ['id' => 'in_1'], 'evt_2')->assertOk();
        $this->assertSame([OrderStatus::Pending, 2], [$order->refresh()->status, PaymentMessage::query()->whereNotNull('handled_at')->count()]);
    }

    public function test_stripe_that_refuses_says_only_its_codes(): void
    {
        $this->connectStripe();
        $this->answers['POST /v1/checkout/sessions'] = fn () => Http::response(['error' => ['type' => 'invalid_request_error', 'code' => 'email_invalid', 'param' => 'customer_email', 'message' => 'Invalid email address: anna@example.com']], 400);
        $this->add('COAT-M');
        $this->post('/shop/checkout', $this->form(['provider' => 'stripe']))->assertRedirectContains('/shop/orders/');
        $payment = Payment::query()->sole();
        $this->assertSame([PaymentStatus::Failed, 'Stripe refused it, with the status 400: invalid_request_error, email_invalid, customer_email.'], [$payment->status, $payment->error]);

        $this->answers['POST /v1/checkout/sessions'] = 401;
        $this->post($payment->order->path('/pay'), ['provider' => 'stripe'])->assertRedirect();
        $this->assertSame('Stripe refused the keys, or they lack a permission.', Integration::connected('shop/stripe')?->error);
    }

    public function test_the_page_of_stripe_closes_before_another_payment_begins(): void
    {
        $order = $this->orderedWithStripe();
        $payment = $order->payments()->firstOrFail();
        $this->answerSession($payment, ['status' => 'open', 'payment_status' => 'unpaid']);
        $close = "POST /v1/checkout/sessions/$payment->reference/expire";

        // Without the permission the page stays open, so nothing goes on.
        $this->answers[$close] = 403;
        $this->post($order->path('/give-up'))->assertSessionHasErrors('form');
        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);

        // Somebody paid in this moment.
        $this->answers[$close] = function () use ($payment): mixed {
            $this->answerSession($payment);

            return Http::response(['error' => ['type' => 'invalid_request_error']], 400);
        };
        $this->post($order->path('/give-up'))->assertRedirect($order->path());
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
    }

    public function test_paypal_takes_the_money_once_and_only_while_the_pieces_are_there(): void
    {
        $order = $this->orderedWithPayPal();
        $payment = $order->payments()->firstOrFail();
        $asked = array_find($this->asked, fn (Request $request): bool => str_ends_with($request->url(), '/v2/checkout/orders'));
        $this->assertSame([$payment->id], $asked?->header('PayPal-Request-Id'));
        $data = $asked->data();
        $this->assertSame(['currency_code' => 'EUR', 'value' => '129.00'], $data['purchase_units'][0]['amount']);
        $this->assertSame([$payment->id, 'Anna Rossi', 'IT'], [$data['purchase_units'][0]['custom_id'], $data['purchase_units'][0]['shipping']['name']['full_name'], $data['purchase_units'][0]['shipping']['address']['country_code']]);
        $context = $data['payment_source']['paypal']['experience_context'];
        $this->assertSame(['SET_PROVIDED_ADDRESS', 'PAY_NOW', 'IMMEDIATE_PAYMENT_REQUIRED', 'en-GB'], [$context['shipping_preference'], $context['user_action'], $context['payment_method_preference'], $context['locale']]);
        $this->assertStringNotContainsString('Anna@Example.com', $asked->body());

        $captures = [];
        $this->answers['GET /v2/checkout/orders/PP-1'] = $this->payPalOrder($payment, 'APPROVED');
        $this->answers['POST /v2/checkout/orders/PP-1/capture'] = function (Request $request) use (&$captures, $payment): mixed {
            $captures[] = $request->header('PayPal-Request-Id')[0];
            $this->assertSame('{}', $request->body());
            $this->answers['GET /v2/checkout/orders/PP-1'] = $this->payPalOrder($payment, 'COMPLETED', 'COMPLETED');

            // As an account answers that gets the same capture twice.
            return Http::response(['name' => 'UNPROCESSABLE_ENTITY', 'details' => [['issue' => 'ORDER_ALREADY_CAPTURED']]], 422);
        };
        $this->payPalSays('CHECKOUT.ORDER.APPROVED', ['id' => 'PP-1', 'purchase_units' => [['custom_id' => $payment->id]]])->assertOk();
        $this->payPalSays('PAYMENT.CAPTURE.COMPLETED', ['id' => 'CAP-1', 'custom_id' => $payment->id], 'WH-2')->assertOk();
        $this->assertCount(1, $captures);
        $this->assertLessThanOrEqual(38, strlen($captures[0]));
        $this->assertNotSame($payment->id, $captures[0]);
        $this->assertSame([OrderStatus::Paid, 'CAP-1', 12900], [$order->refresh()->status, $payment->refresh()->charge, $payment->received]);
        $this->assertSame(['COAT-M' => 4, 'COAT-L' => 0], self::stock($this->coat));

        // The next buyer agrees after the last pieces went to somebody else.
        $late = $this->orderedWithPayPal();
        $other = $late->payments()->firstOrFail();
        Reservation::query()->delete();
        DB::table('shop_variants')->update(['stock' => 0]);
        $this->answers['GET /v2/checkout/orders/PP-1'] = $this->payPalOrder($other, 'APPROVED');
        $this->get($late->path('/return'));
        $this->assertCount(1, $captures);
        $this->assertSame([PaymentStatus::Expired, OrderStatus::Pending], [$other->refresh()->status, $late->refresh()->status]);
    }

    public function test_the_states_of_paypal(): void
    {
        $order = $this->orderedWithPayPal();
        $payment = $order->payments()->firstOrFail();
        // Completed says nothing: the capture does.
        $this->answers['GET /v2/checkout/orders/PP-1'] = $this->payPalOrder($payment, 'COMPLETED', 'PENDING');
        Payments::settle($payment);
        $this->assertSame([PaymentStatus::Processing, OrderStatus::Pending], [$payment->status, $order->refresh()->status]);
        $this->answers['GET /v2/checkout/orders/PP-1'] = $this->payPalOrder($payment, 'COMPLETED', 'DECLINED');
        Payments::settle($payment);
        $this->assertSame([PaymentStatus::Failed, 'The payment did not go through.'], [$payment->status, $payment->error]);
        $this->answers['GET /v2/checkout/orders/PP-1'] = $this->payPalOrder($payment, 'COMPLETED', 'COMPLETED', '128.99');
        Payments::settle($payment);
        $this->assertSame([PaymentStatus::Review, 12899, 'amount'], [$payment->status, $payment->received, $order->refresh()->problem]);

        // The buyer has no money: they can try again.
        $declined = $this->orderedWithPayPal();
        $other = $declined->payments()->firstOrFail();
        $this->answers['GET /v2/checkout/orders/PP-1'] = $this->payPalOrder($other, 'APPROVED');
        $this->answers['POST /v2/checkout/orders/PP-1/capture'] = fn () => Http::response(['name' => 'UNPROCESSABLE_ENTITY', 'details' => [['issue' => 'INSTRUMENT_DECLINED']]], 422);
        Payments::settle($other);
        $this->assertSame(PaymentStatus::Failed, $other->status);
        $this->assertTrue(Payments::canTryAgain($declined));
    }

    public function test_paypal_checks_its_messages_itself_and_gets_them_as_they_came(): void
    {
        $order = $this->orderedWithPayPal();
        $payment = $order->payments()->firstOrFail();
        $this->answers['GET /v2/checkout/orders/PP-1'] = $this->payPalOrder($payment, 'COMPLETED', 'COMPLETED');
        // Encoded again this would be another text: the spaces, the slash, the number and the letter.
        $body = '{ "id":"WH-1",  "event_type":"PAYMENT.CAPTURE.COMPLETED", "n": 1.10, "u":"a\/b", "è":"\u00e8", "resource":{"id":"CAP-1","custom_id":"'.$payment->id.'"} }';

        $asked = count($this->asked);
        $this->message('paypal', $body)->assertStatus(400);
        $this->message('paypal', 'not json', self::signed())->assertStatus(400);
        $this->message('paypal', $body, ['PayPal-Transmission-Sig' => '', ...array_diff_key(self::signed(), ['PayPal-Transmission-Sig' => 0])])->assertStatus(400);
        // What cannot be of PayPal costs no question.
        $this->message('paypal', '{"id":"WH-1"}', self::signed())->assertStatus(400);
        $this->message('paypal', $body, ['PayPal-Cert-Url' => 'https://paypal.com.example.org/cert'] + self::signed())->assertStatus(400);
        $this->message('paypal', $body, ['PayPal-Transmission-Time' => 'now'] + self::signed())->assertStatus(400);
        $this->assertCount($asked, $this->asked);

        $this->answers['POST /v1/notifications/verify-webhook-signature'] = ['verification_status' => 'FAILURE'];

        for ($i = 0; $i < 20; $i++) {
            $this->message('paypal', $body, self::signed())->assertStatus(400);
        }

        $asked = count($this->asked);
        $this->message('paypal', $body, self::signed())->assertStatus(503);
        $this->assertCount($asked, $this->asked);
        $this->travel(61)->seconds();
        $this->answers['POST /v1/notifications/verify-webhook-signature'] = 500;
        $this->message('paypal', $body, self::signed())->assertStatus(503);
        $this->assertSame([0, OrderStatus::Pending], [PaymentMessage::query()->count(), $order->refresh()->status]);

        $this->answers['POST /v1/notifications/verify-webhook-signature'] = function (Request $request) use ($body): mixed {
            $this->assertStringEndsWith(',"webhook_event":'.$body.'}', $request->body());
            $this->assertSame(['SHA256withRSA', 'WEBHOOK1'], [$request->data()['auth_algo'], $request->data()['webhook_id']]);

            return Http::response(['verification_status' => 'SUCCESS']);
        };
        $this->message('paypal', $body, self::signed())->assertOk();
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
    }

    public function test_a_token_of_paypal_is_kept_encrypted_and_asked_again_when_it_ends(): void
    {
        $order = $this->orderedWithPayPal();
        $payment = $order->payments()->firstOrFail();
        $isToken = fn (Request $request): bool => str_ends_with($request->url(), '/v1/oauth2/token');
        $this->assertCount(1, array_filter($this->asked, $isToken));
        $this->assertStringNotContainsString('token-1', (string) json_encode(DB::table('cache')->get()));

        $this->answers['GET /v2/checkout/orders/PP-1'] = fn (Request $request) => $request->hasHeader('Authorization', 'Bearer token-2') ? Http::response($this->payPalOrder($payment, 'CREATED')) : Http::response([], 401);
        $this->answers['POST /v1/oauth2/token'] = ['access_token' => 'token-2', 'expires_in' => 32400];
        Payments::settle($payment);
        $this->assertCount(2, array_filter($this->asked, $isToken));
        $this->assertNull(Integration::connected('shop/paypal')?->failed_at);
    }

    public function test_a_page_that_is_not_of_paypal_is_no_page(): void
    {
        $this->connectPayPal();

        foreach (['https://evilpaypal.com/x', 'http://www.paypal.com/x', 'https://www.paypal.com.example.org/x', null] as $url) {
            $this->answers['POST /v2/checkout/orders'] = ['id' => 'PP-1', 'status' => 'PAYER_ACTION_REQUIRED', 'links' => $url === null ? [] : [['rel' => 'payer-action', 'href' => $url]]];
            $this->someoneElse();
            $this->add('COAT-M');
            $this->post('/shop/checkout', $this->form(['provider' => 'paypal']))->assertRedirectContains('/shop/orders/');
            $this->assertSame('PayPal gave no page on which to pay.', Payment::query()->latest('id')->firstOrFail()->error);
        }
    }

    public function test_refunds_with_stripe_and_a_refund_without_an_answer(): void
    {
        $order = $this->paidWithStripe(3);
        $line = $order->lines->sole();
        $keys = [];
        $this->answers['POST /v1/refunds'] = function (Request $request) use (&$keys): mixed {
            $keys[] = $request->header('Idempotency-Key')[0];

            return match (count($keys)) {
                1 => throw new ConnectionException('gone'),
                2 => Http::response([], 401),
                default => Http::response($this->stripeRefund('re_1', (int) $request->data()['amount'], $request->data()['metadata']['refund'])),
            };
        };
        $refund = Refunds::make($order, 0, [['line' => $line->id, 'quantity' => 1, 'restock' => true]], 0, 0, 'withdrawal', null);
        $this->assertSame([RefundStatus::Created, 0], [$refund->status, $order->refresh()->refunded_total]);
        Refunds::checkAll();
        $this->assertCount(1, $keys);

        // It is not there, so it is asked again by the same key.
        $this->answers['GET /v1/refunds'] = ['data' => []];
        $this->travel(6)->minutes();
        Refunds::checkAll();
        // Refused now, but the first may have worked: nobody may take it for failed and make another one.
        $this->assertSame([RefundStatus::Created, null], [$refund->refresh()->status, $order->refresh()->problem]);
        $this->travel(6)->minutes();
        Refunds::checkAll();
        $this->assertSame([$refund->id, $refund->id, $refund->id], $keys);
        $this->assertSame([RefundStatus::Done, 're_1'], [$refund->refresh()->status, $refund->reference]);
        $this->assertSame([12900, null], [$order->refresh()->refunded_total, $order->problem]);
        $this->assertSame(['COAT-M' => 3, 'COAT-L' => 0], self::stock($this->coat));

        // Its message comes later and changes nothing.
        $this->answers['GET /v1/refunds/re_1'] = $this->stripeRefund('re_1', 12900, $refund->id);
        $this->stripeSays('refund.updated', ['id' => 're_1', 'payment_intent' => 'pi_1'], 'evt_r1')->assertOk();
        $this->assertSame([12900, 1], [$order->refresh()->refunded_total, $order->refunds()->count()]);

        // The bank gives it back days later.
        $this->answers['GET /v1/refunds/re_1'] = ['failure_reason' => 'lost_or_stolen_card', 'status' => 'failed'] + $this->stripeRefund('re_1', 12900, $refund->id);
        $this->stripeSays('refund.failed', ['id' => 're_1', 'payment_intent' => 'pi_1'], 'evt_r2')->assertOk();
        $this->assertSame([0, 'refund', 0], [$order->refresh()->refunded_total, $order->problem, $order->lines()->sole()->refunded_quantity]);
        $this->assertSame('Stripe could not give the money back: lost_or_stolen_card.', $refund->refresh()->error);

        // Made once more: the piece is back in the stock already. The next one is not.
        $this->answers['POST /v1/refunds'] = fn (Request $request) => Http::response($this->stripeRefund('re_'.$request->header('Idempotency-Key')[0], (int) $request->data()['amount'], $request->data()['metadata']['refund']));
        Refunds::make($order, 1, [['line' => $line->id, 'quantity' => 1, 'restock' => true]], 0, 0, 'withdrawal', null);
        $this->assertSame([12900, 3, 1], [$order->refresh()->refunded_total, self::stock($this->coat)['COAT-M'], $order->lines->sole()->restocked]);
        Refunds::make($order, 2, [['line' => $line->id, 'quantity' => 1, 'restock' => true]], 0, 0, 'withdrawal', null);
        $this->assertSame([4, 2], [self::stock($this->coat)['COAT-M'], $order->lines()->sole()->restocked]);
    }

    public function test_after_the_key_is_forgotten_a_refund_is_looked_for_and_not_made(): void
    {
        $order = $this->paidWithStripe();
        $this->answers['POST /v1/refunds'] = 500;
        $refund = Refunds::make($order, 0, [], 0, 1000, 'agreement', null);
        $made = count(array_filter($this->asked, fn (Request $request): bool => $request->method() === 'POST' && str_ends_with($request->url(), '/refunds')));
        $this->travel(21)->hours();
        $this->answers['GET /v1/refunds'] = 500;
        Refunds::checkAll();
        $this->assertSame([RefundStatus::Created, 'refund'], [$refund->refresh()->status, $order->refresh()->problem]);

        // It was made after all.
        $this->answers['GET /v1/refunds'] = ['data' => [$this->stripeRefund('re_9', 5, 'another'), $this->stripeRefund('re_1', 1000, $refund->id)]];
        $this->travel(7)->hours();
        Refunds::checkAll();
        $this->assertSame([RefundStatus::Done, 're_1', 1000], [$refund->refresh()->status, $refund->reference, $order->refresh()->refunded_total]);

        $second = Refunds::make($order, 1, [], 0, 500, 'agreement', null);
        $this->answers['GET /v1/refunds'] = ['data' => []];
        $this->travel(21)->hours();
        Refunds::checkAll();
        $this->assertSame(RefundStatus::Failed, $second->refresh()->status);
        $this->assertSame($made + 1, count(array_filter($this->asked, fn (Request $request): bool => $request->method() === 'POST' && str_ends_with($request->url(), '/refunds'))));
    }

    public function test_a_refund_made_on_the_site_of_a_provider(): void
    {
        $order = $this->paidWithStripe();
        $this->answers['GET /v1/refunds/re_7'] = $this->stripeRefund('re_7', 2900, null);
        $this->stripeSays('refund.created', ['id' => 're_7', 'payment_intent' => 'pi_1'], 'evt_1')->assertOk();
        $this->stripeSays('refund.updated', ['id' => 're_7', 'payment_intent' => 'pi_1'], 'evt_2')->assertOk();
        $refund = $order->refunds()->sole();
        $this->assertSame([true, 'outside', 2900, [], RefundStatus::Done], [$refund->is_outside, $refund->reason, $refund->free_amount, $refund->lines, $refund->status]);
        $this->assertSame([2900, 523], [$order->refresh()->refunded_total, $refund->vat[0]['vat']]);
        $this->assertSame(['COAT-M' => 4, 'COAT-L' => 0], self::stock($this->coat));

        // One that a person wrote down here, and made on the site of Stripe.
        $written = Refunds::make($order, 1, [], 0, 1000, 'agreement', null, true);
        $this->answers['GET /v1/refunds/re_9'] = $this->stripeRefund('re_9', 1000, null);
        $this->stripeSays('refund.created', ['id' => 're_9', 'payment_intent' => 'pi_1'], 'evt_9')->assertOk();
        $this->assertSame(['re_9', 3900, 2, null], [$written->refresh()->reference, $order->refresh()->refunded_total, $order->refunds()->count(), $order->problem]);

        // Written down with another amount: a person looks whether it is there twice.
        Refunds::make($order, 2, [], 0, 500, 'agreement', null, true);
        $this->answers['GET /v1/refunds/re_10'] = $this->stripeRefund('re_10', 600, null);
        $this->stripeSays('refund.created', ['id' => 're_10', 'payment_intent' => 'pi_1'], 'evt_10')->assertOk();
        $this->assertSame([5000, 4, 'refund'], [$order->refresh()->refunded_total, $order->refunds()->count(), $order->problem]);

        // One that belongs to another payment.
        $this->answers['GET /v1/refunds/re_8'] = ['payment_intent' => 'pi_other'] + $this->stripeRefund('re_8', 100, null);
        $this->stripeSays('refund.created', ['id' => 're_8', 'payment_intent' => 'pi_1'], 'evt_3')->assertOk();
        $this->assertSame(4, $order->refunds()->count());

        $this->stripeSays('charge.dispute.created', ['id' => 'dp_1', 'payment_intent' => 'pi_1'], 'evt_4')->assertOk();
        $this->assertSame('dispute', $order->refresh()->problem);
    }

    public function test_a_refund_whose_message_comes_before_that_of_its_payment(): void
    {
        $order = $this->orderedWithStripe();
        $payment = $order->payments()->firstOrFail();
        $this->answerSession($payment);
        $this->answers['GET /v1/refunds/re_7'] = $this->stripeRefund('re_7', 2900, null);
        $says = fn (): TestResponse => $this->stripeSays('refund.created', ['id' => 're_7', 'payment_intent' => 'pi_1']);
        $this->answers['GET /v1/payment_intents/pi_1'] = 403;
        $says()->assertStatus(503);
        $this->answers['GET /v1/payment_intents/pi_1'] = ['id' => 'pi_1', 'metadata' => ['payment' => $payment->id]];
        $says()->assertOk();
        $this->assertSame([OrderStatus::Paid, 2900], [$order->refresh()->status, $order->refunded_total]);

        // One of another site.
        $this->answers['GET /v1/payment_intents/pi_9'] = 404;
        $this->stripeSays('charge.dispute.created', ['id' => 'dp_1', 'payment_intent' => 'pi_9'], 'evt_2')->assertOk();
        $this->assertNull($order->refresh()->problem);
    }

    public function test_refunds_with_paypal(): void
    {
        $order = $this->orderedWithPayPal(2);
        $payment = $order->payments()->firstOrFail();
        $this->answers['GET /v2/checkout/orders/PP-1'] = $this->payPalOrder($payment, 'COMPLETED', 'COMPLETED', '258.00');
        Payments::settle($payment);
        $refund = fn (string $id, string $value, string $status, ?string $ours): array => ['id' => $id, 'status' => $status, 'amount' => ['currency_code' => 'EUR', 'value' => $value], 'custom_id' => $ours, 'links' => [['rel' => 'self', 'href' => self::PAYPAL."/v2/payments/refunds/$id"], ['rel' => 'up', 'href' => self::PAYPAL.'/v2/payments/captures/CAP-1']]];
        $this->answers['POST /v2/payments/captures/CAP-1/refund'] = function (Request $request) use ($refund): mixed {
            $this->assertSame(['value' => '129.00', 'currency_code' => 'EUR'], $request->data()['amount']);

            return Http::response($refund('R-1', '129.00', 'PENDING', $request->header('PayPal-Request-Id')[0]), 201);
        };
        $made = Refunds::make($order, 0, [['line' => $order->lines->sole()->id, 'quantity' => 1, 'restock' => false]], 0, 0, 'defect', null);
        $this->assertSame([RefundStatus::Pending, 0], [$made->status, $order->refresh()->refunded_total]);
        $this->answers['GET /v2/payments/refunds/R-1'] = $refund('R-1', '129.00', 'COMPLETED', $made->id);
        $this->payPalSays('PAYMENT.CAPTURE.REFUNDED', $refund('R-1', '129.00', 'COMPLETED', $made->id))->assertOk();
        $this->assertSame([RefundStatus::Done, 12900], [$made->refresh()->status, $order->refresh()->refunded_total]);

        // On its site, where it repeats the id of the payment.
        $this->answers['GET /v2/payments/refunds/R-2'] = $refund('R-2', '10.00', 'COMPLETED', $payment->id);
        $this->payPalSays('PAYMENT.CAPTURE.REFUNDED', $refund('R-2', '10.00', 'COMPLETED', $payment->id), 'WH-2')->assertOk();
        $this->assertSame([13900, 2], [$order->refresh()->refunded_total, $order->refunds()->count()]);

        // Without an answer for a day: the order knows its refunds.
        $this->answers['POST /v2/payments/captures/CAP-1/refund'] = 500;
        $lost = Refunds::make($order, 2, [], 0, 100, 'agreement', null);
        $this->answers['GET /v2/checkout/orders/PP-1'] = array_replace_recursive($this->payPalOrder($payment, 'COMPLETED', 'COMPLETED', '258.00'), ['purchase_units' => [['payments' => ['refunds' => [$refund('R-3', '1.00', 'COMPLETED', $lost->id)]]]]]);
        $this->travel(21)->hours();
        Refunds::checkAll();
        $this->assertSame([RefundStatus::Done, 'R-3'], [$lost->refresh()->status, $lost->reference]);

        $this->payPalSays('PAYMENT.CAPTURE.REVERSED', $refund('R-4', '1.00', 'COMPLETED', null), 'WH-3')->assertOk();
        $this->assertSame('dispute', $order->refresh()->problem);
    }

    public function test_keys_of_the_other_kind_ask_about_nothing(): void
    {
        $order = $this->orderedWithStripe();
        $this->connectStripe('sk_test_1234567890');
        $asked = count($this->asked);
        $this->stripeSays('checkout.session.completed', $this->checkout($order->payments()->firstOrFail()))->assertStatus(503);
        $this->assertCount($asked, $this->asked);
        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
    }

    public function test_an_administrator_connects_them_and_a_test_charges_nothing(): void
    {
        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => now()->getTimestamp()]);
        $this->get('/admin/integrations')->assertSee('https:\/\/example.com\/shop\/payments\/stripe\/messages', false)->assertSee('https:\/\/example.com\/shop\/payments\/paypal\/messages', false);
        $save = fn (string $name, array $settings, array $secrets): TestResponse => $this->putJson("/admin/integrations/shop/$name", ['settings' => (object) $settings, 'secrets' => $secrets, 'confirmed' => true]);

        $save('stripe', ['klarna' => 'no'], ['key' => 'pk_live_1', 'webhookSecret' => 'we_1'])->assertInvalid(['secrets.key' => 'publishable', 'secrets.webhookSecret' => 'whsec_'])->assertDontSee('pk_live_1');
        $save('stripe', ['klarna' => 'no'], ['key' => 'rk_test_1234567890', 'webhookSecret' => self::SECRET])->assertRedirect();
        $save('stripe', ['klarna' => 'no'], ['key' => ''])->assertRedirect();
        $this->assertTrue((new Stripe)->isTest(Integration::connected('shop/stripe')));

        $this->answers['GET /v1/checkout/sessions'] = $this->answers['GET /v1/payment_intents'] = ['data' => []];
        $this->answers['GET /v1/refunds'] = 403;
        $this->assertStringContainsString('lacks the permission for: Refunds.', (new Stripe)->sendTest(Integration::connected('shop/stripe'))['received']);
        $this->answers['GET /v1/refunds'] = ['data' => []];
        $this->post('/admin/integrations/shop/stripe/test')->assertInertiaFlash('tested.ok', true);
        $this->assertStringContainsString('It is a test key', (string) json_encode((new Stripe)->sendTest(Integration::connected('shop/stripe'))));
        $this->assertStringContainsString('No signed message has come with these keys yet', (string) json_encode((new Stripe)->sendTest(Integration::connected('shop/stripe'))));

        // The real key needs its own signing secret, and the messages of the test prove nothing about it.
        PaymentMessage::query()->create(['provider' => 'stripe', 'message_id' => 'evt_1', 'type' => 'x', 'received_at' => now()]);
        $this->assertStringContainsString('The last signed message came', (new Stripe)->sendTest(Integration::connected('shop/stripe'))['received']);
        $this->travel(1)->minutes();
        $save('stripe', ['klarna' => 'no'], ['key' => 'sk_live_1234567890'])->assertInvalid(['secrets.webhookSecret' => 'different webhooks']);
        $save('stripe', ['klarna' => 'no'], ['key' => 'sk_live_1234567890', 'webhookSecret' => 'whsec_live'])->assertRedirect();
        $this->assertStringContainsString('No signed message has come with these keys yet', (new Stripe)->sendTest(Integration::connected('shop/stripe'))['received']);
        $this->assertContains('message', Shop::advice());

        $save('paypal', ['environment' => 'live', 'clientId' => 'x', 'webhookId' => '-'], ['clientSecret' => 'secret'])->assertInvalid(['settings/clientId', 'settings/webhookId']);
        $save('paypal', ['environment' => 'live', 'clientId' => self::CLIENT, 'webhookId' => 'WEBHOOK1'], ['clientSecret' => 'client-secret'])->assertRedirect();
        $connection = Integration::connected('shop/paypal');
        $this->answers['POST /v1/oauth2/token'] = ['access_token' => 'token-1', 'expires_in' => 32400];
        $this->answers['GET /v1/notifications/webhooks/WEBHOOK1'] = ['id' => 'WEBHOOK1', 'url' => 'https://other.example/x', 'event_types' => [['name' => 'PAYMENT.CAPTURE.COMPLETED']]];
        $result = (new PayPal)->sendTest($connection);
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('another address', $result['received']);
        $this->assertStringContainsString('CHECKOUT.ORDER.APPROVED', $result['received']);
        $this->answers['GET /v1/notifications/webhooks/WEBHOOK1'] = ['id' => 'WEBHOOK1', 'url' => 'https://example.com/shop/payments/paypal/messages', 'event_types' => [['name' => '*']]];
        $this->assertTrue((new PayPal)->sendTest($connection)['ok']);

        // The secret of one environment does not go to the other.
        $save('paypal', ['environment' => 'sandbox', 'clientId' => self::CLIENT, 'webhookId' => 'WEBHOOK1'], [])->assertInvalid('secrets.clientSecret');
    }

    public function test_keys_that_cannot_be_read_any_more_close_the_shop_and_break_no_page(): void
    {
        $this->connectStripe();
        $this->connectPayPal();
        $this->assertTrue(Shop::sells());
        DB::table('integrations')->update(['secrets' => 'of another APP_KEY']);
        $this->assertFalse(Shop::sells());
        $this->get($this->coat->pathIn('en'))->assertOk();
        $this->message('stripe', '{}')->assertNotFound();
        $this->assertTrue((new Stripe)->isTest(Integration::query()->where('name', 'shop/stripe')->firstOrFail()));
    }

    private function connectStripe(string $key = 'sk_live_1234567890'): void
    {
        Integration::query()->updateOrCreate(['name' => 'shop/stripe'], ['settings' => (object) [], 'secrets' => ['key' => $key, 'webhookSecret' => self::SECRET], 'connected_at' => now()]);
    }

    private function connectPayPal(): void
    {
        Integration::query()->updateOrCreate(['name' => 'shop/paypal'], ['settings' => (object) ['environment' => 'live', 'clientId' => self::CLIENT, 'webhookId' => 'WEBHOOK1'], 'secrets' => ['clientSecret' => 'client-secret'], 'connected_at' => now()]);
        $this->answers['POST /v1/oauth2/token'] = ['access_token' => 'token-1', 'expires_in' => 32400];
    }

    private function orderedWithStripe(int $quantity = 1): Order
    {
        $this->connectStripe();
        $this->answers['POST /v1/checkout/sessions'] = fn (Request $request) => Http::response(['id' => 'cs_live_'.$request->data()['client_reference_id'], 'status' => 'open', 'url' => 'https://checkout.stripe.com/c/pay/x']);

        return $this->ordered('stripe', $quantity, 'https://checkout.stripe.com/c/pay/x');
    }

    private function paidWithStripe(int $quantity = 1): Order
    {
        $order = $this->orderedWithStripe($quantity);
        $payment = $order->payments()->firstOrFail();
        $this->answerSession($payment);
        Payments::settle($payment);

        return $order->refresh();
    }

    private function orderedWithPayPal(int $quantity = 1): Order
    {
        $this->connectPayPal();
        // Each buyer has another one, and only the last matters here.
        Payment::query()->where('provider', 'paypal')->update(['reference' => DB::raw("reference || '-old'")]);
        $this->answers['POST /v2/checkout/orders'] = ['id' => 'PP-1', 'status' => 'PAYER_ACTION_REQUIRED', 'links' => [['rel' => 'self', 'href' => self::PAYPAL.'/v2/checkout/orders/PP-1'], ['rel' => 'payer-action', 'href' => 'https://www.paypal.com/checkoutnow?token=PP-1']]];

        return $this->ordered('paypal', $quantity, 'https://www.paypal.com/checkoutnow?token=PP-1');
    }

    private function ordered(string $provider, int $quantity, string $page): Order
    {
        $this->someoneElse();
        $this->add('COAT-M', $quantity);
        $this->post('/shop/checkout', $this->form(['provider' => $provider]))->assertSessionHasNoErrors()->assertRedirect($page);

        return Order::query()->latest('id')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function answerSession(Payment $payment, array $values = []): void
    {
        // Nobody paid on a page that is still open or that ended.
        $intent = ['id' => 'pi_1', 'status' => ($values['status'] ?? 'complete') === 'complete' ? 'succeeded' : 'requires_payment_method'];
        $this->answers["GET /v1/checkout/sessions/$payment->reference"] = $values + ['payment_intent' => $intent] + $this->checkout($payment);
    }

    /**
     * @return array<string, mixed>
     */
    private function checkout(Payment $payment): array
    {
        return [
            'id' => $payment->reference, 'object' => 'checkout.session', 'status' => 'complete', 'payment_status' => 'paid', 'amount_total' => $payment->amount, 'currency' => 'eur', 'livemode' => true,
            'client_reference_id' => $payment->id, 'metadata' => ['payment' => $payment->id], 'payment_intent' => ['id' => 'pi_1', 'status' => 'succeeded'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stripeRefund(string $id, int $amount, ?string $ours): array
    {
        return ['id' => $id, 'object' => 'refund', 'amount' => $amount, 'currency' => 'eur', 'payment_intent' => 'pi_1', 'status' => 'succeeded', 'metadata' => $ours === null ? [] : ['refund' => $ours]];
    }

    /**
     * @return array<string, mixed>
     */
    private function payPalOrder(Payment $payment, string $status, ?string $capture = null, string $value = '129.00'): array
    {
        $amount = ['currency_code' => 'EUR', 'value' => $value];

        return ['id' => 'PP-1', 'status' => $status, 'purchase_units' => [[
            'custom_id' => $payment->id, 'amount' => ['currency_code' => 'EUR', 'value' => '129.00'],
            ...$capture === null ? [] : ['payments' => ['captures' => [['id' => 'CAP-1', 'status' => $capture, 'amount' => $amount, 'custom_id' => $payment->id]]]],
        ]]];
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    private function event(string $type, array $object, string $id = 'evt_1'): array
    {
        return ['id' => $id, 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]];
    }

    /**
     * @param  array<string, mixed>  $object
     * @return TestResponse<Response>
     */
    private function stripeSays(string $type, array $object, string $id = 'evt_1'): TestResponse
    {
        if (is_array($object['payment_intent'] ?? null)) {
            // A message does not hold the whole of it.
            $object['payment_intent'] = $object['payment_intent']['id'];
        }

        $body = (string) json_encode($this->event($type, $object, $id));
        $now = now()->getTimestamp();

        return $this->message('stripe', $body, ['Stripe-Signature' => "t=$now,v1=".hash_hmac('sha256', "$now.$body", self::SECRET)]);
    }

    /**
     * @param  array<string, mixed>  $resource
     * @return TestResponse<Response>
     */
    private function payPalSays(string $type, array $resource, string $id = 'WH-1'): TestResponse
    {
        $this->answers['POST /v1/notifications/verify-webhook-signature'] = ['verification_status' => 'SUCCESS'];

        return $this->message('paypal', (string) json_encode(['id' => $id, 'event_type' => $type, 'resource' => $resource]), self::signed());
    }

    /**
     * @return array<string, string>
     */
    private static function signed(): array
    {
        return ['PayPal-Auth-Algo' => 'SHA256withRSA', 'PayPal-Cert-Url' => 'https://api.paypal.com/v1/notifications/certs/CERT-1', 'PayPal-Transmission-Id' => 'id-1', 'PayPal-Transmission-Sig' => 'sig', 'PayPal-Transmission-Time' => '2026-12-24T10:00:00Z'];
    }

    /**
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    private function message(string $provider, string $body, array $headers = []): TestResponse
    {
        return $this->call('POST', "/shop/payments/$provider/messages", server: $this->transformHeadersToServerVars(['Content-Type' => 'application/json', ...$headers]), content: $body);
    }
}
