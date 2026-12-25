<?php

namespace Narvi\Shop\Tests;

use App\Site;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Payments\Money;
use Narvi\Shop\ListProducts;
use Narvi\Shop\Price;
use Narvi\Shop\Product;
use Narvi\Shop\SavePrices;
use Narvi\Shop\SaveProduct;
use Narvi\Shop\Shop;
use Narvi\Shop\Variant;
use Narvi\Shop\WaitingPrice;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__.'/ShopTestCase.php';

class PriceTest extends ShopTestCase
{
    /**
     * @param  list<array{0: string, 1: int, 2?: int|null, 3?: string|null, 4?: string|null, 5?: bool}>  $rows  since, price, sale price, from, until, public
     */
    #[DataProvider('histories')]
    public function test_the_earlier_price_is_the_lowest_of_the_thirty_days_before_the_reduction(array $rows, string $at, ?int $earlier): void
    {
        $prices = array_map(fn (array $row): Price => new Price([
            'since' => Date::parse($row[0]), 'price' => $row[1], 'sale_price' => $row[2] ?? null, 'currency' => 'EUR', 'is_public' => $row[5] ?? true,
            'sale_from' => isset($row[3]) ? Date::parse($row[3]) : null, 'sale_until' => isset($row[4]) ? Date::parse($row[4]) : null,
        ]), $rows);

        $this->assertSame($earlier, Price::earlier($prices, Date::parse($at), 30));
    }

    /**
     * @return array<string, array{list<array<int, mixed>>, string, int|null}>
     */
    public static function histories(): array
    {
        $sale = ['2027-03-01', 100, 80, '2027-03-01'];

        return [
            'no reduction' => [[['2027-01-01', 100]], '2027-03-01', null],
            'nobody was offered another price' => [[$sale], '2027-03-02', null],
            'one price for months' => [[['2026-01-01', 100], $sale], '2027-03-10', 100],
            'it rises for a day and then drops' => [[['2026-01-01', 80], ['2027-02-28', 100], $sale], '2027-03-01', 80],
            'lower more than thirty days before' => [[['2026-01-01', 70], ['2027-01-15', 100], $sale], '2027-03-10', 100],
            'lower for an hour inside them' => [[['2026-01-01', 100], ['2027-02-10 10:00', 60], ['2027-02-10 11:00', 100], $sale], '2027-03-10', 60],
            'lower until the thirtieth day' => [[['2026-01-01', 70], ['2027-01-30 00:00:01', 100], $sale], '2027-03-10', 70],
            'lower in a draft' => [[['2026-01-01', 100], ['2027-02-10', 60, null, null, null, false], ['2027-02-11', 100], $sale], '2027-03-10', 100],
            'a price that nobody could see at the moment' => [[['2026-01-01', 100], ['2027-03-01', 100, 80, '2027-03-01', null, false]], '2027-03-10', null],
            // The days count from when it began, and not from today.
            'a long reduction' => [[['2026-01-01', 100], $sale], '2027-06-10', 100],
            'its end moved, or the price without it' => [[['2026-01-01', 100], $sale, ['2027-05-01', 120, 80, '2027-03-01', '2027-07-01']], '2027-06-10', 100],
            'hidden for a moment' => [[['2026-01-01', 100], $sale, ['2027-03-05', 100, 80, '2027-03-01', null, false], ['2027-03-06', 100, 80, '2027-03-01']], '2027-03-10', 100],
            // Nobody was asked the 100 for ten months.
            'hidden for longer than the days' => [[['2026-01-01', 100], $sale, ['2027-03-05', 100, 80, '2027-03-01', null, false], ['2028-01-01', 90, 80, '2027-03-01']], '2028-01-02', null],
            'it grows' => [[['2026-01-01', 100], $sale, ['2027-03-05', 100, 70, '2027-03-01']], '2027-03-10', 80],
            'typed dates in the past do not count' => [[['2026-01-01', 80], ['2027-02-20', 100], ['2027-03-01', 100, 80, '2026-06-01']], '2027-03-10', 80],
            'planned, before it' => [[['2026-01-01', 100, 80, '2027-03-01', '2027-03-08']], '2027-02-28', null],
            'planned, during it' => [[['2026-01-01', 100, 80, '2027-03-01', '2027-03-08']], '2027-03-07', 100],
            'planned, after it' => [[['2026-01-01', 100, 80, '2027-03-01', '2027-03-08']], '2027-03-08', null],
            'another one soon after' => [[['2026-01-01', 100, 80, '2027-03-01', '2027-03-08'], ['2027-03-15', 100, 90, '2027-03-15']], '2027-03-16', 80],
        ];
    }

