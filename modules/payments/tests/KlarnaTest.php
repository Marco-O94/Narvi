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

    public function test_the_page_leaves_it_out_and_never_names_what_it_may_show(): void
    {
        $this->connect('yes');

        foreach ([[null, null], [true, null], [false, ['klarna']]] as [SalePayment::$klarna, $without]) {
            Sale::paying('stripe');
            $data = array_last($this->asked)?->data() ?? [];
            $this->assertSame('payment', $data['mode']);
            $this->assertSame($without, $data['excluded_payment_method_types'] ?? null);
            $this->assertArrayNotHasKey('payment_method_types', $data);
            $this->assertArrayNotHasKey('allowed_payment_method_types', $data);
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
        $this->assertSame(['Stripe, by card', 'Stripe, by card or Klarna', 'Stripe, con carta o Klarna'], [$providers->label('stripe', 'en'), $providers->label('stripe', 'en', true), $providers->label('stripe', 'it-CH', true)]);
        $this->assertSame(['PayPal', 'gone'], [$providers->label('paypal', 'en', true), $providers->label('gone', 'en')]);
        // Nobody knows which of them it was.
        $this->assertSame(['Stripe', 'PayPal'], [$providers->paidWith('stripe', 'it'), $providers->paidWith('paypal', 'it')]);
    }

    private function connect(?string $klarna): Integration
    {
        return Integration::query()->updateOrCreate(['name' => 'shop/stripe'], ['settings' => (object) array_filter(['klarna' => $klarna]), 'secrets' => ['key' => 'sk_live_1', 'webhookSecret' => 'whsec_1'], 'connected_at' => now()]);
    }
}
