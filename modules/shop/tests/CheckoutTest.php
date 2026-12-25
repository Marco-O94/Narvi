<?php

namespace Narvi\Shop\Tests;

use App\Models\Integration;
use App\Site;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\Tests\PretendProvider;
use Narvi\Shop\Checkout\Item;
use Narvi\Shop\Checkout\Reservation;
use Narvi\Shop\Checkout\Stock;
use Narvi\Shop\Checkout\Totals;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Payments\Payment;
use Narvi\Shop\SaveProduct;
use Narvi\Shop\Shop;
use Narvi\Shop\Variant;

require_once __DIR__.'/SellingTestCase.php';

class CheckoutTest extends SellingTestCase
{
    public function test_a_visitor_orders_and_goes_to_the_page_of_the_provider(): void
    {
        $coat = self::publicCoat(['withdrawal' => false]);
        $this->travel(2)->days();
        self::price($coat, ['price' => 10000, 'sale_price' => 7990]);
        $this->add('COAT-M', 2);
        $this->get('/shop/checkout')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertInertia(fn (Assert $page) => $page->component('modules/shop/site/checkout')
            ->where('amounts', ['discount' => null, 'shipping' => null, 'total' => '€159.80', 'vat' => ['of which VAT 22%: €28.82']])
            ->where('words.place', 'Order with obligation to pay')->where('country', null)->where('providers', [['name' => 'pretend', 'label' => 'Pretend']])->has('countries', 2)->where('ways', []));
        $this->get('/shop/checkout?country=IT')->assertInertia(fn (Assert $page) => $page->where('country', 'IT')->where('way', $this->courier->id)->where('amounts.shipping', 'Free')->has('pages', 3));
        $this->get('/shop/checkout?country=US')->assertInertia(fn (Assert $page) => $page->where('country', null));

        $order = $this->order(['phone' => '+39 02 1234', 'note' => 'Ring twice.']);
        $this->assertSame([OrderStatus::Pending, null, 15980, 2882, 'EUR', 'IT', 'home', 'Anna@Example.com'], [$order->status, $order->number, $order->total, $order->vat_total, $order->currency, $order->country, $order->vat_mode, $order->email]);
        $this->assertEquals([['rate' => 2200, 'goods' => 15980, 'shipping' => 0, 'gross' => 15980, 'vat' => 2882]], $order->vat);
        $this->assertSame(Order::emailHash('anna@example.com'), $order->email_hash);
        $line = $order->lines->sole();
        $this->assertSame(['COAT-M', 'Wool coat', 2, 7990, 10000, 15980, 15980, 2200, false, 0], [$line->sku, $line->title, $line->quantity, $line->unit_price, $line->list_price, $line->total, $line->paid, $line->vat_rate, $line->withdrawal, $line->taken]);
        $this->assertSame(['MI', 'IT'], [$order->addresses->firstWhere('kind', 'shipping')?->data['region'], $order->addresses->firstWhere('kind', 'billing')?->data['country']]);

        // Nothing left the stock: it waits.
        $this->assertSame(['COAT-M' => 3, 'COAT-L' => 0], self::stock($coat));
        $this->assertSame(1, Stock::free($coat->variants()->firstOrFail()));
        $this->assertSame([PaymentStatus::Open, "ref-{$order->payments->sole()->id}", 15980], [$order->payments->sole()->status, $order->payments->sole()->reference, $order->payments->sole()->amount]);

        // Who the buyer is and what opens the order are not readable in the database.
        $stored = (string) json_encode([DB::table('shop_orders')->get(), DB::table('shop_order_addresses')->get(), DB::table('shop_order_history')->get(), DB::table('shop_payments')->get()]);

        foreach (['Anna', 'example.com', 'Via Roma', '1234', 'Ring twice', $order->secret] as $secret) {
            $this->assertStringNotContainsStringIgnoringCase($secret, $stored);
        }

        // The order never changes with the product.
        $coat->refresh()->write(['title' => 'Another coat', 'vat_rate' => 1000, 'withdrawal' => true], $coat->revision, false);
        self::price($coat, ['price' => 100, 'sale_price' => null]);
        $this->get($order->path())->assertOk()->assertSee('Wool coat')->assertInertia(fn (Assert $page) => $page->where('order.amounts.total', '€159.80')->where('order.lines.0.title', 'Wool coat'));
    }

