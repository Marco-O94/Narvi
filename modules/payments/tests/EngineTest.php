<?php

namespace Narvi\Payments\Tests;

use App\Integrations;
use App\Models\Integration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Modules\Modules;
use Narvi\Payments\Capabilities;
use Narvi\Payments\PaymentChanged;
use Narvi\Payments\PaymentMessage;
use Narvi\Payments\PaymentNews;
use Narvi\Payments\Payments;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\Providers;
use Narvi\Payments\Refunds;
use Narvi\Payments\RefundStatus;
use Narvi\Payments\SeenRefund;
use Narvi\Payments\SeenStatus;
use RuntimeException;
use Tests\TestCase;

require_once __DIR__.'/PretendProvider.php';
require_once __DIR__.'/Sale.php';

/**
 * The payments that modules share, for a module that is not the shop, while the shop is off.
 */
class EngineTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{PaymentNews, PaymentStatus|null, bool}> */
    private array $heard = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://example.com']);
        Sale::tables();
        PretendProvider::reset();
        [SalePayment::$atOnce, SalePayment::$klarna] = [false, null];
        app(Providers::class)->serve('demo', SalePayment::class);
        app(Providers::class)->add('pretend', PretendProvider::class);
        Integration::query()->create(['name' => 'shop/pretend', 'settings' => (object) ['environment' => 'live'], 'connected_at' => now()]);
        Event::listen(function (PaymentChanged $event): void {
            $this->assertInstanceOf(Sale::class, $event->payable);
            $this->heard[] = [$event->news, $event->was, $event->isFirst];
        });
    }

    public function test_the_models_take_from_the_shared_ones_what_protects_them(): void
    {
        $payment = Sale::paying();
        $this->assertSame('https://pay.example.com/'.$payment->id, $payment->url);
        $this->assertArrayNotHasKey('url', $payment->toArray());
        $this->assertStringNotContainsString('pay.example.com', (string) json_encode($payment->newQuery()->toBase()->get()));
        $this->assertSame(PaymentStatus::Open, $payment->status);
    }

    public function test_each_news_of_a_payment_is_said_once(): void
    {
        foreach ([
            [[SeenStatus::Open], []],
            [[SeenStatus::Processing, SeenStatus::Paid], [[PaymentNews::Processing, PaymentStatus::Open], [PaymentNews::Paid, PaymentStatus::Processing]]],
            [[SeenStatus::Processing, SeenStatus::Failed], [[PaymentNews::Processing, PaymentStatus::Open], [PaymentNews::Failed, PaymentStatus::Processing]]],
            // Money that comes after the page ended.
            [[SeenStatus::Expired, SeenStatus::Paid], [[PaymentNews::Cancelled, PaymentStatus::Open], [PaymentNews::Paid, PaymentStatus::Expired]]],
            // Nothing changes it after it was paid.
            [[SeenStatus::Paid, SeenStatus::Failed], [[PaymentNews::Paid, PaymentStatus::Open]]],
        ] as [$says, $expected]) {
            $this->heard = [];
            $payment = Sale::paying();

            foreach ($says as PretendProvider::$status) {
                Payments::settle($payment);
                Payments::settle(SalePayment::query()->findOrFail($payment->id));
            }

            $this->assertSame($expected, array_map(fn (array $one): array => [$one[0], $one[1]], $this->heard));
        }

        [$this->heard, $payment] = [[], Sale::paying()];
        [PretendProvider::$status, PretendProvider::$amount] = [SeenStatus::Paid, 9999];
        Payments::settle($payment);
        PretendProvider::$amount = null;
        Payments::settle($payment);
        $this->assertSame([[PaymentNews::Review, PaymentStatus::Open, true]], $this->heard);
        $this->assertSame([PaymentStatus::Review, 9999], [$payment->status, $payment->received]);
    }

    public function test_each_news_of_a_refund_is_said_once(): void
    {
        $payment = $this->paid();
        $refund = Refunds::send($payment->giveBack(2500));
        $this->assertSame([RefundStatus::Done, "refund-$refund->id"], [$refund->status, $refund->reference]);
        $says = fn (RefundStatus $status) => PretendProvider::$refund = new SeenRefund("refund-$refund->id", $status, 2500);

        $says(RefundStatus::Done);
        Refunds::settle($payment, "refund-$refund->id");
        $says(RefundStatus::Pending);
        Refunds::settle($payment, "refund-$refund->id");
        $this->assertSame([[PaymentNews::Refunded, null, true]], $this->heard);

        // The bank returns it, and then it arrives after all.
        $says(RefundStatus::Failed);
        Refunds::settle($payment, "refund-$refund->id");
        Refunds::settle($payment, "refund-$refund->id");
        $says(RefundStatus::Done);
        Refunds::settle($payment, "refund-$refund->id");
        $this->assertSame([[PaymentNews::Refunded, null, true], [PaymentNews::RefundFailed, null, false], [PaymentNews::Refunded, null, false]], $this->heard);

        // One that somebody made on the site of the provider.
        PretendProvider::$refund = new SeenRefund('outside-1', RefundStatus::Done, 100);
        Refunds::settle($payment, 'outside-1');
        Refunds::settle($payment, 'outside-1');
        $found = $payment->refunds()->where('reference', 'outside-1')->sole();
        $this->assertSame([RefundStatus::Done, 'outside', true], [$found->status, $found->reason, $found->is_outside]);

        // And one that a person wrote down as given back in another way.
        Refunds::done($written = $payment->giveBack(300));
        $this->assertSame([RefundStatus::Done, null], [$written->status, $written->check_at]);
        $this->assertCount(5, $this->heard);
    }

    public function test_a_provider_that_does_not_answer_for_a_day_is_news(): void
    {
        $payment = $this->paid();
        PretendProvider::$isDown = true;
        $refund = Refunds::send($payment->giveBack(100));
        $open = SalePayment::query()->findOrFail(Payments::add(Sale::query()->findOrFail($payment->sale_id)->payments(), 'pretend', false, 10000, 'EUR')->id);
        $open->update(['status' => PaymentStatus::Open, 'reference' => 'ref-2']);
        $this->travel(6)->minutes();
        Payments::checkAll(SalePayment::class);
        Refunds::checkAll(SalePayment::class);
        $this->assertSame([], $this->heard);
        $this->assertSame(['It did not answer.', 'It did not answer.', RefundStatus::Created], [$open->refresh()->error, $refund->refresh()->error, $refund->status]);

        $this->travel(25)->hours();
        Payments::checkAll(SalePayment::class);
        Refunds::checkAll(SalePayment::class);
        $this->assertSame([[PaymentNews::Unreachable, null, true], [PaymentNews::Unreachable, null, true]], $this->heard);
    }

    public function test_a_listener_that_throws_undoes_the_payment_and_the_message_comes_again(): void
    {
        $payment = Sale::paying();
        PretendProvider::$status = SeenStatus::Paid;
        $wrong = $payment->id;
        Event::listen(function (PaymentChanged $event) use (&$wrong): void {
            $event->payment->id === $wrong && throw new RuntimeException('It cannot be written.');
        });
        Exceptions::fake();
        $says = fn () => $this->postJson('/shop/payments/pretend/messages', ['id' => 'evt_1', 'payment' => $payment->id]);
        $says()->assertStatus(503);
        $this->assertSame([PaymentStatus::Open, null], [$payment->refresh()->status, $payment->received]);
        $this->assertNull(PaymentMessage::query()->sole()->handled_at);

        $wrong = 'none';
        $says()->assertOk();
        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
        Exceptions::assertReportedCount(1);
    }

    public function test_one_that_goes_wrong_stops_no_other(): void
    {
        $payments = [Sale::paying(), Sale::paying(), Sale::paying()];
        $wrong = $payments[1]->id;
        Event::listen(function (PaymentChanged $event) use (&$wrong): void {
            in_array($wrong, [$event->payment->id, $event->refund?->id], true) && throw new RuntimeException('It cannot be written.');
        });
        Exceptions::fake();
        // Late enough that the news "unreachable" of it goes wrong too, outside the part that expects it.
        $this->travel(25)->hours();
        PretendProvider::$status = SeenStatus::Paid;
        Payments::checkAll(SalePayment::class);
        $this->assertSame([PaymentStatus::Paid, PaymentStatus::Open, PaymentStatus::Paid], array_map(fn (SalePayment $payment): PaymentStatus => $payment->refresh()->status, $payments));

        $wrong = 'none';
        Payments::checkAll(SalePayment::class);
        $this->assertSame(PaymentStatus::Paid, $payments[1]->refresh()->status);

        $refunds = array_map(fn (SalePayment $payment): SaleRefund => $payment->giveBack(100), $payments);
        $wrong = $refunds[1]->id;
        $this->travel(21)->hours();
        Refunds::checkAll(SalePayment::class);
        $this->assertSame([RefundStatus::Failed, RefundStatus::Created, RefundStatus::Failed], array_map(fn (SaleRefund $refund): RefundStatus => $refund->refresh()->status, $refunds));
    }

    public function test_money_is_taken_only_for_what_can_be_kept_and_for_the_newest(): void
    {
        PretendProvider::$status = SeenStatus::Approved;
        $gone = Sale::paying(keeps: false);
        Payments::settle($gone);
        $first = Sale::paying();
        $this->travel(1)->seconds();
        $second = Payments::start(Payments::add(Sale::query()->findOrFail($first->sale_id)->payments(), 'pretend', false, 10000, 'EUR'));
        Payments::settle($first);
        // While it is given up.
        Payments::settle($second, mayCapture: false);
        $this->assertNotContains('capture', PretendProvider::$calls);
        $this->assertSame([PaymentStatus::Expired, PaymentStatus::Expired, PaymentStatus::Open], [$gone->status, $first->status, $second->status]);

        Payments::settle($second);
        $this->assertContains('capture', PretendProvider::$calls);
        $this->assertSame(PaymentStatus::Paid, $second->status);
    }

    public function test_what_a_provider_cannot_do_is_not_asked_of_it(): void
    {
        $can = fn (bool ...$can): Capabilities => new Capabilities(...[...['hostedPage' => true, 'takesByItself' => false, 'holdsForLater' => false, 'closesPage' => true, 'refunds' => true, 'refundsInPart' => true, 'canBeSlow' => false, 'canRefuseSlow' => false], ...$can]);

        SalePayment::$atOnce = true;
        PretendProvider::$can = $can(canBeSlow: true);
        $slow = Sale::paying();
        $this->assertSame([PaymentStatus::Failed, 'With this payment service the money can take days, and here it must come at once.', []], [$slow->status, $slow->error, PretendProvider::$calls]);
        PretendProvider::$can = $can(canBeSlow: true, canRefuseSlow: true);
        $this->assertSame(PaymentStatus::Open, Sale::paying()->status);

        $payment = $this->paid();
        Refunds::refuseUnlessPossible($payment, 100);
        $refused = function (Capabilities $can, int $amount) use ($payment): string {
            PretendProvider::$can = $can;

            try {
                Refunds::refuseUnlessPossible($payment, $amount);
            } catch (ValidationException $refusal) {
                return $refusal->errors()['refund'][0];
            }

            return '';
        };
        $this->assertStringContainsString('gives no money back', $refused($can(refunds: false), 10000));
        $this->assertStringContainsString('only the whole amount', $refused($can(refundsInPart: false), 100));
        $this->assertSame('', $refused($can(refundsInPart: false), 10000));

        PretendProvider::$can = $can(takesByItself: true);
        $payment = Sale::paying();
        PretendProvider::$status = SeenStatus::Approved;
        $this->expectException(LogicException::class);
        Payments::settle($payment);
    }

    public function test_stripe_leaves_out_what_is_not_wanted_and_shows_our_words(): void
    {
        Integration::query()->create(['name' => 'shop/stripe', 'settings' => (object) [], 'secrets' => ['key' => 'sk_live_1', 'webhookSecret' => 'whsec_1'], 'connected_at' => now()]);
        $asked = [];
        Http::fake(function (Request $request) use (&$asked): mixed {
            $asked[] = $request->data();

            return Http::response(['id' => 'cs_'.count($asked), 'url' => 'https://checkout.stripe.com/x']);
        });

        foreach ([[false, null], [false, true], [false, false], [true, null], [true, false]] as [SalePayment::$atOnce, SalePayment::$klarna]) {
            $this->assertSame(PaymentStatus::Open, Sale::paying('stripe')->status);
        }

        $left = array_map(fn (array $data): ?array => $data['excluded_payment_method_types'] ?? null, $asked);
        $this->assertSame([null, ['klarna'], ['klarna']], array_slice($left, 0, 3));
        $this->assertContains('sepa_debit', $left[3]);
        $this->assertNotContains('klarna', $left[3]);
        $this->assertSame(['klarna', ...$left[3]], $left[4]);
        $this->assertSame(['A place', 'anna@example.com', 'https://example.com/sale/return', 'https://example.com/sale', 'it'], [$asked[0]['line_items'][0]['price_data']['product_data']['name'], $asked[0]['customer_email'], $asked[0]['success_url'], $asked[0]['cancel_url'], $asked[0]['locale']]);
        $this->assertSame(['Stripe, con carta', 'Stripe, by card'], [app(Providers::class)->of('stripe')?->label('it-CH'), app(Providers::class)->of('stripe')?->label('de')]);
    }

    public function test_messages_are_heard_while_the_shop_is_off(): void
    {
        $this->assertContains('shop', app(Modules::class)->off);
        $payment = Sale::paying();
        PretendProvider::$status = SeenStatus::Paid;
        $says = fn (string $id, array $about) => $this->postJson('/shop/payments/pretend/messages', ['id' => $id, ...$about])->assertOk();

        // Of a module that is off, or of another site with the same account.
        $says('evt_0', ['payment' => '019b4f00-0000-7000-8000-000000000001']);
        $this->assertNotNull(PaymentMessage::query()->sole()->handled_at);

        // Its module was off when it came first, and the owner sends it again.
        $late = Sale::paying();
        $says('evt_late', ['payment' => '019b4f00-0000-7000-8000-000000000002']);
        $says('evt_late', ['payment' => $late->id]);
        $this->assertSame(PaymentStatus::Paid, $late->refresh()->status);
        $this->heard = [];

        $says('evt_1', ['payment' => $payment->id]);
        $says('evt_1', ['payment' => $payment->id]);
        PretendProvider::$refund = new SeenRefund('outside-1', RefundStatus::Done, 100);
        $says('evt_2', ['payment' => $payment->id, 'refund' => 'outside-1']);
        $says('evt_3', ['payment' => $payment->id, 'dispute' => true]);
        $says('evt_3', ['payment' => $payment->id, 'dispute' => true]);
        $this->assertSame([PaymentNews::Paid, PaymentNews::Refunded, PaymentNews::Disputed], array_column($this->heard, 0));

        $this->travel(89)->days();
        PaymentMessage::tidy();
        $this->assertDatabaseCount('shop_payment_messages', 5);
        $this->travel(2)->days();
        PaymentMessage::tidy();
        $this->assertDatabaseCount('shop_payment_messages', 0);
    }

    public function test_the_services_are_connected_while_the_shop_is_off_and_it_stays_off(): void
    {
        $modules = app(Modules::class);
        // Only the first module that takes money adds them.
        app(Providers::class)->serve('demo', SalePayment::class);
        app(Providers::class)->serve('other', SalePayment::class);
        $this->assertSame(['shop' => ['stripe', 'paypal']], array_map(array_keys(...), $modules->integrations));
        $this->assertSame(['PayPal', 'Stripe'], array_column(app(Integrations::class)->all(), 'title'));
        $this->assertContains('shop', $modules->off);
        $this->assertNull($modules->composites()['shop']);
        $this->app->forgetInstance(BlockRegistry::class);
        $this->assertSame([], array_filter(array_keys(app(BlockRegistry::class)->blocks), fn (string $type): bool => str_starts_with($type, 'shop/')));
        $this->assertFalse(array_column($modules->all(), 'on', 'name')['shop']);

        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => now()->getTimestamp()]);
        $this->get(route('admin.integrations.index'))->assertOk()->assertSee('https:\/\/example.com\/shop\/payments\/stripe\/messages', false);
        $this->get(route('admin.marketplace.index'))->assertInertia(fn (Assert $page) => $page->where('modules', fn (Collection $modules): bool => $modules->firstWhere('name', 'shop')['on'] === false));

        // It turns the shop on for this process, which then says that it takes money too.
        Artisan::call('narvi:modules', ['--json' => true]);
        $this->assertSame([], json_decode(Artisan::output(), true)['problems']);
    }

    private function paid(): SalePayment
    {
        $payment = Sale::paying();
        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($payment);
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->heard = [];

        return $payment;
    }
}
