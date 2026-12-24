<?php

namespace Narvi\Shop\Tests;

use App\Models\Page;
use App\Site;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Shop\Checkout\Delivery;
use Narvi\Shop\Checkout\Vat;
use Narvi\Shop\Checkout\Way;
use Narvi\Shop\Checkout\Zone;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Selling;
use Narvi\Shop\Shop;

require_once __DIR__.'/SellingTestCase.php';

class DeliveryTest extends SellingTestCase
{
    public function test_a_visitor_chooses_how_it_reaches_them(): void
    {
        self::publicCoat();
        $this->courier->update(['price' => 590, 'free_from' => 20000, 'days_min' => 1, 'days_max' => 3]);
        $express = self::way(Zone::query()->sole(), ['names' => ['en' => 'Express', 'it' => 'Espresso'], 'price' => 1290]);
        self::way(Zone::query()->sole(), ['price' => 100, 'is_active' => false]);
        $this->add('COAT-M');

        // The cheapest one first, and chosen until the visitor says otherwise.
        $this->get('/shop/checkout?country=IT')->assertInertia(fn (Assert $page) => $page->where('way', $this->courier->id)->has('ways', 2)->where('refused', null)
            ->where('ways.0', ['id' => $this->courier->id, 'isPickup' => false, 'price' => '€5.90', 'name' => 'Courier', 'days' => 'Days until it arrives: 1–3', 'place' => null])
            ->where('amounts', ['discount' => null, 'shipping' => '€5.90', 'total' => '€105.90', 'vat' => ['of which VAT 22%: €19.10']]));
        $this->get("/shop/checkout?country=IT&way=$express->id")->assertInertia(fn (Assert $page) => $page->where('way', $express->id)->where('amounts.total', '€112.90'));
        $this->get('/shop/checkout?country=IT&way=1e999')->assertOk();

        // The way is part of what the page showed.
        $form = $this->form(['way' => $express->id]);
        $this->post('/shop/checkout', [...$form, 'way' => $this->courier->id])->assertSessionHasErrors('form');
        $order = $this->order(['way' => $express->id]);
        $this->assertSame([1290, 590, 11290], [$order->shipping_total, $order->standard_shipping, $order->total]);
        $this->assertEquals(['kind' => 'delivery', 'name' => 'Express', 'days_min' => null, 'days_max' => null, 'place' => null], $order->shipping);
        $this->get($order->path())->assertInertia(fn (Assert $page) => $page->where('order.way.name', 'Express')->where('order.amounts.shipping', '€12.90'));

        $this->add('COAT-M');
        $this->get("/shop/checkout?country=IT&way={$this->courier->id}")->assertInertia(fn (Assert $page) => $page->where('amounts.shipping', 'Free'));

        // One that a person took away in the meantime cannot be ordered.
        $form = $this->form();
        $this->courier->delete();
        $this->post('/shop/checkout', $form)->assertSessionHasErrors('form');
    }

    public function test_a_pickup_needs_no_delivery_address_and_has_the_vat_of_the_shop(): void
    {
        self::publicCoat();
        $pickup = self::way(null);
        $this->add('COAT-M');

        // Nobody entered a rate for Germany, so nothing goes there. Who lives there can still come.
        $this->get('/shop/checkout?country=DE')->assertInertia(fn (Assert $page) => $page->where('way', $pickup->id)->has('ways', 1)
            ->where('refused', 'We cannot send this to Germany yet: Wool coat.')->where('delivers', 'We deliver to: Italy.')->where('amounts.vat', ['of which VAT 22%: €18.03']));

        $form = $this->form(['country' => 'DE', 'way' => $pickup->id]);
        unset($form['shipping']);
        $this->post('/shop/checkout', $form)->assertSessionHasErrors(['billing.name', 'billing.country'])->assertSessionDoesntHaveErrors('shipping');
        $this->post('/shop/checkout', [...$form, 'billing' => [...self::ADDRESS, 'country' => 'DE']])->assertSessionHasNoErrors();
        $order = Order::query()->sole();
        $this->assertSame(['IT', 'home', 0, 1803, ['billing']], [$order->country, $order->vat_mode, $order->shipping_total, $order->vat_total, $order->addresses->pluck('kind')->all()]);
        $this->get($order->path())->assertInertia(fn (Assert $page) => $page->where('order.address', [])->where('order.way.place', 'Via Po 1, 9 to 18')->where('order.amounts.shipping', 'Free'));

        // Nothing was sent to who came to take it.
        $order->move(OrderStatus::Paid);
        $order->send(null, null);
        $this->get($order->path())->assertInertia(fn (Assert $page) => $page->where('order.stateText', 'You collected your order.'));
    }