    public function test_what_does_not_fit_is_refused_and_what_was_typed_stays(): void
    {
        self::publicCoat();
        $this->add('COAT-M');
        $form = $this->form();
        $post = fn (array $values) => $this->post('/shop/checkout', [...$form, ...$values]);

        $post(['email' => 'anna', 'shipping' => ['name' => 'Anna'], 'accept' => null, 'provider' => 'stripe', 'country' => 'US'])->assertRedirect("/shop/checkout?country=US&way={$this->courier->id}")
            ->assertSessionHasErrors(['email', 'shipping.line1', 'shipping.postcode', 'shipping.city', 'accept', 'provider', 'country']);
        $post(['shipping' => [...self::ADDRESS, 'region' => 'Milano']])->assertSessionHasErrors(['shipping.region' => 'Write the two letters of the province, such as MI.']);
        $post(['shipping' => [...self::ADDRESS, 'city' => "Mil\nano"]])->assertSessionHasErrors('shipping.city');
        $post(['other_billing' => '1'])->assertSessionHasErrors(['billing', 'billing.name', 'billing.country']);
        $post(['shipping' => 'x'])->assertSessionHasErrors('shipping');
        $this->get('/shop/checkout?country=IT')->assertInertia(fn (Assert $page) => $page->where('old.email', 'Anna@Example.com')->where('country', 'IT'));
        $this->assertDatabaseCount('shop_orders', 0);

        self::rate('DE', 2200, 1900);
        $form = $this->form(['country' => 'DE']);
        $post = fn (array $values) => $this->post('/shop/checkout', [...$form, ...$values]);
        $post(['shipping' => [...self::ADDRESS, 'region' => null], 'other_billing' => '1', 'billing' => [...self::ADDRESS, 'name' => 'Rossi srl', 'country' => 'IT']])->assertSessionHasNoErrors();
        $addresses = Order::query()->sole()->addresses->pluck('data', 'kind');
        $this->assertSame([['Anna Rossi', 'DE', null], ['Rossi srl', 'IT', 'MI']], [[$addresses['shipping']['name'], $addresses['shipping']['country'], $addresses['shipping']['region']], [$addresses['billing']['name'], $addresses['billing']['country'], $addresses['billing']['region']]]);
    }

