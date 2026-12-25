<?php

namespace Narvi\Shop\Tests;

use App\Models\Integration;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail as Mailer;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\RefundStatus;
use Narvi\Shop\Checkout\Way;
use Narvi\Shop\Mails\Mail;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Payments\Payments;
use Narvi\Shop\Payments\Refunds;
use Symfony\Component\Mailer\SentMessage;

require_once __DIR__.'/SellingTestCase.php';

/**
 * For which orders a visitor may choose Klarna, which is paid on the page of Stripe.
 */
class KlarnaShopTest extends SellingTestCase
{
    private const string SECRET = 'whsec_1';

    private const string PAGE = 'https://checkout.stripe.com/c/pay/x';

    private const array BOTH = [['name' => 'stripe', 'label' => 'Stripe, by card'], ['name' => 'klarna', 'label' => 'Klarna, through Stripe']];

    private const string REFUSED = 'Klarna cannot be used for this. Choose another way to pay.';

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
        DB::table('shop_variants')->where('sku', 'COAT-M')->update(['stock' => 9]);
        $this->session = ['status' => 'open'];
        $order = $this->buy('klarna');
        // The card is its neighbour, and its page has no Klarna.
        $this->buy('stripe');
        // Nobody asks who comes to the shop where they live, so Stripe decides.
        $this->buy('klarna', ['way' => $this->pickup->id, 'shipping' => null, 'billing' => [...self::ADDRESS, 'country' => 'IT']]);
        $this->buy('klarna', ['country' => 'DE', 'shipping' => [...self::ADDRESS, 'region' => null]]);