    public function test_a_buyer_in_another_country_pays_its_vat_in_the_same_price(): void
    {
        self::publicCoat();
        $this->add('COAT-M');
        $this->get('/shop/checkout?country=DE')->assertInertia(fn (Assert $page) => $page->where('way', null)->where('ways', []));
        self::rate('DE', 2200, 1900);
        $address = ['shipping' => [...self::ADDRESS, 'postcode' => '10115', 'region' => null], 'country' => 'DE'];
        $order = $this->order($address);
        $this->assertSame([10000, 1597, 'destination', 'DE'], [$order->total, $order->vat_total, $order->vat_mode, $order->country]);
        $this->assertSame([1900, 2200], [$order->lines->sole()->vat_rate, $order->lines->sole()->home_vat_rate]);

        // A shop below the threshold, which charges its own.
        self::selling(['vat_mode' => 'home']);
        DB::table('shop_vat_rates')->delete();
        $order = $this->order($address);
        $this->assertSame([1803, 'home'], [$order->vat_total, $order->vat_mode]);
    }

    public function test_places_outside_the_vat_of_the_union_are_refused(): void
    {
        $outside = ['IT 23041', 'IT 22061', 'ES 35001', 'ES E-38700', 'ES 51001', 'ES 52006', 'DE 78266', 'DE D-27498', 'FR 97110', 'FR 98800', 'FI 22100', 'GR 630 86', 'DK 3900'];
        $inside = ['IT 20121', 'IT 22060', 'ES 28013', 'DE 10115', 'FR 75001', 'FR 98000', 'FI 00100', 'GR 104 31', 'DK 1050', 'PT 9000-001', 'AT 2204'];
        $isOutside = fn (string $place): bool => Vat::isOutside(...explode(' ', $place, 2));
        $this->assertSame($outside, array_values(array_filter([...$outside, ...$inside], $isOutside)));

        self::publicCoat();
        $this->add('COAT-M');
        $this->post('/shop/checkout', $this->form(['shipping' => [...self::ADDRESS, 'postcode' => '23041', 'city' => 'Livigno', 'region' => 'SO']]))
            ->assertRedirect("/shop/checkout?country=IT&way={$this->courier->id}")->assertSessionHasErrors(['shipping.postcode' => 'We cannot deliver to this place.']);
        $this->assertDatabaseCount('shop_orders', 0);
    }

    public function test_an_order_keeps_the_conditions_that_were_accepted(): void
    {
        self::publicCoat();
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
        $terms = Page::query()->firstWhere('path', '/conditions');
        $this->assertNotNull($terms);
        $terms->update(['blocks' => [(object) ['id' => 'a', 'type' => 'core/heading', 'version' => 1, 'props' => (object) ['text' => 'Send it back in 14 days', 'level' => 1], 'children' => []]]]);
        $italian = $terms->translation('it');
        $italian->fill(['title' => 'Condizioni', 'published_at' => now()])->save();
        $this->add('COAT-M');
        $this->get('/shop/checkout?country=IT')->assertInertia(fn (Assert $page) => $page->where('pages.0', ['name' => 'Conditions of sale', 'href' => '/conditions']));

        $form = $this->form();
        $terms->refresh()->update(['title' => 'New conditions']);
        $this->post('/shop/checkout', $form)->assertSessionHasErrors('form');
        $first = $this->order();
        $this->assertStringContainsString('Send it back in 14 days', (string) DB::table('shop_terms')->where('hash', $first->terms_hash)->value('text'));

        // Another order with the same text does not store it again.
        $this->assertSame($first->terms_hash, $this->order(['note' => 'Again'])->terms_hash);
        $this->assertDatabaseCount('shop_terms', 1);
        $this->assertSame('/it/conditions', Selling::pages('it')['terms_page']->path);
        $this->assertSame('/privacy', Selling::pages('it')['privacy_page']->path);
    }

