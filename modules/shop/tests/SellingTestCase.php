<?php

namespace Narvi\Shop\Tests;

use App\Models\Integration;
use App\Models\Page;
use App\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Narvi\Payments\Providers;
use Narvi\Payments\Tests\PretendProvider;
use Narvi\Shop\Checkout\Cart;
use Narvi\Shop\Checkout\Way;
use Narvi\Shop\Checkout\Zone;
use Narvi\Shop\Mails\Mail;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Product;
use Narvi\Shop\Selling;
use Symfony\Component\HttpFoundation\Response;

require_once __DIR__.'/ShopTestCase.php';
require_once __DIR__.'/../../payments/tests/PretendProvider.php';

/**
 * A shop in which visitors can buy, with a provider that is only pretended.
 */
abstract class SellingTestCase extends ShopTestCase
{
    protected const array ADDRESS = ['name' => 'Anna Rossi', 'line1' => 'Via Roma 1', 'postcode' => '20121', 'city' => 'Milano', 'region' => 'mi'];

    /** To Italy and Germany, for free. */
    protected Way $courier;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://example.com']);
        Site::current()->save(['name' => 'Rossi', 'language' => 'en']);
        PretendProvider::reset();
        app(Providers::class)->add('pretend', PretendProvider::class);
        self::connect();
        // The schedule runs, also when a test travels.
        DB::table('shop_counters')->insert(['name' => Mail::LAST_RUN, 'value' => now()->addYears(20)->getTimestamp()]);
        $page = fn (string $title): int => Page::factory()->create(['title' => $title, 'path' => '/'.Str::slug($title)])->id;
        self::selling(['terms_page' => $page('Conditions'), 'privacy_page' => $page('Privacy'), 'withdrawal_page' => $page('Withdrawal')]);
        $this->courier = self::way(self::zone(['IT', 'DE']), ['price' => 0]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    protected static function selling(array $values = []): void
    {
        Selling::save([...Selling::current(), 'seller' => ['name' => 'Rossi srl', 'address' => "Via Po 1\nTorino", 'email' => 'shop@example.com'], 'country' => 'IT', ...$values]);
    }

    /**
     * @param  list<string>  $countries
     */
    protected static function zone(array $countries): Zone
    {
        return Zone::query()->create(['name' => implode(' ', $countries), 'countries' => $countries]);
    }

    /**
     * @param  Zone|null  $zone  null for a pickup
     * @param  array<string, mixed>  $values
     */
    protected static function way(?Zone $zone, array $values = []): Way
    {
        return Way::query()->create(['zone_id' => $zone?->id, 'kind' => $zone === null ? 'pickup' : 'delivery', 'names' => ['en' => $zone === null ? 'At the shop' : 'Courier', 'it' => $zone === null ? 'In negozio' : 'Corriere'], 'place' => $zone === null ? 'Via Po 1, 9 to 18' : null, ...$values]);
    }

    protected static function rate(string $country, int $home, int $rate): void
    {
        DB::table('shop_vat_rates')->insert(['country' => $country, 'home_rate' => $home, 'rate' => $rate, 'confirmed_at' => now()]);
    }

    protected static function connect(bool $isLive = true): void
    {
        Integration::query()->updateOrCreate(['name' => 'shop/pretend'], ['settings' => (object) ['environment' => $isLive ? 'live' : 'test'], 'connected_at' => now()]);
    }

    /**
     * @return TestResponse<Response>
     */
    protected function add(string $sku, int $quantity = 1, string $language = 'en'): TestResponse
    {
        $response = $this->post('/shop/cart/add', ['sku' => $sku, 'quantity' => $quantity, 'language' => $language]);

        if (($cookie = $response->getCookie(Cart::COOKIE)) !== null) {
            $this->withCookie(Cart::COOKIE, (string) $cookie->getValue());
        }

        return $response;
    }

    /** From now on another visitor asks. */
    protected function someoneElse(): void
    {
        $this->withCookie(Cart::COOKIE, 'nothing');
        $this->flushSession();
    }

    /**
     * What the form of the checkout sends, with what its page shows.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected function form(array $values = []): array
    {
        $chosen = ['country' => $values['country'] ?? 'IT', 'way' => $values['way'] ?? $this->courier->id];
        $page = $this->get('/shop/checkout?'.http_build_query($chosen))->assertOk();

        return ['email' => 'Anna@Example.com', ...$chosen, 'shipping' => self::ADDRESS, 'provider' => 'pretend', 'accept' => '1', 'seen' => $page->viewData('page')['props']['seen'], ...$values];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    protected function order(array $values = []): Order
    {
        $this->post('/shop/checkout', $this->form($values))->assertSessionHasNoErrors()->assertRedirectContains('https://pay.example.com/');

        return Order::query()->latest('id')->firstOrFail();
    }

    /**
     * The stock of each variant of a product.
     *
     * @return array<string, int>
     */
    protected static function stock(Product $product): array
    {
        return DB::table('shop_variants')->where('product_id', $product->id)->orderBy('id')->pluck('stock', 'sku')->all();
    }
}
