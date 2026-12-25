<?php

namespace Narvi\Payments\Tests;

use App\Models\Integration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Narvi\Payments\Klarna;
use Narvi\Payments\Payments;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\Providers;
use Narvi\Payments\Stripe;
use Tests\TestCase;

require_once __DIR__.'/Sale.php';

/**
 * Klarna on the page of Stripe, with answers in the form of the documentation of Stripe. No test reaches it.
 */
class KlarnaTest extends TestCase
{
    use RefreshDatabase;

    /** @var int|array<string, mixed>|null what Stripe says of the means of payment: a status, or the values of Klarna. Null when it does not answer */
    private int|array|null $says = ['available' => true, 'display_preference' => ['value' => 'on']];

    /** @var int|string|null what paid it, as Stripe says of the charge: a status when it refuses, null when it does not answer */
    private int|string|null $charge = 'card';

    /** @var array<string, mixed> the page of Stripe */
    private array $session = [];

    /** @var list<Request> */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();
        Sale::tables();
        [SalePayment::$atOnce, SalePayment::$klarna] = [false, null];
        app(Providers::class)->serve('demo', SalePayment::class);
        Http::preventStrayRequests();
        Http::fake(function (Request $request): mixed {
            $this->asked[] = $request;

            return match (true) {
                str_contains($request->url(), '/charges/') => match (true) {
                    $this->charge === null => throw new ConnectionException('sk_live_1'),
                    is_int($this->charge) => Http::response(['error' => ['type' => 'invalid_request_error']], $this->charge),
                    default => Http::response(['id' => 'ch_1', 'payment_method_details' => ['type' => $this->charge]]),
                },
                ! str_contains($request->url(), 'payment_method_configurations') => Http::response($this->session + ['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/x', 'data' => []]),
                $this->says === null => throw new ConnectionException('sk_live_1'),
                is_int($this->says) => Http::response(['error' => ['type' => 'invalid_request_error']], $this->says),
                default => Http::response(['data' => [
                    ['is_default' => true, 'active' => true, 'application' => 'ca_1', 'klarna' => ['available' => false, 'display_preference' => ['value' => 'off']]],
                    ['is_default' => false, 'active' => true, 'klarna' => ['available' => false, 'display_preference' => ['value' => 'off']]],
                    ['is_default' => true, 'active' => true, 'application' => null, 'klarna' => $this->says],
                ]]),
            };
        });
    }

    public function test_it_is_offered_only_for_what_it_may_pay(): void
    {
        $this->assertNull(Klarna::offers(null, true, 'EUR', 'IT'));
        // As 0.2.0 left it: nobody chose, and nothing is asked.
        $this->assertNull(Klarna::offers($this->connect(null), true, 'EUR', 'IT'));
        $this->assertFalse(Klarna::offers($this->connect('no'), true, 'EUR', 'IT'));
        $this->assertSame([], $this->asked);
        $stripe = $this->connect('yes');

        foreach ([
            [true, 'EUR', 'IT', true], [true, 'EUR', null, true], [true, 'CHF', 'CH', true], [true, 'SEK', 'SE', true],
            // Not what it may pay.
            [false, 'EUR', 'IT', false],
            // It serves buyers there, but in another currency.
            [true, 'EUR', 'CH', false], [true, 'GBP', 'IT', false],
            // No buyers there.
            [true, 'EUR', 'HR', false],
            [true, 'JPY', null, false], [true, 'HUF', 'HU', false],
        ] as [$fits, $currency, $country, $expected]) {
            $this->assertSame($expected, Klarna::offers($stripe, $fits, $currency, $country), "$currency $country");
        }
    }

    public function test_what_stripe_says_of_it_is_asked_once_an_hour_and_breaks_no_connection(): void
    {
        foreach ([
            ['on', ['available' => true, 'display_preference' => ['value' => 'on']], true, 'Klarna is on in the Dashboard.'],
            ['off', ['available' => false, 'display_preference' => ['value' => 'off']], false, 'Klarna is off in the Dashboard.'],
            ['off', ['available' => false, 'display_preference' => ['value' => 'on']], false, 'not available for this account'],
            // Not known is not off.
            ['unknown', 401, true, 'may not read it'], ['unknown', 403, true, 'may not read it'], ['unknown', 500, true, 'may not read it'], ['unknown', null, true, 'may not read it'], ['unknown', [], true, 'may not read it'],
        ] as [$state, $this->says, $offers, $text]) {
            Cache::flush();
            $before = count($this->asked);
            $stripe = $this->connect('yes');
            $this->assertSame([$state, $state, $offers], [Klarna::state($stripe), Klarna::state($stripe), Klarna::offers($stripe, true, 'EUR', 'IT')]);
            $this->assertCount($before + 1, $this->asked);
            $this->assertSame(['Bearer sk_live_1'], array_last($this->asked)?->header('Authorization'));
            $this->assertNull($stripe->refresh()->failed_at);

            $test = (new Stripe)->sendTest($stripe);
            $this->assertTrue($test['ok']);
            $this->assertStringContainsString($text, $test['received']);
            $this->assertSame($test['received'], $stripe->plain($test['received']), 'The panel cuts it.');
            $this->assertNull($stripe->refresh()->failed_at);
        }

        // The test of the panel asks anew, so an owner who just turned it on need not wait.
        $this->says = ['available' => true, 'display_preference' => ['value' => 'on']];
        (new Stripe)->sendTest($stripe);
        $this->assertSame('on', Klarna::state($stripe));

        $this->says = ['available' => false, 'display_preference' => ['value' => 'off']];
        $this->assertSame('on', Klarna::state($stripe));
        $this->travel(61)->minutes();
        $this->assertSame('off', Klarna::state($stripe));

        $this->assertStringNotContainsString('Klarna', (new Stripe)->sendTest($this->connect('no'))['received']);
    }

    public function test_the_page_takes_klarna_alone_or_everything_else(): void
    {
        $this->connect('yes');

        foreach ([
            // As 0.2.0 asked: nobody chose, and the Dashboard decides.
            ['stripe', null, null, null],
            ['stripe', true, null, ['klarna']],
            ['stripe', false, null, ['klarna']],
            ['klarna', true, ['klarna'], null],
        ] as [$choice, SalePayment::$klarna, $only, $without]) {
            foreach ([false, true] as SalePayment::$atOnce) {
                $payment = Sale::paying($choice);
                $this->assertSame([PaymentStatus::Open, 'stripe', $choice === 'klarna' ? 'klarna' : null], [$payment->status, $payment->provider, $payment->method]);
                $data = array_last($this->asked)?->data() ?? [];
                $this->assertSame('payment', $data['mode']);
                $this->assertSame($only, $data['allowed_payment_method_types'] ?? null);
                $left = $data['excluded_payment_method_types'] ?? null;
                $this->assertSame($without ?? [], array_values(array_intersect($left ?? [], ['klarna'])));
                // Klarna inside of Link is only for buyers in the United States, who pay in US dollars.
                $this->assertArrayNotHasKey('wallet_options', $data);
                // What takes days is left out too, but where Klarna is alone.
                $this->assertSame(SalePayment::$atOnce && $only === null, in_array('sepa_debit', $left ?? [], true));
                $this->assertArrayNotHasKey('payment_method_types', $data);
            }
        }
    }

    public function test_link_is_hidden_only_from_who_may_not_use_klarna_and_could_find_it_there(): void
    {
        $this->connect('yes');

        foreach ([['USD', false, ['link' => ['display' => 'never']]], ['USD', true, null], ['USD', null, null], ['EUR', false, null], ['GBP', false, null]] as [$currency, SalePayment::$klarna, $expected]) {
            Sale::paying('stripe', currency: $currency);
            $this->assertSame($expected, (array_last($this->asked)?->data() ?? [])['wallet_options'] ?? null, "$currency ".json_encode(SalePayment::$klarna));
        }
    }

    public function test_klarna_that_may_not_pay_it_asks_for_no_page(): void
    {
        $this->connect('yes');

        foreach ([null, false] as SalePayment::$klarna) {
            $payment = Sale::paying('klarna');
            $this->assertSame([PaymentStatus::Failed, 'Klarna cannot pay this.', null], [$payment->status, $payment->error, $payment->url]);
        }

        $this->assertSame([], $this->asked);
    }

    public function test_a_page_on_which_stripe_left_no_klarna_is_closed_and_nobody_is_sent_there(): void
    {
        $this->connect('yes');
        SalePayment::$klarna = true;

        foreach ([[[], PaymentStatus::Failed], [['card'], PaymentStatus::Failed], [['klarna'], PaymentStatus::Open]] as [$left, $status]) {
            $this->session = ['payment_method_types' => $left];
            $this->asked = [];
            $payment = Sale::paying('klarna');
            $this->assertSame([$status, $status === PaymentStatus::Open], [$payment->status, $payment->url !== null]);
            $closed = array_filter($this->asked, fn (Request $request): bool => str_ends_with($request->url(), '/checkout/sessions/cs_1/expire'));
            $this->assertCount($status === PaymentStatus::Open ? 0 : 1, $closed);
        }

        // Beside a card it says nothing.
        $this->session = ['payment_method_types' => ['card']];
        $this->assertSame(PaymentStatus::Open, Sale::paying('stripe')->status);
    }

    public function test_what_it_was_paid_with_is_what_stripe_says(): void
    {
        $this->connect('yes');
        SalePayment::$klarna = true;
        $words = fn (SalePayment $payment): string => app(Providers::class)->paidWith($payment->provider, 'en', $payment->method);

        foreach ([
            ['klarna', 'klarna', 'klarna', 'Klarna, through Stripe'],
            ['stripe', 'card', 'card', 'Stripe, by card'],
            ['stripe', 'sepa_debit', 'sepa_debit', 'Stripe (Sepa Debit)'],
            // The key may not read it, or no answer comes: the money is there all the same.
            ['stripe', 403, null, 'Stripe'], ['stripe', null, null, 'Stripe'], ['stripe', '<b>', null, 'Stripe'],
            ['klarna', 403, 'klarna', 'Klarna, through Stripe'],
        ] as [$choice, $this->charge, $method, $text]) {
            $this->session = [];
            $payment = Sale::paying($choice);
            $this->session = [
                'status' => 'complete', 'payment_status' => 'paid', 'amount_total' => 10000, 'currency' => 'eur', 'livemode' => true, 'metadata' => ['payment' => $payment->id],
                'payment_intent' => ['id' => 'pi_1', 'status' => 'succeeded', 'latest_charge' => 'ch_1'],
            ];
            Payments::settle($payment);
            $this->assertSame([PaymentStatus::Paid, $method, $text], [$payment->status, $payment->method, $words($payment)]);
            $this->assertNull(Integration::query()->sole()->failed_at);
        }
    }

    public function test_what_happens_at_klarna_and_what_our_page_says_of_it(): void
    {
        $this->connect('yes');

        foreach ([
            // Klarna refused, and one can still pay by card there.
            ['open', 'unpaid', 'requires_payment_method', PaymentStatus::Open],
            ['open', 'unpaid', 'requires_action', PaymentStatus::Open],
            ['expired', 'unpaid', 'requires_payment_method', PaymentStatus::Expired],
            ['expired', 'unpaid', 'canceled', PaymentStatus::Expired],
            // Agreed after our page ended: the money is there.
            ['expired', 'unpaid', 'succeeded', PaymentStatus::Paid],
            ['complete', 'paid', 'succeeded', PaymentStatus::Paid],
        ] as [$status, $paid, $intent, $expected]) {
            $this->session = [];
            $payment = Sale::paying('stripe');
            $this->session = [
                'status' => $status, 'payment_status' => $paid, 'amount_total' => 10000, 'currency' => 'eur', 'livemode' => true, 'metadata' => ['payment' => $payment->id],
                'payment_intent' => ['id' => 'pi_1', 'status' => $intent],
            ];
            Payments::settle($payment);
            $this->assertSame($expected, $payment->status, "$status $intent");
        }
    }

    public function test_who_connects_stripe_chooses_and_the_words_follow(): void
    {
        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => now()->getTimestamp()]);
        $save = fn (array $settings) => $this->putJson('/admin/integrations/shop/stripe', ['settings' => (object) $settings, 'secrets' => [], 'confirmed' => true]);
        $stripe = $this->connect(null);
        $save([])->assertInvalid('settings');
        $save(['klarna' => 'maybe'])->assertInvalid('settings/klarna');
        $save(['klarna' => 'yes'])->assertRedirect();
        $this->assertSame('yes', $stripe->refresh()->settings->klarna);

        $providers = app(Providers::class);
        $this->assertSame(['Stripe, by card', 'Stripe, con carta', 'Klarna, through Stripe', 'Klarna, tramite Stripe'], [$providers->label('stripe', 'en'), $providers->label('stripe', 'it-CH'), $providers->label('klarna', 'en'), $providers->label('klarna', 'it-CH')]);
        $this->assertSame(['PayPal', 'gone'], [$providers->label('paypal', 'en'), $providers->label('gone', 'en')]);
        // Beside the card, and only with Stripe.
        $names = fn (array $connected, bool $klarna): array => array_column($providers->choices(array_fill_keys($connected, $stripe), 'en', $klarna), 'name');
        $this->assertSame([['paypal', 'stripe', 'klarna'], ['paypal', 'stripe'], ['paypal'], []], [$names(['paypal', 'stripe'], true), $names(['paypal', 'stripe'], false), $names(['paypal'], true), $names([], true)]);
        // Nobody knows which of them it was.
        $this->assertSame(['Stripe', 'PayPal'], [$providers->paidWith('stripe', 'it'), $providers->paidWith('paypal', 'it')]);
    }

    private function connect(?string $klarna): Integration
    {
        return Integration::query()->updateOrCreate(['name' => 'shop/stripe'], ['settings' => (object) array_filter(['klarna' => $klarna]), 'secrets' => ['key' => 'sk_live_1', 'webhookSecret' => 'whsec_1'], 'connected_at' => now()]);
    }
}