    public function test_the_shop_says_what_is_missing(): void
    {
        self::publicCoat();
        $this->assertSame([], Shop::missing());

        self::selling(['seller' => ['name' => 'Rossi']]);
        $this->assertSame(['seller'], Shop::missing());
        self::selling();

        Page::query()->where('path', '/withdrawal')->update(['published_at' => null]);
        $this->assertSame(['pages'], Shop::missing());
        Page::query()->update(['published_at' => now()]);

        $this->courier->update(['is_active' => false]);
        $this->assertSame(['delivery'], Shop::missing());
        $this->get('/shop/cart')->assertNotFound();
        self::way(null);
        $this->assertSame([], Shop::missing());
        Way::query()->where('kind', 'pickup')->delete();

        // Only abroad, and nobody entered a rate.
        $this->courier->update(['is_active' => true]);
        Zone::query()->sole()->update(['countries' => ['DE', 'FR']]);
        $this->assertSame(['vat'], Shop::missing());
        self::rate('FR', 2200, 2000);
        $this->assertSame([], Shop::missing());

        Shop::save([...Shop::settings(), 'currency' => 'JPY']);
        $this->assertSame(['currency'], Shop::missing());
        Shop::save([...Shop::settings(), 'currency' => 'EUR']);

        // A shop outside the European Union sends only at home.
        self::selling(['country' => 'CH']);
        $this->assertSame([[], ['delivery']], [Delivery::countries(), Shop::missing()]);
    }

    public function test_an_administrator_sets_up_the_delivery(): void
    {
        Way::query()->delete();
        Zone::query()->delete();
        $this->signIn();
        $this->post('/admin/shop/zones', ['name' => 'Italy', 'countries' => ['IT']])->assertSessionHasNoErrors()->assertRedirect('/admin/shop/delivery');
        $this->post('/admin/shop/zones', ['name' => 'Two', 'countries' => ['FR', 'IT']])->assertSessionHasErrors(['countries' => 'Already in the zone "Italy": Italy.']);
        $this->post('/admin/shop/zones', ['name' => 'Far', 'countries' => ['US']])->assertSessionHasErrors('countries.0');
        $zone = Zone::query()->sole();
        $this->put("/admin/shop/zones/$zone->id", ['name' => 'Italy', 'countries' => ['IT', 'SI']])->assertSessionHasNoErrors();

        $way = ['kind' => 'delivery', 'zone_id' => $zone->id, 'names' => ['en' => 'Courier'], 'price' => 590, 'free_from' => 5000, 'days_min' => 1, 'days_max' => 3, 'is_active' => true];
        $this->post('/admin/shop/ways', [...$way, 'price' => '5.9x', 'names' => ['en' => ''], 'days_max' => 0])->assertSessionHasErrors(['price' => 'Write an amount, such as 5.90.', 'names.en', 'days_min', 'days_max']);
        $this->post('/admin/shop/ways', [...$way, 'zone_id' => null])->assertSessionHasErrors('zone_id');
        $this->post('/admin/shop/ways', $way)->assertSessionHasNoErrors();
        $this->post('/admin/shop/ways', ['kind' => 'pickup', 'names' => ['en' => 'At the shop'], 'is_active' => true])->assertSessionHasErrors('place');
        $this->post('/admin/shop/ways', ['kind' => 'pickup', 'names' => ['en' => 'At the shop'], 'place' => "Via Po 1\n9 to 18", 'is_active' => true, 'price' => 500])->assertSessionHasNoErrors();
        // A pickup costs nothing, whatever is sent.
        $this->assertSame([0, null], [Way::query()->firstWhere('kind', 'pickup')?->price, Way::query()->firstWhere('kind', 'pickup')?->zone_id]);
        $this->get('/admin/shop/delivery')->assertOk()->assertInertia(fn (Assert $page) => $page->component('modules/shop/delivery')->where('zones.0.ways.0.price', 590)->has('pickups', 1)->has('countries', 27));

        $id = Way::query()->firstWhere('kind', 'delivery')?->id;
        $this->put("/admin/shop/ways/$id", [...$way, 'price' => 690, 'free_from' => null])->assertSessionHasNoErrors();
        $this->assertSame([690, null], [Way::query()->find($id)?->price, Way::query()->find($id)?->free_from]);
        $this->delete("/admin/shop/zones/$zone->id")->assertSessionHasNoErrors();
        $this->assertSame(['pickup'], Way::query()->pluck('kind')->all());
    }