        // Whom Klarna refuses comes back to the order, and chooses again.
        $this->someoneElse();
        $this->get($order->path())->assertInertia(fn (Assert $page) => $page->where('providers', self::BOTH));
        $this->post($order->path('/pay'), ['provider' => 'stripe'])->assertRedirect(self::PAGE);
        $this->assertPage(isKlarna: false);
        $this->post($order->path('/pay'), ['provider' => 'klarna'])->assertRedirect(self::PAGE);
        $this->assertPage(isKlarna: true);
    }

    public function test_another_choice_for_the_same_cart_makes_another_payment(): void
    {
        $this->session = ['status' => 'open'];
        $first = $this->buy('stripe');
        $this->post('/shop/checkout', $this->form(['provider' => 'klarna']))->assertRedirect(self::PAGE);
        $this->assertPage(isKlarna: true);
        $this->assertSame(OrderStatus::Cancelled, $first->refresh()->status);
        $this->assertSame(['klarna'], Order::query()->latest('id')->firstOrFail()->payments->pluck('method')->all());
    }

    public function test_an_order_that_it_may_not_pay_is_refused_and_not_changed(): void
    {
        // A company, in the address of the delivery or of the invoice. It is typed after the page was shown.
        $company = ['shipping' => [...self::ADDRESS, 'company' => 'Rossi srl']];
        $this->refuse($company);
        $this->refuse(['other_billing' => '1', 'billing' => [...self::ADDRESS, 'company' => 'Rossi srl', 'country' => 'IT']]);
        // The page without JavaScript knows it by then.
        $this->get('/shop/checkout')->assertInertia(fn (Assert $page) => $page->where('providers', [self::BOTH[0]]));
        $order = $this->buy('stripe', $company);
        $this->someoneElse();
        DB::table('shop_payments')->update(['status' => 'failed', 'reference' => null]);
        $this->get($order->path())->assertInertia(fn (Assert $page) => $page->where('providers', [self::BOTH[0]]));
        $this->post($order->path('/pay'), ['provider' => 'klarna'])->assertSessionHasErrors(['form' => self::REFUSED]);
        $this->assertSame(1, $order->payments()->count());

        // Sent later.
        DB::table('shop_variants')->where('sku', 'COAT-M')->update(['stock' => 0, 'when_sold_out' => 'preorder', 'available_on' => now()->addMonth()->toDateString()]);
        $this->refuse(isShown: false);
        DB::table('shop_variants')->where('sku', 'COAT-M')->update(['stock' => 9, 'when_sold_out' => 'stop', 'available_on' => null]);

        // Off at Stripe, here, or nobody chose yet.
        $this->isOn = false;
        Cache::flush();
        $this->refuse(isShown: false);
        $this->isOn = true;
        Cache::flush();
        $this->choose('no');
        $this->refuse(isShown: false);
        $this->choose(null);
        $this->refuse(isShown: false);

        // And without Stripe it is no choice at all.
        Integration::query()->delete();
        self::connect();
        $this->someoneElse();
        $this->add('COAT-M');
        $this->post('/shop/checkout', $this->form(['provider' => 'klarna']))->assertSessionHasErrors('provider');
        $this->assertSame(1, Order::query()->count());
    }

    public function test_a_connection_of_before_leaves_it_to_stripe(): void
    {
        $this->choose(null);
        // Also for a company: nothing changes until somebody chooses.
        $this->buy('stripe', ['shipping' => [...self::ADDRESS, 'company' => 'Rossi srl']]);
        $this->assertSame(['mode', 'line_items', 'client_reference_id', 'metadata', 'payment_intent_data', 'customer_email', 'expires_at', 'success_url', 'cancel_url', 'locale', 'adaptive_pricing'], array_keys($this->asked[0]->data()));
    }

    public function test_an_order_is_paid_once_and_a_refund_that_is_refused_says_so(): void
    {
        $order = $this->buy('klarna');
        $payment = $order->payments->sole();
        $this->session = ['status' => 'open', 'payment_status' => 'unpaid', 'amount_total' => $order->total, 'currency' => 'eur', 'livemode' => true, 'metadata' => ['payment' => $payment->id], 'payment_intent' => ['id' => 'pi_1', 'status' => 'requires_payment_method']];
        // Klarna said no, and the pieces wait while the buyer goes back and takes a card.
        Payments::settle($payment);
        $this->assertSame([PaymentStatus::Open, OrderStatus::Pending], [$payment->status, $order->refresh()->status]);

        $this->session = ['status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => ['id' => 'pi_1', 'status' => 'succeeded']] + $this->session;
        $this->says($payment->id);
        $this->says($payment->id);
        $this->assertSame([OrderStatus::Paid, 1001], [$order->refresh()->status, $order->number]);
        $this->assertSame(['placed', 'paid'], $order->history()->pluck('what')->all());
        $this->assertSame(1, $order->mails()->where('kind', 'confirmation')->count());

        $this->get($order->path())->assertInertia(fn (Assert $page) => $page->where('order.paidWith', 'Klarna, through Stripe'));
        Mail::sendAll();
        $transport = Mailer::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertStringContainsString('Paid with: Klarna, through Stripe', $transport->messages()->map(fn (SentMessage $message): string => $message->toString())->implode("\n"));
        $this->actingAs(User::factory()->admin()->create())->get("/admin/shop/orders/$order->id")->assertInertia(fn (Assert $page) => $page->where('payments.0.title', 'Klarna, through Stripe'));

        $refund = Refunds::make($order, 0, [], 0, 1000, 'agreement', null);
        $this->assertSame([RefundStatus::Failed, 'Stripe refused it, with the status 400: invalid_request_error, charge_disputed.'], [$refund->status, $refund->error]);
        $this->assertSame([0, OrderStatus::Paid], [$order->refresh()->refunded_total, $order->status]);
    }

    public function test_who_finishes_at_klarna_after_the_page_ended_has_paid(): void
    {
        foreach (['requires_action' => true, 'requires_payment_method' => false] as $intent => $isAskedAgain) {
            $order = $this->buy('klarna');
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
        $order = $this->buy('klarna');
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
     * @param  array<string, mixed>  $values
     */
    private function buy(string $choice, array $values = []): Order
    {
        $this->someoneElse();
        $this->add('COAT-M')->assertSessionHasNoErrors();
        $chosen = ['country' => $values['country'] ?? 'IT', 'way' => $values['way'] ?? $this->courier->id];
        $isChoice = isset(Integration::query()->sole()->settings->klarna);
        $this->get('/shop/checkout?'.http_build_query($chosen))->assertInertia(fn (Assert $page) => $page->where('providers', $isChoice ? self::BOTH : [self::BOTH[0]]));
        $this->post('/shop/checkout', $this->form(['provider' => $choice, ...$values]))->assertSessionHasNoErrors()->assertRedirect(self::PAGE);

        if ($isChoice) {
            $this->assertPage($choice === 'klarna');
        }

        return Order::query()->latest('id')->firstOrFail();
    }

    /**
     * Ask for Klarna where it may not pay: it writes nothing and asks for no page.
     *
     * @param  array<string, mixed>  $values
     * @param  bool  $isShown  whether the page has the choice, because it does not know yet what is typed
     */
    private function refuse(array $values = [], bool $isShown = true): void
    {
        [$orders, $asked] = [Order::query()->count(), count($this->asked)];
        $this->someoneElse();
        $this->add('COAT-M')->assertSessionHasNoErrors();
        $this->get('/shop/checkout?country=IT')->assertInertia(fn (Assert $page) => $page->where('providers', $isShown ? self::BOTH : [self::BOTH[0]]));
        $this->post('/shop/checkout', $this->form(['provider' => 'klarna', ...$values]))->assertSessionHasErrors(['provider' => self::REFUSED]);
        $this->assertSame([$orders, $asked], [Order::query()->count(), count($this->asked)]);
    }

    private function assertPage(bool $isKlarna): void
    {
        $data = array_last($this->asked)?->data() ?? [];
        $this->assertSame($isKlarna ? [['klarna'], null] : [null, ['klarna']], [$data['allowed_payment_method_types'] ?? null, $data['excluded_payment_method_types'] ?? null]);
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
