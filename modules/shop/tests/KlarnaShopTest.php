<?php

namespace Narvi\Shop\Tests;

use App\Models\Integration;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\RefundStatus;
use Narvi\Shop\Checkout\Way;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Payments\Payments;
use Narvi\Shop\Payments\Refunds;

require_once __DIR__.'/SellingTestCase.php';

/**
 * For which orders a visitor may choose Klarna on the page of Stripe.
 */
class KlarnaShopTest extends SellingTestCase
{
    private const string SECRET = 'whsec_1';

    private const string PAGE = 'https://checkout.stripe.com/c/pay/x';

    private Way $pickup;

    /** @var array<string, mixed> what Stripe says of its page */
    private array $session = [];

    private bool $isOn = true;

    /** @var list<Request> those for a page or a refund */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::publicCoat();
        $this->pickup = self::way(null, ['price' => 0]);
        Integration::query()->delete();
        $this->choose('yes');
        Http::preventStrayRequests();
        Http::fake(function (Request $request): mixed {
            $this->assertSame(1, DB::transactionLevel(), 'A provider is never asked inside a transaction.');

            if (str_contains($request->url(), 'payment_method_configurations')) {
                return Http::response(['data' => [['is_default' => true, 'active' => true, 'klarna' => ['available' => $this->isOn, 'display_preference' => ['value' => $this->isOn ? 'on' : 'off']]]]]);
            }

            if ($request->method() === 'POST') {
                $this->asked[] = $request;
            }

            return str_contains($request->url(), '/refunds')
                ? Http::response(['error' => ['type' => 'invalid_request_error', 'code' => 'charge_disputed']], 400)
                : Http::response($this->session + ['id' => 'cs_'.count($this->asked), 'url' => self::PAGE]);
        });
    }

    public function test_an_order_that_klarna_may_pay_can_be_paid_with_it(): void
    {
        $order = $this->buy('Stripe, by card or Klarna', isOffered: true);
        // Nobody asks who comes to the shop where they live, so Stripe decides.
        $this->buy('Stripe, by card or Klarna', isOffered: true, values: ['way' => $this->pickup->id, 'shipping' => null, 'billing' => [...self::ADDRESS, 'country' => 'IT']]);
        $this->buy('Stripe, by card or Klarna', isOffered: true, values: ['country' => 'DE', 'shipping' => [...self::ADDRESS, 'region' => null]]);

        // To pay again it is offered as it was.
        $this->someoneElse();
        DB::table('shop_payments')->update(['status' => 'failed', 'reference' => null]);
        $this->get($order->path())->assertInertia(fn (Assert $page) => $page->where('providers.0.label', 'Stripe, by card or Klarna'));
        $this->post($order->path('/pay'), ['provider' => 'stripe'])->assertRedirect(self::PAGE);
        $this->assertArrayNotHasKey('excluded_payment_method_types', (array_last($this->asked)?->data() ?? []));
    }

    public function test_an_order_that_it_may_not_pay_leaves_it_out(): void
    {
        // A company, in the address of the delivery or of the invoice. It is typed after the page was shown.
        $order = $this->buy('Stripe, by card or Klarna', isOffered: false, values: ['shipping' => [...self::ADDRESS, 'company' => 'Rossi srl']]);
        $this->buy('Stripe, by card or Klarna', isOffered: false, values: ['other_billing' => '1', 'billing' => [...self::ADDRESS, 'company' => 'Rossi srl', 'country' => 'IT']]);
        $this->someoneElse();
        DB::table('shop_payments')->update(['status' => 'failed', 'reference' => null]);
        $this->get($order->path())->assertInertia(fn (Assert $page) => $page->where('providers.0.label', 'Stripe, by card'));

        // Sent later.
        DB::table('shop_variants')->where('sku', 'COAT-M')->update(['stock' => 0, 'when_sold_out' => 'preorder', 'available_on' => now()->addMonth()->toDateString()]);
        $this->buy('Stripe, by card', isOffered: false);
        DB::table('shop_variants')->where('sku', 'COAT-M')->update(['stock' => 9, 'when_sold_out' => 'stop', 'available_on' => null]);

        // Off at Stripe, or here.
        $this->isOn = false;
        Cache::flush();
        $this->buy('Stripe, by card', isOffered: false);
        $this->isOn = true;
        Cache::flush();
        $this->choose('no');
        $this->buy('Stripe, by card', isOffered: false);
    }

    public function test_a_connection_of_before_leaves_it_to_stripe(): void
    {
        $this->choose(null);
        // Also for a company: nothing changes until somebody chooses.
        $this->buy('Stripe, by card', isOffered: true, values: ['shipping' => [...self::ADDRESS, 'company' => 'Rossi srl']]);
        $this->assertSame(['mode', 'line_items', 'client_reference_id', 'metadata', 'payment_intent_data', 'customer_email', 'expires_at', 'success_url', 'cancel_url', 'locale', 'adaptive_pricing'], array_keys($this->asked[0]->data()));
    }

    public function test_an_order_is_paid_once_and_a_refund_that_is_refused_says_so(): void
    {
        $order = $this->buy('Stripe, by card or Klarna', isOffered: true);
        $payment = $order->payments->sole();
        $this->session = ['status' => 'open', 'payment_status' => 'unpaid', 'amount_total' => $order->total, 'currency' => 'eur', 'livemode' => true, 'metadata' => ['payment' => $payment->id], 'payment_intent' => ['id' => 'pi_1', 'status' => 'requires_payment_method']];
        // Klarna said no, and the pieces wait while the buyer takes a card.
        Payments::settle($payment);
        $this->assertSame([PaymentStatus::Open, OrderStatus::Pending], [$payment->status, $order->refresh()->status]);

        $this->session = ['status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => ['id' => 'pi_1', 'status' => 'succeeded']] + $this->session;
        $this->says($payment->id);
        $this->says($payment->id);
        $this->assertSame([OrderStatus::Paid, 1001], [$order->refresh()->status, $order->number]);
        $this->assertSame(['placed', 'paid'], $order->history()->pluck('what')->all());
        $this->assertSame(1, $order->mails()->where('kind', 'confirmation')->count());

        $refund = Refunds::make($order, 0, [], 0, 1000, 'agreement', null);
        $this->assertSame([RefundStatus::Failed, 'Stripe refused it, with the status 400: invalid_request_error, charge_disputed.'], [$refund->status, $refund->error]);
        $this->assertSame([0, OrderStatus::Paid], [$order->refresh()->refunded_total, $order->status]);
    }

    public function test_who_finishes_at_klarna_after_the_page_ended_has_paid(): void
    {
        foreach (['requires_action' => true, 'requires_payment_method' => false] as $intent => $isAskedAgain) {
            $order = $this->buy('Stripe, by card or Klarna', isOffered: true);
            $payment = $order->payments->sole();
            $this->session = ['status' => 'expired', 'payment_status' => 'unpaid', 'amount_total' => $order->total, 'currency' => 'eur', 'livemode' => true, 'metadata' => ['payment' => $payment->id], 'payment_intent' => ['id' => 'pi_1', 'status' => $intent]];
            $this->travel(46)->minutes();
            $this->schedule();
            $this->assertSame([PaymentStatus::Expired, OrderStatus::Expired], [$payment->refresh()->status, $order->refresh()->status]);
            $this->assertSame($isAskedAgain, $payment->check_at !== null);

            // The browser never comes back, and no message comes.
            $this->session = ['payment_intent' => ['id' => 'pi_1', 'status' => 'succeeded']] + $this->session;
            $this->travel(61)->minutes();
            $this->schedule();
            $this->assertSame($isAskedAgain ? OrderStatus::Paid : OrderStatus::Expired, $order->refresh()->status);
            $this->session = [];
        }
    }

    public function test_it_is_not_asked_for_ever(): void
    {
        $order = $this->buy('Stripe, by card or Klarna', isOffered: true);
        $payment = $order->payments->sole();
        $this->session = ['status' => 'expired', 'metadata' => ['payment' => $payment->id], 'payment_intent' => ['id' => 'pi_1', 'status' => 'requires_action']];

        for ($hours = 0; $hours < 6; $hours++) {
            $this->travel(61)->minutes();
            $this->schedule();
        }

        $this->assertNull($payment->refresh()->check_at);
        $this->assertSame(OrderStatus::Expired, $order->refresh()->status);
    }

    private function schedule(): void
    {
        Payments::checkAll();
    }

    /**
     * @param  string  $label  what the checkout says
     * @param  bool  $isOffered  whether the page of Stripe may show it
     * @param  array<string, mixed>  $values
     */
    private function buy(string $label, bool $isOffered, array $values = []): Order
    {
        $this->someoneElse();
        $this->add('COAT-M')->assertSessionHasNoErrors();
        $chosen = ['country' => $values['country'] ?? 'IT', 'way' => $values['way'] ?? $this->courier->id];
        $this->get('/shop/checkout?'.http_build_query($chosen))->assertInertia(fn (Assert $page) => $page->where('providers', [['name' => 'stripe', 'label' => $label]]));
        $this->post('/shop/checkout', $this->form(['provider' => 'stripe', ...$values]))->assertSessionHasNoErrors()->assertRedirect(self::PAGE);
        $this->assertSame($isOffered ? null : ['klarna'], (array_last($this->asked)?->data() ?? [])['excluded_payment_method_types'] ?? null);

        return Order::query()->latest('id')->firstOrFail();
    }

    private function choose(?string $klarna): void
    {
        Integration::query()->updateOrCreate(['name' => 'shop/stripe'], ['settings' => (object) array_filter(['klarna' => $klarna]), 'secrets' => ['key' => 'sk_live_1', 'webhookSecret' => self::SECRET], 'connected_at' => now()]);
    }

    private function says(string $payment): void
    {
        $body = (string) json_encode(['id' => 'evt_1', 'type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_1', 'metadata' => ['payment' => $payment]]]]);
        $now = now()->getTimestamp();
        $this->call('POST', '/shop/payments/stripe/messages', server: $this->transformHeadersToServerVars(['Content-Type' => 'application/json', 'Stripe-Signature' => "t=$now,v1=".hash_hmac('sha256', "$now.$body", self::SECRET)]), content: $body)->assertOk();
    }
}