    public function test_an_amount_is_written_with_the_digits_of_its_currency(): void
    {
        $this->assertSame(['129.00', '0.05', '1290', '1.290', '129.00 EUR'], [
            Money::decimal(12900, 'EUR'), Money::decimal(5, 'EUR'), Money::decimal(1290, 'JPY'), Money::decimal(1290, 'KWD'), Money::text(12900, 'EUR'),
        ]);
    }

    public function test_each_price_that_visitors_could_see_is_kept(): void
    {
        $coat = self::coat();
        self::price($coat, ['price' => 9000]);
        $this->assertDatabaseCount('shop_prices', 0);
        self::price($coat, ['price' => 10000]);
        $coat->write(['status' => 'published'], $coat->revision, false);
        $this->travel(1)->days();
        self::price($coat, ['price' => 12000]);
        // The same price again, and a change of something else, are no change of it.
        self::price($coat, ['price' => 12000]);
        $coat->write(['title' => 'Coat'], $coat->revision, false);
        $this->travel(1)->days();
        $coat->write(['status' => 'draft'], $coat->revision, false);

        $this->assertSame(
            [['2027-03-01', 10000, true], ['2027-03-02', 12000, true], ['2027-03-03', 12000, false]],
            Variant::query()->firstWhere('sku', 'COAT-M')->prices->map(fn (Price $price): array => [$price->since->toDateString(), $price->price, $price->is_public])->all(),
        );
        $this->assertDatabaseCount('shop_prices', 6);
    }

    public function test_the_history_of_a_variant_that_was_taken_away_goes_on_when_it_comes_back(): void
    {
        $coat = self::publicCoat();
        $variants = $coat->variants->map->only(['sku', 'options'])->all();
        $this->travel(1)->days();
        $coat->write(['variants' => [$variants[0]]], $coat->revision, false);
        $this->travel(1)->days();
        $coat->write(['variants' => $variants], $coat->revision, false);

        $large = Variant::query()->firstWhere('sku', 'COAT-L');
        $this->assertSame([true, false, true], $large->prices->pluck('is_public')->all());
        $this->assertSame(10000, $large->price);
        $this->assertDatabaseCount('shop_variants', 2);
    }

