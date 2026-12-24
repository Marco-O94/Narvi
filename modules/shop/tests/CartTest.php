<?php

namespace Narvi\Shop\Tests;

use App\Models\Page;
use App\ModuleSwitch;
use App\Rules\PagePath;
use App\Site;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Shop\Checkout\Cart;
use Narvi\Shop\Checkout\CartLine;
use Narvi\Shop\Orders\Tidy;
use Narvi\Shop\Shop;

require_once __DIR__.'/SellingTestCase.php';

class CartTest extends SellingTestCase
{
    public function test_nobody_can_buy_until_a_provider_takes_real_money(): void
    {
        self::publicCoat();
        $buy = function (bool $isThere): void {
            $this->assertSame($isThere, isset(json_decode((string) json_encode($this->get('/products/wool-coat')->assertOk()->viewData('page')['props']['blocks'][0]), true)['children'][0]['data']['buy']));
        };
        $isFree = fn (string $path): bool => validator(['path' => $path], ['path' => [new PagePath]])->passes();
        $this->assertTrue(Shop::sells());
        $this->assertSame([false, false, true], array_map($isFree, ['/shop/cart', '/shop/checkout', '/shop/about-us']));
        $buy(true);

        self::connect(isLive: false);
        $this->assertSame([['payment'], false], [Shop::missing(), Shop::sells()]);
        $buy(false);
        // The addresses belong to the site until then.
        $this->assertTrue($isFree('/shop/cart'));
        Page::factory()->create(['path' => '/shop/cart', 'title' => 'Our own page', 'published_at' => now()]);
        $this->get('/shop/cart')->assertOk()->assertSee('Our own page')->assertHeaderMissing('X-Robots-Tag');
        $this->get('/shop/checkout')->assertNotFound();
        $this->get('/shop/thanks')->assertNotFound();
        $this->add('COAT-M')->assertNotFound();
        $this->assertDatabaseCount('shop_carts', 0);

        // An administrator tries it with the test keys, and a person who may not change the shop does not.
        $this->signIn(false);
        $buy(false);
        $this->signIn();
        $buy(true);
        $this->add('COAT-M')->assertSessionHasNoErrors();
        $this->get('/shop/cart')->assertInertia(fn (Assert $page) => $page->component('modules/shop/site/cart')->has('lines', 1));
    }

    public function test_a_visitor_fills_and_changes_a_cart(): void
    {
        $coat = self::publicCoat();
        $this->get('/shop/cart')->assertOk()->assertCookieMissing(Cart::COOKIE)->assertInertia(fn (Assert $page) => $page->where('lines', [])->where('checkout', null));

        $this->from('/products/wool-coat?sku=COAT-M');
        $response = $this->add('COAT-M', 2)->assertRedirect('/products/wool-coat?sku=COAT-M')->assertInertiaFlash('sent', '/shop/cart/add')
            ->assertInertiaFlash('measured.name', 'cart_add')->assertInertiaFlash('measured.fields', ['sku' => 'COAT-M', 'quantity' => 2, 'value' => 10000, 'currency' => 'EUR']);
        $cookie = $response->getCookie(Cart::COOKIE);
        $this->assertNotNull($cookie);
        $this->assertSame([true, 'lax', 40], [$cookie->isHttpOnly(), $cookie->getSameSite(), strlen((string) $cookie->getValue())]);
        // The table does not hold what opens the cart.
        $this->assertSame(hash('sha256', (string) $cookie->getValue()), Cart::query()->sole()->token_hash);

        $line = CartLine::query()->sole();
        $this->get('/shop/cart')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex')->assertInertia(fn (Assert $page) => $page
            ->where('lines.0.quantity', 2)->where('lines.0.price', '€100.00')->where('lines.0.total', '€200.00')->where('lines.0.options.0.value', 'M')->where('total', '€200.00')->where('checkout', '/shop/checkout'));

        // The price is that of now, never one of before.
        self::price($coat, ['price' => 8000]);
        $this->get('/shop/cart')->assertInertia(fn (Assert $page) => $page->where('total', '€160.00'));