    public function test_the_same_order_sent_twice_is_one(): void
    {
        self::publicCoat();
        $this->add('COAT-M');
        $form = $this->form();
        $first = $this->post('/shop/checkout', $form)->headers->get('Location');
        $this->post('/shop/checkout', $form)->assertRedirect((string) $first);
        $this->assertSame([1, 1, 1], [Order::query()->count(), Payment::query()->count(), Reservation::query()->count()]);

        // Another address is another order, and the first one is given up with its pieces.
        $this->post('/shop/checkout', [...$form, 'note' => 'Quick, please.'])->assertSessionHasNoErrors();
        $this->assertSame([OrderStatus::Cancelled, OrderStatus::Pending], Order::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame(1, (int) Reservation::query()->sum('quantity'));
        $this->assertSame([PaymentStatus::Expired, PaymentStatus::Open], Payment::query()->orderBy('created_at')->orderBy('id')->pluck('status')->all());

        // An earlier page that may still take money is not left open.
        PretendProvider::$isDown = true;
        $this->post('/shop/checkout', $form)->assertSessionHasErrors('form');
        $this->assertDatabaseCount('shop_orders', 2);
    }

    public function test_nothing_is_ordered_at_a_price_that_was_not_shown(): void
    {
        $coat = self::publicCoat();
        $this->add('COAT-M');
        $form = $this->form();
        self::price($coat, ['price' => 12000]);
        $this->post('/shop/checkout', $form)->assertSessionHasErrors(['form' => 'Something changed since you looked. Check the articles and the total, and order again.']);
        // A price in the form is not even read.
        $this->post('/shop/checkout', [...$form, 'total' => 1, 'price' => 1])->assertSessionHasErrors('form');
        $this->assertDatabaseCount('shop_orders', 0);
        $this->assertSame(12000, $this->order()->total);

        self::price($coat, ['price' => 40]);
        $this->someoneElse();
        $this->add('COAT-M');
        $this->post('/shop/checkout', $this->form())->assertSessionHasErrors('form');
        $this->assertDatabaseCount('shop_orders', 1);
    }

    public function test_two_visitors_and_the_last_piece(): void
    {
        $coat = self::publicCoat(['variants' => [['sku' => 'COAT-M', 'options' => ['M'], 'stock' => 1]]]);
        $this->add('COAT-M');
        $late = $this->form();
        $cookies = $this->defaultCookies;

        $this->someoneElse();
        $this->add('COAT-M');
        $first = $this->order();
        $this->someoneElse();
        $this->add('COAT-M')->assertSessionHasErrors(['form' => 'The last pieces are for other orders. If one of them is not paid, they are free again in an hour.']);

        $this->defaultCookies = $cookies;
        $this->post('/shop/checkout', $late)->assertSessionHasErrors('form');
        $this->get('/shop/checkout')->assertRedirect('/shop/cart');
        $this->get('/shop/cart')->assertInertia(fn (Assert $page) => $page->where('lines.0.problem', 'The last pieces are for other orders. If one of them is not paid, they are free again in an hour.'));

        // Once the time of the first is over its reservation counts for nothing, also before the schedule runs.
        $this->travel(46)->minutes();
        $this->assertSame(1, Stock::free($coat->variants()->firstOrFail()));
        $second = $this->order();
        $this->assertSame([OrderStatus::Pending, OrderStatus::Pending], [$first->refresh()->status, $second->status]);
        // The first cannot be paid again while the piece waits for the second.
        $this->post($first->path('/pay'), ['provider' => 'pretend'])->assertSessionHasErrors('form');
    }

    public function test_when_the_provider_gives_no_page_the_visitor_can_try_again(): void
    {
        self::publicCoat();
        $this->add('COAT-M');
        PretendProvider::$refuses = true;
        $this->post('/shop/checkout', $this->form())->assertSessionHasNoErrors();
        $order = Order::query()->sole();
        $this->assertSame([PaymentStatus::Failed, 'It takes no such order.'], [$order->payments->sole()->status, $order->payments->sole()->error]);
        $this->get($order->path())->assertDontSee('It takes no such order.')->assertInertia(fn (Assert $page) => $page->where('order.state', 'failed')->where('pay', $order->path('/pay'))->where('giveUp', $order->path('/give-up')));

        PretendProvider::$refuses = false;
        $this->post($order->path('/pay'), ['provider' => 'pretend'])->assertRedirectContains('https://pay.example.com/');
        $this->assertSame(PaymentStatus::Open, $order->payments()->firstOrFail()->status);
    }

    public function test_the_page_of_an_order_is_not_measured_and_not_stored(): void
    {
        $this->loadModule('measurement');
        Integration::query()->create(['name' => 'measurement/plausible', 'settings' => (object) ['site' => 'example.com', 'script' => 'https://plausible.io/js/pa-abc123.js'], 'connected_at' => now()]);
        self::publicCoat();
        $this->add('COAT-M');
        $order = $this->order();

        $this->get($order->path())->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex')->assertHeader('Referrer-Policy', 'strict-origin')
            ->assertHeaderMissing('ETag')->assertInertia(fn (Assert $page) => $page->component('modules/shop/site/order')->missing('measurement'));
        $this->get('/shop/checkout')->assertHeader('Referrer-Policy', 'same-origin');

        // Its page says nothing of where the visitor was, and a refusal finds the way back all the same.
        for ($i = 0; $i < 10; $i++) {
            $this->post('/shop/orders/'.str_repeat('a', 48).'/pay');
        }

        $this->from('/')->post($order->path('/pay'))->assertRedirect($order->path())->assertSessionHasErrors(['form' => 'Too many tries. Wait a minute, then try again.']);
        $this->get('/shop/orders/'.str_repeat('a', 48))->assertNotFound();
        $this->get('/shop/orders/short')->assertNotFound();

        for ($i = 0; $i < 60; $i++) {
            $this->get('/shop/orders/'.str_repeat('a', 48));
        }

        $this->get($order->path())->assertTooManyRequests();
    }

    public function test_a_title_saved_while_an_order_takes_stock_does_not_bring_the_stock_back(): void
    {
        $coat = self::publicCoat();
        $this->signIn();
        $rows = [['sku' => 'COAT-M', 'options' => ['M']], ['sku' => 'COAT-L', 'options' => ['L']]];
        $save = fn (array $variants, string $title = 'Warm coat') => $this->put("/admin/shop/products/$coat->id", ['revision' => $coat->refresh()->revision, 'title' => $title, 'variants' => $variants]);

        // An order took one while the page was open.
        DB::table('shop_variants')->where('sku', 'COAT-M')->update(['stock' => 2]);
        $save($rows)->assertSessionHasNoErrors();
        $this->assertSame(['COAT-M' => 2, 'COAT-L' => 0], self::stock($coat));
        $this->tool(SaveProduct::class, ['id' => $coat->id, 'revision' => $coat->refresh()->revision, 'variants' => [['sku' => 'COAT-M', 'mpn' => 'X']]])->assertOk();
        $this->assertSame(['COAT-M' => 2, 'COAT-L' => 0], self::stock($coat));

        $rows[0] += ['stock' => 10, 'stock_was' => 3];
        $save($rows)->assertSessionHasErrors(['variants.0.stock' => 'The stock went from 3 to 2 while you were writing. Look at it and save again.']);
        $rows[0]['stock_was'] = 2;
        $save($rows)->assertSessionHasNoErrors();
        $this->assertSame(10, Variant::query()->firstWhere('sku', 'COAT-M')?->stock);
        $save([...$rows, ['sku' => 'COAT-S', 'options' => ['S']]])->assertSessionHasNoErrors();
        $this->assertSame(0, Variant::query()->firstWhere('sku', 'COAT-S')?->stock);
    }

    public function test_the_vat_is_computed_once_for_each_rate(): void
    {
        // The numbers of a shop: two shirts at 19.99 and a book at 12.00.
        $totals = Totals::of([new Item(1, 1, 2, 1999, 2200), new Item(2, 2, 1, 1200, 400)]);
        $this->assertSame([5198, 5198, 721 + 46], [$totals->items, $totals->total, $totals->vatTotal]);
        $this->assertSame([[2200, 3998, 721], [400, 1200, 46]], array_map(fn (array $row): array => [$row['rate'], $row['gross'], $row['vat']], $totals->vat));
        // 25.5 % on 44.90.
        $this->assertSame(912, Totals::of([new Item(1, 1, 1, 4490, 2550)])->vatTotal);
        $this->assertSame([3998, 1200], array_column($totals->lines, 'paid'));
    }

    public function test_the_checkout_speaks_italian(): void
    {
        Site::current()->save(['language' => 'it']);
        self::publicCoat();
        $this->add('COAT-M', language: 'it');
        $this->get('/shop/checkout')->assertInertia(fn (Assert $page) => $page->where('words.place', 'Ordine con obbligo di pagare')->where('country', 'IT')->where('amounts.vat', ["di cui IVA 22%: 18,03\u{a0}€"]));
        $this->assertSame('it', $this->order()->language);
        $this->assertSame('/shop/cart', Shop::path('it', 'cart'));
    }
}
