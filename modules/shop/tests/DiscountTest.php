<?php

namespace Narvi\Shop\Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Payments\SeenStatus;
use Narvi\Payments\Tests\PretendProvider;
use Narvi\Shop\Checkout\Cart;
use Narvi\Shop\Checkout\Discount;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Payments\Payments;
use Symfony\Component\HttpFoundation\Response;

require_once __DIR__.'/SellingTestCase.php';

class DiscountTest extends SellingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::publicCoat(['variants' => [['sku' => 'COAT-M', 'options' => ['M'], 'stock' => 20]]]);
        $this->courier->update(['price' => 590]);
    }

    public function test_a_code_is_typed_in_the_cart_and_counts_in_the_order(): void
    {
        self::code(['value' => 1000]);
        $this->add('COAT-M');
        $this->type('nothing')->assertSessionHasErrors(['code' => 'This code does not exist. Check how it is written.']);
        $this->type(' ten-off ')->assertSessionHasNoErrors()->assertRedirect('/shop/cart');
        $this->get('/shop/cart')->assertInertia(fn (Assert $page) => $page->where('code', 'TEN-OFF')->where('codeProblem', null)->where('total', '€100.00')->where('discount', ['amount' => '-€10.00', 'rest' => '€90.00']));

        $order = $this->order();
        $this->assertSame([10000, 1000, 9590, 'TEN-OFF'], [$order->items_total, $order->discount_total, $order->total, $order->discount_code]);
        $this->assertSame([1000, 9000], [$order->lines->sole()->discount, $order->lines->sole()->paid]);
        $this->assertDatabaseHas('shop_discount_uses', ['order_id' => $order->id, 'amount' => 1000, 'email_hash' => $order->email_hash]);

        $this->type('')->assertSessionHasNoErrors();
        $this->assertNull(Cart::query()->sole()->code);
        $this->get('/shop/cart')->assertInertia(fn (Assert $page) => $page->where('discount', null));

        self::code(['code' => 'POST', 'kind' => 'shipping', 'value' => null]);
        $this->type('POST');
        $this->get('/shop/cart')->assertInertia(fn (Assert $page) => $page->where('discount', ['amount' => 'Free delivery', 'rest' => null]));
        $this->assertSame([0, 0, 10000], [($order = $this->order())->discount_total, $order->shipping_total, $order->total]);
    }

    public function test_a_code_with_one_use_is_used_once(): void
    {
        self::code(['value' => 1000, 'max_uses' => 1]);
        $this->add('COAT-M');
        $this->type('TEN-OFF');
        $late = $this->form();
        $cookies = $this->defaultCookies;

        $this->someoneElse();
        $this->add('COAT-M');
        $this->type('TEN-OFF')->assertSessionHasNoErrors();
        $first = $this->order();
        // Their own order does not take it from them when they come back to the cart.
        $this->get('/shop/cart')->assertInertia(fn (Assert $page) => $page->where('codeProblem', null));

        $this->defaultCookies = $cookies;
        $this->post('/shop/checkout', $late)->assertSessionHasErrors('form');
        $this->get('/shop/cart')->assertInertia(fn (Assert $page) => $page->where('codeProblem', 'This code has ended.')->where('discount', null));
        $this->assertDatabaseCount('shop_orders', 1);

        // The first is not paid in time, so another can have it. When its money comes late, its price was promised.
        $this->travel(46)->minutes();
        Payments::checkAll();
        $this->assertSame([OrderStatus::Expired, 0], [$first->refresh()->status, DB::table('shop_discount_uses')->count()]);
        $second = $this->order();
        $this->assertSame(1000, $second->discount_total);
        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($first->payments()->firstOrFail());
        $this->assertSame([OrderStatus::Paid, 2], [$first->refresh()->status, DB::table('shop_discount_uses')->count()]);

        // It forgets who bought, and the use stays.
        $first->anonymise();
        $this->assertDatabaseHas('shop_discount_uses', ['order_id' => $first->id, 'email_hash' => null]);
    }

    public function test_a_paid_order_takes_its_code_out_of_the_cart(): void
    {
        self::code(['value' => 1000, 'max_uses' => 1]);
        self::code(['code' => 'OTHER', 'value' => 500]);
        PretendProvider::$status = SeenStatus::Paid;
        $buy = function (?string $then = null): ?string {
            $this->add('COAT-M');
            $this->type('TEN-OFF')->assertSessionHasNoErrors();
            $order = $this->order();
            $then === null ?: $this->type($then);
            Payments::settle($order->payments()->firstOrFail());

            return Cart::query()->sole()->code;
        };
        $this->assertNull($buy());

        // One that was typed since then stays.
        Discount::query()->where('code', 'TEN-OFF')->update(['max_uses' => 2]);
        $this->assertSame('OTHER', $buy('OTHER'));
    }

    public function test_one_email_has_it_as_often_as_it_can(): void
    {
        self::code(['value' => 1000, 'max_uses_each' => 1]);
        $this->add('COAT-M');
        $this->type('TEN-OFF');
        $order = $this->order();
        // The same cart again, with another message: the first order is given up and gives its use back.
        $this->order(['note' => 'Quick']);
        $this->assertDatabaseCount('shop_discount_uses', 1);

        $this->someoneElse();
        $this->add('COAT-M');
        $this->type('TEN-OFF');
        $this->post('/shop/checkout', $this->form(['email' => 'ANNA@example.com ']))->assertSessionHasErrors(['form' => 'This email has used the discount code already. Remove the code in the cart to order.']);
        $this->order(['email' => 'carlo@example.com']);
        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);
    }

    public function test_a_test_order_uses_no_code(): void
    {
        self::connect(isLive: false);
        $this->signIn();
        self::code(['value' => 1000, 'max_uses' => 1]);
        $this->add('COAT-M');
        $this->type('TEN-OFF');
        $this->assertSame([true, 1000], [($order = $this->order())->is_test, $order->discount_total]);
        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($order->payments()->firstOrFail());
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
        $this->assertDatabaseCount('shop_discount_uses', 0);
    }

    public function test_a_code_counts_only_in_its_time_and_from_its_minimum(): void
    {
        $code = self::code(['value' => 1000, 'minimum' => 15000, 'starts_at' => '2027-03-02 00:00:00', 'ends_at' => '2027-03-05 00:00:00']);
        $this->add('COAT-M');
        $this->type('TEN-OFF')->assertSessionHasErrors(['code' => 'This code does not exist. Check how it is written.']);
        $this->travelTo('2027-03-03 10:00:00');
        $this->type('TEN-OFF')->assertSessionHasErrors(['code' => 'This code counts from €150.00 of articles.']);
        $this->add('COAT-M');
        $this->type('TEN-OFF')->assertSessionHasNoErrors();

        // It stops counting while the visitor reads the checkout.
        $form = $this->form();
        $code->update(['is_active' => false]);
        $this->post('/shop/checkout', $form)->assertSessionHasErrors('form');
        $this->get('/shop/checkout?country=IT')->assertInertia(fn (Assert $page) => $page->where('codeProblem', 'This code does not exist. Check how it is written.')->where('amounts.discount', null));
        $code->update(['is_active' => true]);
        $this->travelTo('2027-03-05 00:00:01');
        $this->type('TEN-OFF')->assertSessionHasErrors(['code' => 'This code has ended.']);
        $this->assertSame(0, $this->order()->discount_total);
    }

    public function test_an_amount_beyond_any_order_is_no_error(): void
    {
        self::price(self::publicCoat(['code' => 'GOLD', 'slug' => 'gold', 'variants' => [['sku' => 'GOLD', 'options' => ['M'], 'stock' => 99]]]), ['price' => 999_999_999]);
        self::code(['value' => 1000]);
        $this->add('GOLD', 99);
        $this->type('TEN-OFF');
        $this->get('/shop/cart')->assertOk();
        $this->get('/shop/checkout?country=IT')->assertRedirect('/shop/cart')->assertSessionHasErrors('form');
    }

    public function test_an_administrator_makes_a_code(): void
    {
        $this->signIn();
        $code = ['code' => 'spring-26', 'kind' => 'percent', 'value' => 1500, 'minimum' => null, 'starts_at' => null, 'ends_at' => '2027-04-01T00:00:00Z', 'max_uses' => 100, 'max_uses_each' => 1, 'is_active' => true];
        $this->post('/admin/shop/discounts', [...$code, 'code' => 'è', 'value' => 10001, 'starts_at' => '2027-05-01'])->assertSessionHasErrors('code');
        $this->post('/admin/shop/discounts', [...$code, 'value' => 10001, 'starts_at' => '2027-05-01'])->assertSessionHasErrors(['value', 'ends_at']);
        $this->post('/admin/shop/discounts', $code)->assertSessionHasNoErrors()->assertRedirect('/admin/shop/discounts');
        $this->post('/admin/shop/discounts', $code)->assertSessionHasErrors(['code' => 'This code is there already.']);
        $this->get('/admin/shop/discounts?search=spring')->assertInertia(fn (Assert $page) => $page->component('modules/shop/discounts')->where('discounts.data.0.code', 'SPRING-26')->where('discounts.data.0.uses', 0)->where('discounts.data.0.ends_at', '2027-04-01T00:00:00+00:00'));

        $id = Discount::query()->sole()->id;
        $this->put("/admin/shop/discounts/$id", [...$code, 'code' => 'OTHER'])->assertSessionHasErrors('code');
        $this->put("/admin/shop/discounts/$id", [...$code, 'value' => 2000, 'is_active' => false])->assertSessionHasNoErrors();
        $this->assertSame([2000, false], [Discount::query()->sole()->value, Discount::query()->sole()->is_active]);

        Discount::query()->sole()->update(['is_active' => true]);
        $this->add('COAT-M');
        $this->type('SPRING-26');
        $this->order();
        $this->delete("/admin/shop/discounts/$id")->assertSessionHasErrors('code');
        Order::query()->delete();
        $this->delete("/admin/shop/discounts/$id")->assertSessionHasNoErrors();
        $this->assertDatabaseCount('shop_discounts', 0);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private static function code(array $values): Discount
    {
        return Discount::query()->create(['code' => 'TEN-OFF', 'kind' => 'percent', ...$values]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function type(string $code): TestResponse
    {
        return $this->post('/shop/cart/code', ['code' => $code]);
    }
}