        $this->post('/shop/cart/lines', ['line' => $line->id, 'quantity' => 3])->assertRedirect('/shop/cart')->assertSessionHasNoErrors();
        $this->assertSame(3, $line->refresh()->quantity);
        $this->post('/shop/cart/lines', ['line' => $line->id, 'quantity' => 4])->assertSessionHasErrors(["lines.$line->id" => 'Only 3 left.']);
        $this->post('/shop/cart/lines', ['line' => $line->id, 'quantity' => 100])->assertSessionHasErrors('form');
        $this->add('COAT-M')->assertSessionHasErrors(['form' => 'Only 3 left.']);
        $this->add('COAT-L')->assertSessionHasErrors(['form' => 'This article is out of stock.']);
        $this->add('NOTHING')->assertSessionHasErrors('form');
        $this->add('COAT-M', 0)->assertSessionHasErrors('quantity');

        // Nobody reaches the cart of another.
        $token = $cookie->getValue();
        $this->someoneElse();
        $this->post('/shop/cart/lines', ['line' => $line->id, 'quantity' => 0]);
        $this->assertSame(3, $line->refresh()->quantity);
        $this->withCookie(Cart::COOKIE, (string) $token);

        // What cannot be bought any more stays, says why and stops the checkout.
        $coat->refresh()->write(['status' => 'draft'], $coat->revision, false);
        $this->get('/shop/cart')->assertInertia(fn (Assert $page) => $page->where('lines.0.problem', 'This article is no longer for sale.')->where('checkout', null));
        $this->get('/shop/checkout')->assertRedirect('/shop/cart');
        $this->post('/shop/cart/lines', ['line' => $line->id, 'quantity' => 0])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('shop_cart_lines', 0);
    }

    public function test_the_cart_speaks_the_language_of_the_page(): void
    {
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
        self::publicCoat(['translations' => ['it' => ['title' => 'Cappotto', 'description' => 'Caldo.', 'words' => ['Size' => 'Taglia']]]]);
        $this->add('COAT-M', 9, 'it')->assertSessionHasErrors(['form' => 'Pezzi rimasti: 3.']);
        $this->add('COAT-M', 1, 'it')->assertSessionHasNoErrors();
        $this->get('/it/shop/cart')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('lines.0.title', 'Cappotto')->where('lines.0.options.0', ['name' => 'Taglia', 'value' => 'M'])->where('words.title', 'Carrello')->where('checkout', '/it/shop/checkout')->where('action', '/it/shop/cart/lines'));
        $this->get('/fr/shop/cart')->assertNotFound();
    }

    public function test_a_refusal_on_the_page_of_a_product_keeps_the_variant(): void
    {
        $coat = self::publicCoat();
        $page = $coat->pathIn('en');
        $this->from("$page?sku=COAT-L")->add('COAT-L')->assertRedirect("$page?sku=COAT-L")->assertSessionHasErrors('form');
        $this->from('/')->add('COAT-L')->assertRedirect('/');
    }

    public function test_more_can_be_ordered_of_what_comes_later(): void
    {
        self::publicCoat(['variants' => [['sku' => 'COAT-M', 'options' => ['M'], 'stock' => 1, 'when_sold_out' => 'backorder', 'available_on' => '2027-04-01']]]);
        $this->add('COAT-M', 5)->assertSessionHasNoErrors();
        $this->get('/shop/cart')->assertInertia(fn (Assert $page) => $page->where('lines.0.problem', null)->where('lines.0.note', 'What is not there now is sent on April 1, 2027.'));
        $this->add('COAT-M', 95)->assertSessionHasErrors('form');
    }

    public function test_a_cart_ends_after_thirty_days_and_when_the_shop_is_turned_off(): void
    {
        self::publicCoat();
        $this->add('COAT-M');
        $this->travel(29)->days();
        Tidy::run();
        $this->get('/shop/cart')->assertInertia(fn (Assert $page) => $page->has('lines', 1));
        $this->travel(2)->days();
        $this->get('/shop/cart')->assertInertia(fn (Assert $page) => $page->has('lines', 0));
        Tidy::run();
        $this->assertDatabaseCount('shop_carts', 0);

        $this->add('COAT-M');
        app(ModuleSwitch::class)->turn('shop', false);
        $this->assertDatabaseCount('shop_carts', 0);
    }

    public function test_too_many_tries_are_refused_in_the_form(): void
    {
        self::publicCoat();

        for ($i = 0; $i < 60; $i++) {
            $this->post('/shop/cart/add', ['sku' => 'NOTHING', 'quantity' => 1]);
        }

        $this->add('COAT-M')->assertSessionHasErrors(['form' => 'Too many tries. Wait a minute, then try again.']);
    }
}