    public function test_a_price_that_rises_for_a_day_and_drops_is_no_reduction(): void
    {
        $coat = self::publicCoat();
        $this->travel(40)->days();
        self::price($coat, ['price' => 12000]);
        $this->travel(1)->days();

        try {
            self::price($coat, ['sale_price' => 10000]);
            $this->fail('It was accepted.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('100.00 EUR', $exception->errors()['prices.0.sale_price'][0]);
        }

        $this->assertSame(['amount' => 12000, 'earlier' => null], array_intersect_key($coat->refresh()->variants[0]->offer(), ['amount' => 0, 'earlier' => 0]));

        // From 100 and not from 120, whatever the price without the reduction is.
        self::price($coat, ['sale_price' => 9000, 'sale_until' => '2027-04-21T00:00:00+02:00']);
        $offer = $coat->variants[0]->offer();
        $this->assertSame([9000, 10000, '2027-04-20T22:00:00+00:00'], [$offer['amount'], $offer['earlier'], $offer['until']->toIso8601String()]);

        $this->travelTo('2027-04-20 22:00:00');
        $this->assertSame([12000, null], [$coat->variants[0]->offer()['amount'], $coat->variants[0]->offer()['earlier']]);
        // It is over: another price does not bring it back.
        self::price($coat, ['price' => 13000]);
        $this->assertNull($coat->variants[0]->sale_price);
    }

    public function test_a_reduction_that_was_there_from_the_first_day_is_only_a_price(): void
    {
        $coat = self::coat();
        self::price($coat, ['price' => 10000, 'sale_price' => 8000]);
        $coat->write(['status' => 'published'], $coat->revision, false);

        $this->assertSame([8000, null], [$coat->refresh()->variants[0]->offer()['amount'], $coat->variants[0]->offer()['earlier']]);
    }

    public function test_a_planned_reduction_is_checked_for_its_first_day(): void
    {
        $coat = self::publicCoat();
        $this->travel(40)->days();
        self::price($coat, ['price' => 12000]);

        // Forty days later nobody remembers the 100.
        self::price($coat, ['sale_price' => 11000, 'sale_from' => '2027-05-20T00:00:00Z']);
        $this->assertSame(12000, $coat->variants[0]->offer()['amount']);
        $this->travelTo('2027-05-20 00:00:00');
        $this->assertSame([11000, 12000], [$coat->variants[0]->offer()['amount'], $coat->variants[0]->offer()['earlier']]);
    }

    public function test_an_administrator_changes_the_prices_in_the_panel(): void
    {
        $coat = self::coat();
        $address = "/admin/shop/products/$coat->id/prices";
        $sent = fn (array $values): array => ['revision' => $coat->refresh()->revision, 'prices' => [['sku' => 'COAT-M', ...$values]]];

        $this->signIn(false);
        $this->get($address)->assertInertia(fn (Assert $inertia) => $inertia->component('modules/shop/prices')->where('mayChange', false));
        $this->put($address, $sent(['price' => 100]))->assertForbidden();

        $this->signIn();
        $this->put($address, $sent(['price' => 12900, 'sale_price' => null, 'sale_from' => null, 'sale_until' => null]))->assertSessionHasNoErrors()->assertRedirect($address);
        $this->assertSame([12900, 'EUR', 2], [Variant::query()->firstWhere('sku', 'COAT-M')->price, Variant::query()->firstWhere('sku', 'COAT-M')->currency, $coat->refresh()->revision]);
        $this->get($address)->assertInertia(fn (Assert $inertia) => $inertia->where('product.price', ['from' => 12900, 'to' => 12900, 'currency' => 'EUR'])->where('variants.0.picture', $coat->pictures[0]['src']));
        $this->put($address, [...$sent(['price' => 1]), 'revision' => 1])->assertSessionHasErrors('revision');

        foreach ([
            'price' => ['price' => 0], 'sale_price' => ['price' => 100, 'sale_price' => 100],
            'sale_until' => ['price' => 100, 'sale_price' => 90, 'sale_until' => '2027-02-01T00:00:00Z'], 'sale_from' => ['price' => 100, 'sale_price' => 90, 'sale_from' => 'tomorrow'],
        ] as $field => $values) {
            $this->put($address, $sent($values))->assertSessionHasErrors("prices.0.$field");
        }

        foreach ([12.5, '100'] as $price) {
            $this->put($address, $sent(['price' => $price]))->assertSessionHasErrors('prices.0.price');
        }

        $other = self::coat(['title' => 'Other', 'variants' => [['sku' => 'OTHER', 'options' => ['M']]]]);
        $this->put("/admin/shop/products/$other->id/prices", $sent(['price' => 100]))->assertSessionHasErrors('revision');
    }

    public function test_an_agent_changes_prices_up_to_the_limit_and_a_person_confirms_the_others(): void
    {
        $coat = self::publicCoat();
        $row = fn (array $values): array => ['currency' => 'EUR', 'prices' => [['sku' => 'COAT-M', 'revision' => $coat->refresh()->revision, ...$values]]];
        $price = fn (): int => Variant::query()->firstWhere('sku', 'COAT-M')->price;

        $this->tool(SavePrices::class, [...$row(['price' => 11000]), 'dry_run' => true])->assertOk()->assertSee('"new":{"price":11000');
        $this->assertSame([10000, 0], [$price(), Price::query()->where('price', 11000)->count()]);
        $this->tool(SavePrices::class, $row(['price' => 12000]))->assertOk()->assertSee(['"old":{"price":10000', '"waits":false']);
        $this->assertSame(12000, $price());

        // More than 20%: the price, or what visitors pay with the reduction.
        $this->tool(SavePrices::class, $row(['price' => 14401]))->assertOk()->assertSee('"waits":true');
        $this->tool(SavePrices::class, $row(['sale_price' => 5000]))->assertOk()->assertSee('"waits":true');
        $this->assertSame([12000, 5000], [$price(), WaitingPrice::query()->sole()->sale_price]);
        $this->tool(ListProducts::class)->assertSee('"waits":true');

        $this->signIn(false);
        $address = "/admin/shop/products/$coat->id/prices";
        $this->post("$address/waiting", ['sku' => 'COAT-M'])->assertForbidden();
        $this->signIn();
        $seen = null;
        $this->get($address)->assertInertia(function (Assert $inertia) use (&$seen): void {
            $inertia->where('variants.0.waiting_price.sale_price', 5000)->where('variants.0.price', 12000);
            $seen = $inertia->toArray()['props']['variants'][0]['seen'];
        });
        // Not what an agent put in its place after the person read it.
        $this->tool(SavePrices::class, $row(['sale_price' => 100]))->assertOk();
        $this->post("$address/waiting", ['sku' => 'COAT-M', 'revision' => $coat->revision, 'seen' => $seen])->assertSessionHasErrors('seen');
        $this->tool(SavePrices::class, $row(['sale_price' => 5000]))->assertOk();
        $this->post("$address/waiting", ['sku' => 'COAT-M', 'revision' => $coat->revision, 'seen' => $seen])->assertSessionHasNoErrors();
        $this->assertSame([5000, 0], [Variant::query()->firstWhere('sku', 'COAT-M')->sale_price, WaitingPrice::query()->count()]);

        $this->tool(SavePrices::class, $row(['price' => 100000]))->assertOk();
        $this->delete("$address/waiting", ['sku' => 'COAT-M'])->assertSessionHasNoErrors();
        $this->delete("$address/waiting", ['sku' => 'COAT-M'])->assertSessionHasErrors('sku');
        $this->assertSame(12000, $price());

        // It takes it back.
        $this->tool(SavePrices::class, $row(['price' => 100000]))->assertOk();
        $this->tool(SavePrices::class, $row(['price' => 12000]))->assertOk()->assertSee('"waits":false');
        $this->assertDatabaseCount('shop_waiting_prices', 0);

        // What a person sets takes its place.
        $this->tool(SavePrices::class, $row(['price' => 100000]))->assertOk();
        self::price($coat, ['price' => 13000]);
        $this->assertDatabaseCount('shop_waiting_prices', 0);

        $this->tool(SavePrices::class, [...$row(['price' => 13000]), 'currency' => 'USD'])->assertHasErrors()->assertSee('EUR');
        $this->tool(SavePrices::class, ['currency' => 'EUR', 'prices' => [['sku' => 'NOTHING', 'revision' => 1, 'price' => 1]]])->assertHasErrors()->assertSee('NOTHING');
        $this->tool(SavePrices::class, ['currency' => 'EUR', 'prices' => [['sku' => 'COAT-M', 'revision' => 1, 'price' => 1]]])->assertHasErrors()->assertSee('conflict');
        $this->tool(SavePrices::class, $row(['price' => 130.5]))->assertHasErrors();
    }

    public function test_the_list_of_the_products_asks_for_the_price_that_waits(): void
    {
        $coat = self::publicCoat();
        $list = '/admin/shop/products';
        $this->tool(SavePrices::class, ['currency' => 'EUR', 'prices' => [['sku' => 'COAT-M', 'revision' => $coat->refresh()->revision, 'price' => 20000]]])->assertOk();

        $this->signIn(false);
        $this->get($list)->assertInertia(fn (Assert $inertia) => $inertia->where('mayChange', false)->where('asked.total', 1));
        $this->signIn();
        $asked = null;
        $this->get($list)->assertInertia(function (Assert $inertia) use ($coat, &$asked): void {
            $inertia->where('mayChange', true)->where('counts', fn ($counts): bool => $counts['price.waiting'] === 1)
                ->has('asked.prices', 1, fn (Assert $price) => $price->where('product.id', $coat->id)->where('sku', 'COAT-M')->where('now', 10000)->where('price', 20000)->etc());
            $asked = $inertia->toArray()['props']['asked']['prices'][0];
        });

        // The person stays where they answered.
        $this->from($list)->post("$list/$coat->id/prices/waiting", ['sku' => $asked['sku'], 'revision' => $asked['product']['revision'], 'seen' => $asked['seen']])->assertSessionHasNoErrors()->assertRedirect($list);
        $this->assertSame(20000, Variant::query()->firstWhere('sku', 'COAT-M')->price);
        $this->get($list)->assertInertia(fn (Assert $inertia) => $inertia->where('asked', ['total' => 0, 'prices' => []]));
    }

    public function test_an_agent_does_not_move_the_price_with_the_days_of_a_reduction(): void
    {
        $coat = self::publicCoat();
        self::price($coat, ['sale_price' => 5000, 'sale_from' => '2027-04-10T00:00:00Z']);
        $send = fn (array $values) => $this->tool(SavePrices::class, ['currency' => 'EUR', 'prices' => [['sku' => 'COAT-M', 'revision' => $coat->refresh()->revision, ...$values]]])->assertOk();

        $send(['sale_from' => '2027-03-01T10:00:00Z'])->assertSee('"waits":true');
        $send(['sale_until' => '2027-04-20T00:00:00Z'])->assertSee('"waits":true');
        $this->assertSame(10000, $coat->refresh()->variants[0]->amount());

        // During it, its end is a rise of 100%.
        $this->travelTo('2027-04-11 00:00:00');
        $send(['sale_until' => '2027-04-11T00:00:01Z'])->assertSee('"waits":true');

        // Within the limit the days are free.
        self::price($coat, ['sale_price' => null]);
        $this->travelTo('2027-06-01 00:00:00');
        self::price($coat, ['sale_price' => 9000]);
        $send(['sale_until' => '2027-06-20T00:00:00Z'])->assertSee('"waits":false');
    }

    public function test_where_a_person_publishes_every_public_price_waits(): void
    {
        $coat = self::publicCoat();
        $draft = self::coat(['title' => 'Draft', 'variants' => [['sku' => 'DRAFT', 'options' => ['M']]]]);
        Site::current()->save(['person_publishes' => true]);

        $this->tool(SavePrices::class, ['currency' => 'EUR', 'prices' => [
            ['sku' => 'COAT-M', 'revision' => $coat->refresh()->revision, 'price' => 10001], ['sku' => 'COAT-L', 'revision' => $coat->revision, 'price' => 10000], ['sku' => 'DRAFT', 'revision' => $draft->revision, 'price' => 500],
        ]])->assertOk();

        $this->assertSame([10000, null], [Variant::query()->firstWhere('sku', 'COAT-M')->price, Variant::query()->firstWhere('sku', 'DRAFT')->price]);
        $this->assertSame([500, 10001], WaitingPrice::query()->orderBy('price')->pluck('price')->all());
        $this->tool(SaveProduct::class, ['id' => $coat->id, 'revision' => $coat->revision, 'title' => 'Coat'])->assertHasErrors()->assertSee('person');
        $this->tool(SaveProduct::class, ['id' => $draft->id, 'revision' => $draft->refresh()->revision, 'status' => 'published'])->assertHasErrors()->assertSee('person');
        $this->tool(SaveProduct::class, ['id' => $draft->id, 'revision' => $draft->revision, 'title' => 'Better'])->assertOk();
    }

    public function test_many_small_steps_do_not_pass_the_limit(): void
    {
        $coat = self::publicCoat();
        $ask = fn (int $price) => $this->tool(SavePrices::class, ['currency' => 'EUR', 'prices' => [['sku' => 'COAT-M', 'revision' => $coat->refresh()->revision, 'price' => $price]]])->assertOk();

        $ask(11500)->assertSee('"waits":false');
        $ask(12000)->assertSee('"waits":false');
        $ask(12500)->assertSee('"waits":true');
        $this->assertSame(12000, $coat->refresh()->variants[0]->price);

        // Once a person confirmed it, the limit counts from there, and also from a price that a person saved again.
        $this->signIn();
        $this->confirmPrices($coat);
        $this->assertSame(12500, $coat->refresh()->variants[0]->price);
        $ask(15000)->assertSee('"waits":false');
        self::price($coat, ['price' => 15000]);
        $ask(18000)->assertSee('"waits":false');
        $ask(18001)->assertSee('"waits":true');
    }

    public function test_a_draft_with_a_price_that_nobody_confirmed_is_not_published(): void
    {
        $coat = self::coat();
        $this->tool(SavePrices::class, ['currency' => 'EUR', 'prices' => array_map(fn (string $sku): array => ['sku' => $sku, 'revision' => $coat->revision, 'price' => 1], ['COAT-M', 'COAT-L'])])->assertOk()->assertSee('"waits":true');
        $this->tool(SaveProduct::class, ['id' => $coat->id, 'revision' => $coat->refresh()->revision, 'status' => 'published'])->assertHasErrors()->assertSee('An administrator confirms it');

        $this->signIn();
        $this->confirmPrices($coat);
        $this->tool(SaveProduct::class, ['id' => $coat->id, 'revision' => $coat->refresh()->revision, 'status' => 'published'])->assertOk();
        $this->assertNotNull($coat->refresh()->published_at);
    }

    public function test_many_prices_change_all_or_none(): void
    {
        $coat = self::publicCoat();
        $revision = $coat->refresh()->revision;

        $this->tool(SavePrices::class, ['currency' => 'EUR', 'prices' => [
            ['sku' => 'COAT-M', 'revision' => $revision, 'price' => 11000], ['sku' => 'COAT-L', 'revision' => $revision, 'sale_price' => 10000],
        ]])->assertHasErrors()->assertSee('prices.1.sale_price');
        $this->assertSame([10000, $revision], [$coat->refresh()->variants[0]->price, $coat->revision]);

        $this->tool(SavePrices::class, ['currency' => 'EUR', 'prices' => [
            ['sku' => 'COAT-M', 'revision' => $revision, 'price' => 11000], ['sku' => 'COAT-L', 'revision' => $revision, 'price' => 11000],
        ]])->assertOk();
        $this->assertSame($revision + 1, $coat->refresh()->revision);
    }

    public function test_the_settings_of_the_shop(): void
    {
        $this->signIn(false);
        $this->get('/admin/shop/settings')->assertForbidden();
        $this->signIn();
        $this->put('/admin/shop/settings', ['currency' => 'CHF', 'price_days' => 60, 'price_limit' => null, 'timezone' => 'Europe/Zurich'])->assertSessionHasNoErrors();
        $this->assertSame(['currency' => 'CHF', 'price_days' => 60, 'price_limit' => null, 'timezone' => 'Europe/Zurich'], Shop::settings());
        $this->put('/admin/shop/settings', ['currency' => 'francs', 'price_days' => 0, 'price_limit' => -1, 'timezone' => 'Mars'])->assertSessionHasErrors(['currency', 'price_days', 'price_limit', 'timezone']);

        // Without a limit an agent changes any price.
        $coat = self::publicCoat();
        $this->put('/admin/shop/settings', ['currency' => 'EUR', 'price_days' => 60, 'price_limit' => null, 'timezone' => 'UTC'])->assertSessionHasErrors('currency');
        $this->tool(SavePrices::class, ['currency' => 'CHF', 'prices' => [['sku' => 'COAT-M', 'revision' => $coat->refresh()->revision, 'price' => 1]]])->assertOk()->assertSee('"waits":false');
        $this->assertFalse(Shop::sells());
        $this->assertSame(1, Product::query()->sole()->variants[0]->price);
    }

    /**
     * As an administrator does it who looks at each price.
     */
    private function confirmPrices(Product $product): void
    {
        foreach ($product->refresh()->variants as $index => $variant) {
            $seen = null;
            $this->get("/admin/shop/products/$product->id/prices")->assertInertia(function (Assert $page) use ($index, &$seen): void {
                $seen = $page->toArray()['props']['variants'][$index]['seen'];
            });

            if ($seen !== null) {
                $this->post("/admin/shop/products/$product->id/prices/waiting", ['sku' => $variant->sku, 'revision' => $product->refresh()->revision, 'seen' => $seen])->assertSessionHasNoErrors();
            }
        }
    }
}