    public function test_an_administrator_enters_the_rates_and_who_sells(): void
    {
        self::publicCoat();
        $this->signIn();
        $this->get('/admin/shop/vat')->assertOk()->assertInertia(fn (Assert $page) => $page->component('modules/shop/vat')->where('countries', [['code' => 'DE', 'name' => 'Germany']])->where('homeRates', [2200])->where('rates', [])->where('standard.FI', 2550));
        $this->assertCount(27, Vat::STANDARD);
        $row = ['country' => 'DE', 'home_rate' => 2200, 'rate' => 1900];
        $seen = fn (string $page): string => $this->get("/admin/shop/$page")->viewData('page')['props']['seen'];
        $empty = $seen('vat');
        $changed = 'Somebody changed this after you opened it. Nothing was saved, so that the other change is not lost.';
        $this->put('/admin/shop/vat', ['seen' => $empty, 'rates' => [[...$row, 'rate' => '19%']]])->assertSessionHasErrors(['rates.0.rate' => 'Write the percentage, such as 19 or 5.5.']);
        $this->put('/admin/shop/vat', ['seen' => $empty, 'rates' => [[...$row, 'country' => 'IT']]])->assertSessionHasErrors('rates.0.country');
        $this->put('/admin/shop/vat', ['seen' => $empty, 'rates' => [$row]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('shop_vat_rates', [...$row, 'confirmed_by' => auth()->id()]);
        // Another tab, that was opened before.
        $this->put('/admin/shop/vat', ['seen' => $empty, 'rates' => [[...$row, 'rate' => 1800]]])->assertSessionHasErrors(['revision' => $changed]);
        $this->assertDatabaseHas('shop_vat_rates', $row);
        $this->put('/admin/shop/vat', ['seen' => $seen('vat'), 'rates' => [[...$row, 'rate' => null]]])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('shop_vat_rates', 0);

        $settings = ['seller' => ['name' => 'Bianchi', 'address' => 'Via Po 2', 'email' => 'b@example.com', 'phone' => null, 'tax_number' => 'IT123', 'register' => null], 'country' => 'IT', 'vat_mode' => 'home', 'vat_note' => null, 'orders_email' => null, 'terms_page' => '/conditions', 'privacy_page' => '/privacy', 'withdrawal_page' => null, 'guarantee_page' => null, 'withdrawal_days' => 30, 'return_cost' => 'shop', 'keep_years' => 5, 'seen' => $seen('selling')];
        $this->put('/admin/shop/selling', [...$settings, 'country' => 'QX', 'terms_page' => '/nothing', 'withdrawal_days' => 13, 'keep_years' => 0])->assertSessionHasErrors(['country', 'terms_page' => 'No page has this path.', 'withdrawal_days', 'keep_years']);
        $this->put('/admin/shop/selling', $settings)->assertSessionHasNoErrors();
        $this->assertSame(['Bianchi', 'home', 5, null], [Selling::current()['seller']['name'], Selling::current()['vat_mode'], Selling::current()['keep_years'], Selling::current()['withdrawal_page']]);
        $this->put('/admin/shop/selling', [...$settings, 'keep_years' => 7])->assertSessionHasErrors(['revision' => $changed]);
        $this->assertSame(5, Selling::current()['keep_years']);
        $this->get('/admin/shop/selling')->assertOk()->assertInertia(fn (Assert $page) => $page->component('modules/shop/selling')->where('settings.terms_page', '/conditions')->where('missing', ['pages']));

        $this->signIn(false);

        foreach (['selling', 'delivery', 'vat', 'discounts'] as $page) {
            $this->get("/admin/shop/$page")->assertForbidden();
        }

        $this->put('/admin/shop/vat', ['rates' => [$row]])->assertForbidden();
        $this->post('/admin/shop/discounts', [])->assertForbidden();
    }
}
