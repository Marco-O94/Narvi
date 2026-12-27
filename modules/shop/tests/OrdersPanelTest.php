<?php

namespace Narvi\Shop\Tests;

use App\Models\User;
use App\ModuleSwitch;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Modules\Modules;
use Narvi\Payments\Money;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\RefundStatus;
use Narvi\Payments\SeenStatus;
use Narvi\Payments\Tests\PretendProvider;
use Narvi\Shop\CheckFeeds;
use Narvi\Shop\Feed;
use Narvi\Shop\GoogleChannel;
use Narvi\Shop\Mails\Mail;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Orders\Tidy;
use Narvi\Shop\Payments\Payment;
use Narvi\Shop\Payments\Payments;
use Narvi\Shop\Payments\Refund;
use Narvi\Shop\Product;
use Narvi\Shop\Shop;
use Narvi\Shop\StructuredData;

require_once __DIR__.'/SellingTestCase.php';

/**
 * The orders in the panel, and the money that goes back.
 */
class OrdersPanelTest extends SellingTestCase
{
    private Product $coat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->coat = self::publicCoat();
        $this->courier->update(['price' => 590]);
    }

    public function test_who_may_do_what(): void
    {
        $order = $this->paid();
        $url = "/admin/shop/orders/$order->id";
        $refund = ['seen' => 0, 'reason' => 'other', 'pieces' => [], 'shipping' => 0, 'free' => 100, 'elsewhere' => false];
        $payment = $order->payments->sole();
        $forAdministrators = ["$url/refunds" => $refund, "$url/cancel" => [], "$url/secret" => [], "$url/payments/$payment->id/ask" => [], "$url/payments/$payment->id/refund" => ['seen' => 0, 'elsewhere' => false]];

        $this->get($url)->assertRedirect('/login');
        $this->get('/admin/shop/orders')->assertRedirect('/login');

        foreach ($forAdministrators as $address => $data) {
            $this->postJson($address, $data)->assertUnauthorized();
        }

        // Whoever is approved sees the orders and sends them.
        $this->signIn(false);
        $this->withSession(['auth.password_confirmed_at' => now()->getTimestamp()]);
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('modules/shop/order')->where('order.email', 'Anna@Example.com')->where('order.addresses.shipping.name', 'Anna Rossi')
            ->where('order.addresses.shipping.country', 'Italy')->where('mayRefund', false)->missing('order.secret'))->assertDontSee($order->secret);

        foreach ($forAdministrators as $address => $data) {
            $this->postJson($address, $data)->assertForbidden();
        }

        $this->get('/admin/shop/orders/export?from=2020-01-01&to=2030-01-01')->assertForbidden();
        $this->assertSame([0, OrderStatus::Paid], [Refund::query()->count(), $order->refresh()->status]);

        // An administrator types the password first.
        $this->signIn();
        $this->withSession(['auth.password_confirmed_at' => 0]);
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('mayRefund', true)->where('isLocked', true));
        $this->post("$url/refunds", $refund)->assertRedirect(route('password.confirm'));
        $this->post("$url/cancel")->assertRedirect(route('password.confirm'));
        $this->post("$url/payments/$payment->id/refund", ['seen' => 0, 'elsewhere' => false])->assertRedirect(route('password.confirm'));
        $this->get("$url/unlock")->assertRedirect(route('password.confirm'));
        $this->assertSame(0, Refund::query()->count());
        $this->withSession(['auth.password_confirmed_at' => now()->getTimestamp()]);
        $this->get("$url/unlock")->assertRedirect($url);
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('isLocked', false));

        // The payment of another order.
        $other = $this->paid();
        $this->administrator();
        $this->post("$url/payments/{$other->payments->sole()->id}/refund", ['seen' => 0, 'elsewhere' => false])->assertNotFound();
    }

    public function test_the_list_finds_an_order_by_its_number_or_the_whole_email(): void
    {
        $this->paid();
        $sent = $this->paid(values: ['email' => 'other@example.com']);
        $this->signIn(false);
        $this->post("/admin/shop/orders/$sent->id/ship", ['carrier' => 'Poste', 'tracking' => 'https://example.org/t/1'])->assertSessionHasNoErrors();
        $this->assertSame([OrderStatus::Shipped, 'Poste'], [$sent->refresh()->status, $sent->carrier]);
        $this->post("/admin/shop/orders/$sent->id/ship")->assertSessionHasErrors('status');

        $numbers = fn (string $query): array => array_column($this->get("/admin/shop/orders$query")->assertOk()->viewData('page')['props']['orders']['data'], 'number');
        $this->assertSame([1001], $numbers(''));
        $this->assertSame([1002], $numbers('?state=sent'));
        $this->assertSame([1002, 1001], $numbers('?state=all'));
        $this->assertSame([], $numbers('?state=problem'));
        $this->assertSame(['send' => 1, 'sent' => 1, 'problem' => 0, 'all' => 2, 'test' => 0], $this->get('/admin/shop/orders')->viewData('page')['props']['counts']);
        $this->assertSame([['#1001, Anna Rossi', Money::shown($sent->total, 'EUR', 'en')]], collect(app(Modules::class)->dashboardLists['shop']['orders']['rows']())->map(fn (array $row): array => [$row['title'], $row['detail']])->all());
        $this->assertSame([1002], $numbers('?search=1002'));
        $this->assertSame([1002], $numbers('?search=OTHER@example.com'));
        $this->assertSame([], $numbers('?search=other@example'));
        $this->assertSame([], $numbers('?search=Rossi'));
        $this->assertSame([], $numbers('?search='.str_repeat('9', 40)));

        $this->post("/admin/shop/orders/$sent->id/unship")->assertSessionHasNoErrors();
        $this->assertSame([OrderStatus::Paid, 1002], [$sent->refresh()->status, $sent->number]);
    }

    public function test_two_refunds_and_one_too_many(): void
    {
        $order = $this->paid(3);
        $line = $order->lines->sole()->id;
        $url = "/admin/shop/orders/$order->id/refunds";
        $this->administrator();
        $data = ['seen' => 0, 'reason' => 'withdrawal', 'pieces' => [['line' => $line, 'quantity' => 1, 'restock' => true]], 'shipping' => 90, 'free' => null, 'elsewhere' => false];
        $this->postJson($url, $data)->assertRedirect();
        $this->assertSame([10090, null], [$order->refresh()->refunded_total, $order->problem]);
        $this->assertSame([1, 10000, 1], [$order->lines()->sole()->refunded_quantity, $order->lines()->sole()->refunded, $order->lines()->sole()->restocked]);
        $this->assertSame(['COAT-M' => 1, 'COAT-L' => 0], self::stock($this->coat));

        // A double click.
        $this->postJson($url, $data)->assertInvalid(['refund' => 'another refund']);
        // The browser says no amount: the pieces do, and never more than there are.
        $this->postJson($url, [...$data, 'seen' => 1, 'pieces' => [['line' => $line, 'quantity' => 3, 'restock' => false]]])->assertInvalid(['refund' => 'more than what is left of this order, or nothing. What is left: 205.00 EUR, 5.00 EUR of the delivery, 2 × Wool coat (COAT-M).']);
        $this->postJson($url, [...$data, 'seen' => 1, 'pieces' => [], 'shipping' => 501])->assertInvalid('refund');
        $this->postJson($url, [...$data, 'seen' => 1, 'pieces' => [], 'shipping' => 0, 'free' => 20501])->assertInvalid('refund');
        $this->postJson($url, [...$data, 'seen' => 1, 'pieces' => [], 'shipping' => -1, 'free' => 1.5])->assertInvalid(['shipping', 'free']);
        $this->postJson($url, [...$data, 'seen' => 1, 'pieces' => [], 'shipping' => 0])->assertInvalid('refund');
        $this->postJson($url, [...$data, 'seen' => 1, 'reason' => 'outside'])->assertInvalid('reason');
        $this->assertSame(1, $order->refunds()->count());

        // All that is left, given back in cash. The provider is not asked.
        PretendProvider::$calls = [];
        $this->postJson($url, [...$data, 'seen' => 1, 'reason' => 'agreement', 'pieces' => [['line' => $line, 'quantity' => 2, 'restock' => false]], 'shipping' => 500, 'elsewhere' => true])->assertRedirect();
        $this->assertNotContains('refund', PretendProvider::$calls);
        $this->assertSame([$order->total, $order->vat_total], [$order->refresh()->refunded_total, $order->refunds->sum(fn (Refund $refund): int => $refund->vat[0]['vat'])]);
        $this->assertSame(['COAT-M' => 1, 'COAT-L' => 0], self::stock($this->coat));

        // The buyer reads it.
        $this->get($order->path())->assertInertia(fn (Assert $page) => $page->where('order.refunded', '€305.90'));
    }

    public function test_an_order_that_is_not_sent_is_cancelled_with_its_money_and_its_pieces(): void
    {
        $order = $this->paid(2);
        $this->administrator();
        $line = $order->lines->sole()->id;
        $this->postJson("/admin/shop/orders/$order->id/refunds", ['seen' => 0, 'reason' => 'agreement', 'pieces' => [['line' => $line, 'quantity' => 1, 'restock' => true]], 'elsewhere' => false])->assertRedirect();
        $this->post("/admin/shop/orders/$order->id/cancel")->assertSessionHasNoErrors();
        $this->assertSame([OrderStatus::Cancelled, 20590, 2], [$order->refresh()->status, $order->refunded_total, $order->refunds()->count()]);
        $this->assertSame([10590, 590, 'cancelled'], [$order->refunds()->where('reason', 'cancelled')->sole()->amount, $order->refunds()->where('reason', 'cancelled')->sole()->shipping, 'cancelled']);
        $this->assertSame(['COAT-M' => 3, 'COAT-L' => 0], self::stock($this->coat));
        $this->post("/admin/shop/orders/$order->id/cancel")->assertSessionHasErrors('refund');

        // An amount for no article took from the articles or from the delivery: what is left is one amount.
        $other = $this->paid();
        $this->administrator();
        $this->postJson("/admin/shop/orders/$other->id/refunds", ['seen' => 0, 'reason' => 'agreement', 'pieces' => [], 'free' => 300, 'elsewhere' => false])->assertRedirect();
        $this->post("/admin/shop/orders/$other->id/cancel")->assertSessionHasNoErrors();
        $this->assertSame([10590, $other->vat_total], [$other->refresh()->refunded_total, $other->refunds->sum(fn (Refund $refund): int => $refund->vat[0]['vat'])]);

        // One that was sent stays, and one that nobody paid ends without a refund.
        $sent = $this->paid();
        $this->administrator();
        $this->post("/admin/shop/orders/$sent->id/ship");
        $this->post("/admin/shop/orders/$sent->id/cancel")->assertSessionHasErrors('refund');
        $this->assertSame(OrderStatus::Shipped, $sent->refresh()->status);
        PretendProvider::$status = SeenStatus::Open;
        $this->someoneElse();
        $this->add('COAT-M');
        $open = $this->order();
        $this->administrator();
        $this->post("/admin/shop/orders/$open->id/cancel")->assertSessionHasNoErrors();
        $this->assertSame([OrderStatus::Cancelled, 0], [$open->refresh()->status, $open->refunds()->count()]);
    }

    public function test_a_refund_that_the_provider_refuses_needs_a_person(): void
    {
        $order = $this->paid();
        $this->administrator();
        PretendProvider::$refuses = true;
        $this->post("/admin/shop/orders/$order->id/cancel")->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'error');
        $refund = $order->refunds()->sole();
        $this->assertSame([OrderStatus::Cancelled, 'refund', RefundStatus::Failed, 'It takes no such order.', 0], [$order->refresh()->status, $order->problem, $refund->status, $refund->error, $order->refunded_total]);

        PretendProvider::$refuses = false;
        self::connect(isLive: false);
        $this->postJson("/admin/shop/orders/$order->id/refunds", ['seen' => 1, 'reason' => 'cancelled', 'pieces' => [], 'free' => 100, 'elsewhere' => false])->assertInvalid(['refund' => 'not connected']);
        self::connect();

        // Another try is another refund.
        $this->postJson("/admin/shop/orders/$order->id/refunds", ['seen' => 1, 'reason' => 'cancelled', 'pieces' => [['line' => $order->lines->sole()->id, 'quantity' => 1, 'restock' => false]], 'shipping' => 590, 'elsewhere' => false])->assertRedirect();
        $this->assertSame($order->total, $order->refresh()->refunded_total);

        $this->post("/admin/shop/orders/$order->id/problem/done", ['problem' => 'stock'])->assertSessionHasErrors('problem');
        $this->post("/admin/shop/orders/$order->id/problem/done", ['problem' => 'refund'])->assertSessionHasNoErrors();
        $this->assertNull($order->refresh()->problem);
    }

    public function test_money_that_is_no_part_of_an_order_goes_back_as_a_whole(): void
    {
        $order = $this->paid();
        $second = $order->payments()->create([...$order->payments->sole()->only(['provider', 'is_test', 'amount', 'currency']), 'status' => PaymentStatus::Open, 'reference' => 'ref-2', 'closes_at' => now()->addMinutes(30)]);
        $this->travel(1)->minutes();
        Payments::settle($second);
        $this->assertSame(['twice', PaymentStatus::Paid], [$order->refresh()->problem, $second->status]);
        $this->administrator();
        $url = "/admin/shop/orders/$order->id/payments";
        // The one that paid it is refunded as an order.
        $this->postJson("$url/{$order->paidBy()?->id}/refund", ['seen' => 0, 'elsewhere' => false])->assertInvalid('refund');
        $this->postJson("$url/$second->id/refund", ['seen' => 0, 'elsewhere' => false])->assertRedirect();
        $this->assertSame([0, [], $order->total], [$order->refresh()->refunded_total, $order->refunds()->sole()->vat, $order->refunds()->sole()->amount]);
        $this->postJson("$url/$second->id/refund", ['seen' => 1, 'elsewhere' => false])->assertInvalid('refund');
        // The order itself can still go back.
        $this->post("/admin/shop/orders/$order->id/cancel")->assertSessionHasNoErrors();
        $this->assertSame($order->total, $order->refresh()->refunded_total);
    }

    public function test_the_file_for_the_books_names_nobody(): void
    {
        $order = $this->paid(2);
        $this->travel(3)->days();
        $this->administrator();
        $this->postJson("/admin/shop/orders/$order->id/refunds", ['seen' => 0, 'reason' => 'withdrawal', 'pieces' => [['line' => $order->lines->sole()->id, 'quantity' => 1, 'restock' => false]], 'elsewhere' => false])->assertRedirect();
        [$paid, $back] = [$order->paid_at?->toDateString(), now()->toDateString()];
        $file = $this->get("/admin/shop/orders/export?from=$paid&to=$back")->assertOk()->streamedContent();
        $this->assertSame([
            'number,day,kind,country,vat_rate,goods,delivery,gross,vat,net,currency',
            "1001,$paid,order,IT,22.00,200.00,5.90,205.90,37.13,168.77,EUR",
            "1001,$back,refund,IT,22.00,-100.00,0.00,-100.00,-18.03,-81.97,EUR",
        ], explode("\n", trim($file)));
        $this->assertSame(1, substr_count($this->get("/admin/shop/orders/export?from=$back&to=$back")->streamedContent(), '1001'));
        $this->get('/admin/shop/orders/export?from=2026-12-24&to=2026-12-23')->assertSessionHasErrors('to');
    }

    public function test_the_page_of_an_order_gets_another_address(): void
    {
        $order = $this->paid();
        $old = $order->path();
        $this->administrator();
        $this->post("/admin/shop/orders/$order->id/secret")->assertSessionHasNoErrors();
        $this->get($old)->assertNotFound();
        $this->get($order->refresh()->path())->assertOk();
    }

    public function test_the_module_stays_on_while_somebody_pays(): void
    {
        $this->add('COAT-M');
        $order = $this->order();
        $reason = fn (): ?string => app(Modules::class)->staysOn['shop']();
        $this->assertSame('Somebody is paying now. Try again in an hour.', $reason());

        try {
            app(ModuleSwitch::class)->turn('shop', false);
            $this->fail('It was turned off.');
        } catch (ValidationException $refusal) {
            $this->assertSame(['module' => [$reason()]], $refusal->errors());
        }

        Payment::query()->update(['status' => PaymentStatus::Processing]);
        $this->assertStringContainsString('on its way', (string) $reason());
        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($order->payments->sole());
        $this->assertNull($reason());
    }

    public function test_money_for_an_order_that_ended_stays_in_the_books(): void
    {
        $this->add('COAT-M');
        $order = $this->order();
        $this->post($order->path('/give-up'));
        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($order->payments->sole());
        $this->assertSame([OrderStatus::Cancelled, 'after_end'], [$order->refresh()->status, $order->problem]);
        $order->update(['problem' => null]);
        $this->travel(31)->days();
        Tidy::run();
        $this->assertModelExists($order);
    }

    public function test_the_structured_data_says_what_is_there_while_visitors_can_buy(): void
    {
        $this->coat->write(['variants' => [
            ['sku' => 'COAT-M', 'options' => ['M'], 'stock' => 3], ['sku' => 'COAT-L', 'options' => ['L']],
            ['sku' => 'COAT-P', 'options' => ['P'], 'when_sold_out' => 'preorder', 'available_on' => '2099-06-01'],
        ]], $this->coat->revision, false);
        self::price($this->coat, ['price' => 10000]);
        $offers = array_column(StructuredData::of($this->coat, $this->coat->sold()->firstOrFail(), 'en')['hasVariant'], 'offers');

        $this->assertSame(['https://schema.org/InStock', 'https://schema.org/OutOfStock', 'https://schema.org/PreOrder'], array_column($offers, 'availability'));
        $this->assertSame(['2099-06-01'], array_column($offers, 'availabilityStarts'));
    }

    public function test_everything_that_claims_a_visitor_can_buy_asks_the_one_switch(): void
    {
        $google = new GoogleChannel;
        $this->assertTrue(Shop::sells());
        $this->assertStringNotContainsString('cannot buy', implode(' ', $google->notes()));
        $this->signIn();
        $this->tool(CheckFeeds::class, ['channel' => 'google'])->assertOk()->assertSee('"can_buy_on_site":true');

        // The page of the product says how it arrives and comes back. Germany has no rate of VAT, so it does not go there.
        $this->courier->update(['days_min' => 1, 'days_max' => 3, 'free_from' => 20000]);
        $offer = StructuredData::of($this->coat->refresh(), $this->coat->sold()->firstOrFail(), 'en')['hasVariant'][0]['offers'];
        $this->assertSame([['5.90', [['@type' => 'DefinedRegion', 'addressCountry' => 'IT']], 3]], array_map(fn (array $way): array => [$way['shippingRate']['value'], $way['shippingDestination'], $way['deliveryTime']['transitTime']['maxValue']], $offer['shippingDetails']));
        $this->assertSame([['IT'], 14, 'https://schema.org/ReturnFeesCustomerResponsibility'], [$offer['hasMerchantReturnPolicy']['applicableCountry'], $offer['hasMerchantReturnPolicy']['merchantReturnDays'], $offer['hasMerchantReturnPolicy']['returnFees']]);

        // Without a schedule no mail confirms an order, so nobody buys, whatever else is there.
        DB::table('shop_counters')->where('name', Mail::LAST_RUN)->update(['value' => now()->subMinutes(61)->getTimestamp()]);
        $this->assertSame(['scheduler'], Shop::missing());
        $this->assertStringContainsString('cannot buy', implode(' ', $google->notes()));
        $offer = StructuredData::of($this->coat, $this->coat->sold()->firstOrFail(), 'en')['hasVariant'][0]['offers'];
        $this->assertSame(['100.00', 'EUR'], [$offer['price'], $offer['priceCurrency']]);
        $this->assertSame([], array_intersect(['availability', 'shippingDetails', 'hasMerchantReturnPolicy'], array_keys($offer)));
        $this->tool(CheckFeeds::class, ['channel' => 'google'])->assertSee('"can_buy_on_site":false');
        $this->get('/shop/cart')->assertNotFound();
        self::connect(isLive: false);
        $this->assertSame(['payment', 'scheduler'], Shop::missing());
        // An administrator tries it with test keys.
        $this->get('/shop/cart')->assertOk();
        $this->signIn(false);
        $this->get('/shop/cart')->assertNotFound();
        $this->assertSame(0, Feed::query()->count() + DB::table('shop_orders')->count());
    }

    private function administrator(): void
    {
        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => now()->getTimestamp()]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function paid(int $quantity = 1, array $values = []): Order
    {
        $this->someoneElse();
        $this->app['auth']->forgetGuards();
        PretendProvider::$status = SeenStatus::Open;
        $this->add('COAT-M', $quantity);
        $order = $this->order($values);
        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($order->payments->sole());

        return $order->refresh();
    }
}
