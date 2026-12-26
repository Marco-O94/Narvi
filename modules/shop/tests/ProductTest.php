<?php

namespace Narvi\Shop\Tests;

use App\Models\Media;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\User;
use App\Rules\PagePath;
use App\Rules\RedirectPath;
use App\Site;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Shop\Category;
use Narvi\Shop\GetProduct;
use Narvi\Shop\ListProducts;
use Narvi\Shop\Price;
use Narvi\Shop\Product;
use Narvi\Shop\SavePrices;
use Narvi\Shop\SaveProduct;
use Narvi\Shop\Variant;

require_once __DIR__.'/ShopTestCase.php';

class ProductTest extends ShopTestCase
{
    public function test_a_person_describes_a_product_and_publishes_it(): void
    {
        $this->signIn();
        Category::query()->create(['name' => 'Coats', 'slug' => 'coats']);
        $variant = ['gtin' => '4006381333931', 'mpn' => 'W-1', 'picture' => null, 'stock' => 3, 'when_sold_out' => 'stop', 'available_on' => null, 'measure' => null, 'measure_unit' => null];
        $sent = [
            'title' => 'Wool coat', 'slug' => null, 'code' => null, 'description' => "Warm.\nVery.", 'brand' => 'Acme', 'condition' => 'new', 'category' => 'coats',
            'options' => [['name' => 'Size', 'kind' => 'size']], 'details' => ['gender' => 'unisex', 'material' => 'Wool', 'color' => null], 'pictures' => [['src' => self::picture('picture1'), 'alt' => 'A coat']],
            'vat_rate' => 2200, 'manufacturer' => 'Acme, Rome', 'responsible_person' => null, 'warnings' => null, 'translations' => [], 'status' => 'draft',
            'variants' => [['sku' => 'COAT-M', 'options' => ['M'], ...$variant], ['sku' => 'COAT-L', 'options' => ['L'], ...$variant, 'stock' => 0]],
        ];

        $this->post('/admin/shop/products', $sent)->assertSessionHasNoErrors();
        $coat = Product::query()->sole();
        $this->assertSame(['WOOL-COAT', 'wool-coat', 1, ['material' => 'Wool', 'gender' => 'unisex']], [$coat->code, $coat->slug, $coat->revision, $coat->details]);

        $this->get("/admin/shop/products/$coat->id")->assertInertia(fn (Assert $inertia) => $inertia->component('modules/shop/product')
            ->where('product.variants.0.sku', 'COAT-M')->where('product.variants.1.availability', 'out_of_stock')->where('product.category', 'coats')->where('product.path', '/products/wool-coat')
            ->where('head', ['id' => $coat->id, 'title' => 'Wool coat', 'code' => 'WOOL-COAT', 'revision' => 1, 'path' => '/products/wool-coat', 'published' => false, 'picture' => self::picture('picture1'), 'price' => null, 'waiting' => 0, 'problems' => 0]));
        $this->get('/admin/shop/products/create')->assertInertia(fn (Assert $inertia) => $inertia->where('head', null));

        // Nothing changed.
        $this->put("/admin/shop/products/$coat->id", [...$sent, 'revision' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, $coat->refresh()->revision);

        // Not public without a price, and a public one keeps what it needs.
        $this->put("/admin/shop/products/$coat->id", [...$sent, 'revision' => 1, 'status' => 'published'])->assertSessionHasErrors('variants.0.price');
        self::price($coat, ['price' => 12900]);
        $this->put("/admin/shop/products/$coat->id", [...$sent, 'revision' => 2, 'status' => 'published'])->assertSessionHasNoErrors();
        $this->put("/admin/shop/products/$coat->id", [...$sent, 'revision' => 2, 'title' => 'Other'])->assertSessionHasErrors('revision');

        foreach (['description' => null, 'pictures' => [], 'vat_rate' => null] as $field => $value) {
            $this->put("/admin/shop/products/$coat->id", [...$sent, 'revision' => 3, 'status' => 'published', $field => $value])->assertSessionHasErrors($field);
        }

        $this->assertSame(['Wool coat', 3], [$coat->refresh()->title, $coat->revision]);
    }

    public function test_what_does_not_fit_is_refused(): void
    {
        $coat = self::coat();
        $m = ['sku' => 'COAT-M', 'options' => ['M']];

        foreach ([
            'variants.0.gtin' => ['variants' => [[...$m, 'gtin' => '4006381333932']]],
            'variants.0.options' => ['variants' => [['sku' => 'COAT-M', 'options' => []]]],
            'variants.1.options' => ['variants' => [$m, ['sku' => 'COAT-L', 'options' => ['m']]]],
            'variants.1.sku' => ['variants' => [$m, ['sku' => 'coat-m', 'options' => ['L']]]],
            'variants.0.sku' => ['variants' => [['sku' => 'COAT M', 'options' => ['M']]]],
            'variants.0.available_on' => ['variants' => [[...$m, 'when_sold_out' => 'preorder']]],
            'variants.0.measure' => ['variants' => [[...$m, 'measure' => 5]]],
            'variants.0.stock' => ['variants' => [[...$m, 'stock' => -1]]],
            'variants.0' => ['variants' => [[...$m, 'price' => 100]]],
            'variants' => ['variants' => []],
            'options.1.kind' => ['options' => [['name' => 'A', 'kind' => 'size'], ['name' => 'B', 'kind' => 'size']]],
            'details.gender' => ['details' => ['gender' => 'robot']],
            'code' => ['code' => 'OTHER'],
            'title' => ['title' => null],
            'category' => ['category' => 'nothing'],
            'pictures.0.src' => ['pictures' => [['src' => 'https://example.com/a.jpg']]],
            'translations' => ['translations' => ['fr' => ['title' => 'Manteau']]],
        ] as $field => $values) {
            $this->signIn();
            $this->put("/admin/shop/products/$coat->id", ['revision' => 1, ...$values])->assertSessionHasErrors($field);
        }

        $this->assertSame(1, $coat->refresh()->revision);
    }

    public function test_a_code_is_never_used_again(): void
    {
        $coat = self::coat();
        $coat->write(['variants' => [['sku' => 'COAT-M', 'options' => ['M']]]], 1, false);

        foreach (['COAT-L', 'coat-l', 'COAT-M'] as $code) {
            try {
                self::coat(['title' => 'Another', 'code' => "A-$code", 'variants' => [['sku' => $code, 'options' => ['M']]]]);
                $this->fail("$code was accepted.");
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('variants.0.sku', $exception->errors());
            }
        }

        // Nor after the product is gone, and then not its address either.
        $coat->removeAt($coat->revision);
        $this->assertThrows(fn () => self::coat(['code' => 'NEW', 'variants' => [['sku' => 'NEW', 'options' => ['M']]]]), ValidationException::class);
        $this->assertThrows(fn () => self::coat(['slug' => 'new', 'code' => 'wool-coat', 'variants' => [['sku' => 'NEW', 'options' => ['M']]]]), ValidationException::class);
        $this->assertDatabaseCount('shop_variants', 2);
        $this->assertThrows(fn () => Variant::query()->sole()->update(['sku' => 'ELSE']), \LogicException::class);
    }

    public function test_the_digits_of_a_gtin(): void
    {
        foreach (['4006381333931' => true, '036000291452' => true, '96385074' => true, '10614141000415' => true, '4006381333930' => false, '0000000000000' => false, '123' => false, 'abcdefgh' => false] as $gtin => $isValid) {
            $this->assertSame($isValid, Product::isGtin((string) $gtin), (string) $gtin);
        }
    }

    public function test_the_old_address_of_a_public_product_leads_to_it(): void
    {
        $coat = self::publicCoat();
        $coat->write(['slug' => 'winter-coat'], $coat->revision, false);
        $coat->write(['slug' => 'best-coat'], $coat->revision, false);

        foreach (['wool-coat', 'winter-coat', 'best-coat'] as $slug) {
            $this->assertSame('/products/best-coat', Product::at('en', $slug)?->pathIn('en'), $slug);
        }

        // Another product takes an old address, and a product its own.
        $other = self::publicCoat(['title' => 'Other', 'slug' => 'wool-coat', 'code' => 'OTHER', 'variants' => [['sku' => 'OTHER', 'options' => ['M']]]]);
        $this->assertTrue(Product::at('en', 'wool-coat')->is($other));
        $coat->write(['slug' => 'winter-coat'], $coat->revision, false);
        $this->assertSame(['/products/winter-coat', '/products/winter-coat'], [Product::at('en', 'best-coat')->pathIn('en'), Product::at('en', 'winter-coat')->pathIn('en')]);
        $this->assertTrue(Product::at('en', 'wool-coat')->is($other));

        // While it is a draft nobody finds it. An address that nobody knew is forgotten, and one that visitors knew is not.
        $coat->write(['status' => 'draft'], $coat->revision, false);
        $this->assertNull(Product::at('en', 'winter-coat'));
        $coat->write(['slug' => 'secret'], $coat->revision, false);
        $coat->write(['slug' => 'warm-coat', 'status' => 'published'], $coat->revision, false);
        $this->get('/products/winter-coat')->assertRedirect('/products/warm-coat');
        $this->get('/products/secret')->assertNotFound();

        // Also after it was deleted.
        $coat->removeAt($coat->revision);
        $coat->restoreAt($coat->revision);
        $coat->refresh()->write(['slug' => 'new-coat', 'status' => 'published'], $coat->revision, false);
        $this->assertSame('/products/new-coat', Product::at('en', 'warm-coat')?->pathIn('en'));
    }

    public function test_a_draft_takes_no_address_that_visitors_know(): void
    {
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
        $coat = self::publicCoat(['translations' => ['it' => ['title' => 'Cappotto', 'description' => 'Caldo.']]]);
        $coat->write(['slug' => 'winter-coat', 'translations' => ['it' => ['slug' => 'cappotto-lana']]], $coat->revision, false);
        $other = self::coat(['code' => 'OTHER', 'variants' => [['sku' => 'OTHER', 'options' => ['M']]], 'translations' => ['it' => ['title' => 'Cappotto', 'description' => 'Altro.']]]);

        $this->get('/products/wool-coat')->assertRedirect('/products/winter-coat');
        $this->get('/it/products/cappotto')->assertRedirect('/it/products/cappotto-lana');

        self::price($other, ['price' => 100]);
        $other->write(['status' => 'published'], $other->revision, false);
        $this->get('/products/wool-coat')->assertOk();
        $this->get('/it/products/cappotto')->assertOk();
    }

    public function test_a_new_variant_of_a_public_product_waits_for_its_price(): void
    {
        $coat = self::publicCoat(['options' => [], 'variants' => [['sku' => 'COAT-M']]]);
        $this->tool(SaveProduct::class, ['id' => $coat->id, 'revision' => $coat->revision, 'options' => [['name' => 'Size', 'kind' => 'size']], 'variants' => [['sku' => 'COAT-M', 'options' => ['M']], ['sku' => 'COAT-XL', 'options' => ['XL'], 'stock' => 5]]])->assertOk()->assertSee('COAT-XL has no price');

        // Until then the page is that of a product with one variant.
        $this->assertSame(['COAT-M'], $coat->refresh()->sold()->pluck('sku')->all());
        $this->get('/products/wool-coat?sku=COAT-XL')->assertInertia(fn (Assert $inertia) => $inertia->where('blocks.0.children.0.data.event.sku', 'COAT-M')->missing('blocks.0.children.0.data.variants'));
        $this->assertSame('/products/wool-coat', $coat->variants[0]->pathIn('en'));

        // Nobody looked at the price of an agent, and visitors would pay it at once.
        $row = ['sku' => 'COAT-XL', 'revision' => $coat->revision, 'price' => 1];
        $this->tool(SavePrices::class, ['currency' => 'EUR', 'prices' => [$row]])->assertOk()->assertSee('"waits":true');
        Price::change([[...$row, 'price' => 12000]], byAgent: false);
        $this->assertSame(['COAT-M', 'COAT-XL'], $coat->refresh()->sold()->pluck('sku')->all());
        $this->get('/products/wool-coat?sku=COAT-XL')->assertInertia(fn (Assert $inertia) => $inertia->where('blocks.0.children.0.data.event.sku', 'COAT-XL')->has('blocks.0.children.0.data.variants', 2));

        // The last one with a price stays, and a draft is published whole.
        $this->assertThrows(fn () => $coat->write(['variants' => [['sku' => 'COAT-S', 'options' => ['S']]]], $coat->revision, false), ValidationException::class);
        $coat->refresh()->write(['status' => 'draft', 'variants' => [['sku' => 'COAT-M', 'options' => ['M']], ['sku' => 'COAT-S', 'options' => ['S']]]], $coat->revision, false);
        $this->assertThrows(fn () => $coat->write(['status' => 'published'], $coat->revision, false), ValidationException::class);
    }

    public function test_a_product_has_at_most_two_hundred_variants(): void
    {
        $rows = fn (int $from, int $to): array => array_map(fn (int $number): array => ['sku' => "C-$number", 'options' => ["$number"]], range($from, $to));
        $coat = self::coat(['variants' => $rows(1, 199)]);
        $this->tool(SaveProduct::class, ['id' => $coat->id, 'revision' => 1, 'variants' => $rows(200, 201)])->assertHasErrors()->assertSee('at most 200');
        $this->tool(SaveProduct::class, ['id' => $coat->id, 'revision' => 1, 'variants' => $rows(200, 200)])->assertOk();
    }

    public function test_a_page_and_a_redirect_can_have_an_address_that_no_product_has(): void
    {
        config(['app.url' => 'https://example.com']);
        self::publicCoat();
        $isFree = fn (string $path): bool => validator(['path' => $path], ['path' => [new PagePath]])->passes();
        $this->assertSame([true, true, true, false, false], array_map($isFree, ['/products/size-guide', '/en/products/x', '/products/category/none', '/products/wool-coat', '/admin/shop/products']));
        $this->assertTrue(validator(['path' => '/products/old-coat'], ['path' => [new RedirectPath]])->passes());

        Page::factory()->create(['path' => '/products/size-guide', 'published_at' => now()]);
        $this->get('/products/size-guide')->assertOk();
        Redirect::add('/products/old-coat', '/products/size-guide');
        $this->get('/products/old-coat')->assertRedirect('/products/size-guide');
    }

    public function test_a_product_in_two_languages_is_one_product(): void
    {
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
        $coat = self::publicCoat(['details' => ['material' => 'Wool'], 'translations' => ['it' => ['title' => 'Cappotto', 'description' => 'Caldo.', 'words' => ['Size' => 'Taglia', 'M' => 'Media', 'Wool' => 'Lana', 'L' => null]]]]);
        $medium = $coat->variants[0];

        $this->assertSame(['/products/wool-coat?sku=COAT-M', '/it/products/cappotto?sku=COAT-M'], [$medium->pathIn('en'), $medium->pathIn('it')]);
        $this->assertSame(['Wool coat, M', 'Cappotto, Media', 'Cappotto, L'], [$medium->titleIn('en'), $medium->titleIn('it'), $coat->variants[1]->titleIn('it')]);
        $this->assertSame(['material' => 'Lana', 'size' => 'Media'], $medium->detailsIn('it'));
        $this->assertSame('Caldo.', $coat->textsIn('it')['description']);
        $this->assertTrue(Product::at('it', 'cappotto')->is($coat));
        $this->assertNull(Product::at('it', 'wool-coat'));

        // What is left out stays, and an old address stays in its language.
        $coat->write(['translations' => ['it' => ['slug' => 'cappotto-lana']]], $coat->revision, false);
        $this->assertSame(['Cappotto', 'Media'], [$coat->textsIn('it')['title'], $coat->word('M', 'it')]);
        $this->assertSame('/it/products/cappotto-lana', Product::at('it', 'cappotto')->pathIn('it'));

        $this->assertThrows(fn () => $coat->fresh()->write(['translations' => ['it' => ['description' => null]]], $coat->revision, false), ValidationException::class);
        $coat->refresh()->write(['translations' => ['it' => null]], $coat->revision, false);
        $this->assertNull($coat->pathIn('it'));
        $this->assertSame(0, Product::publicIn('it')->count());
        $this->assertSame(1, Product::publicIn('en')->count());
    }

    public function test_who_wrote_a_text_is_remembered(): void
    {
        $coat = self::coat();
        $flags = fn (): array => [$coat->refresh()->title_by_ai, $coat->description_by_ai];
        $this->tool(SaveProduct::class, ['id' => $coat->id, 'revision' => 1, 'title' => 'Wool coat', 'description' => 'Very warm.'])->assertOk()->assertStructuredContentPaths(['revision' => 2, 'product.revision' => 2]);
        $this->assertSame([false, true], $flags());
        $this->tool(SaveProduct::class, ['id' => $coat->id, 'revision' => 2, 'title' => 'The coat', 'written_by' => 'person'])->assertOk();
        $this->assertSame([false, true], $flags());

        // Saved again as it is, it is still that of the AI. Rewritten, it is that of the person.
        $coat->write(['description' => 'Very warm.', 'brand' => 'Acme'], 3, false);
        $this->assertSame([false, true], $flags());
        $coat->write(['description' => 'Warm.'], 4, false);
        $this->assertSame([false, false], $flags());

        // A person who had an AI write it says so in the panel, also in another language. An agent has "written_by" for that.
        Site::current()->save(['language' => 'en', 'languages' => (object) ['it' => (object) []]]);
        $this->signIn();
        $all = ['title' => 'Wool coat', 'slug' => 'wool-coat', 'options' => [['name' => 'Size', 'kind' => 'size']], 'variants' => [['sku' => 'COAT-M', 'options' => ['M'], 'stock' => 1], ['sku' => 'COAT-L', 'options' => ['L'], 'stock' => 0]]];
        $this->put("/admin/shop/products/$coat->id", [...$all, 'revision' => 5, 'description' => 'Warm.', 'description_by_ai' => true, 'title_by_ai' => false, 'translations' => ['it' => ['title' => 'Cappotto', 'title_by_ai' => true, 'description' => '', 'description_by_ai' => true]]])->assertSessionHasNoErrors();
        $this->assertSame([false, true], $flags());
        $this->assertSame([true, false], [$coat->textsIn('it')['title_by_ai'] ?? null, $coat->textsIn('it')['description_by_ai'] ?? null]);
        $this->tool(SaveProduct::class, ['id' => $coat->id, 'revision' => 6, 'description_by_ai' => false]);
        $this->assertSame([false, true], $flags());
    }

    public function test_the_stock_says_what_is_available(): void
    {
        $variant = new Variant(['stock' => 1, 'when_sold_out' => 'preorder', 'available_on' => '2027-03-10']);
        $this->assertSame('in_stock', $variant->availability());
        $variant->stock = 0;
        $this->assertSame('preorder', $variant->availability());
        $this->travelTo('2027-03-10 00:00:00');
        $this->assertSame('out_of_stock', $variant->availability());
    }

    public function test_the_price_per_unit(): void
    {
        $this->assertSame(['amount' => 1332, 'unit' => 'l'], (new Variant(['measure' => 750, 'measure_unit' => 'ml']))->perUnit(999));
        $this->assertSame(['amount' => 500, 'unit' => 'kg'], (new Variant(['measure' => 2, 'measure_unit' => 'kg']))->perUnit(999));
        $this->assertNull((new Variant)->perUnit(999));
    }

    public function test_the_list_finds_and_filters(): void
    {
        $this->signIn(false);
        $coat = self::publicCoat(['category' => Category::query()->create(['name' => 'Coats', 'slug' => 'coats'])->slug, 'brand' => 'Acme']);
        $hat = self::coat(['title' => 'Hat', 'variants' => [['sku' => 'HAT-1', 'options' => ['M'], 'stock' => 5, 'gtin' => '96385074']]]);
        $gone = self::coat(['title' => 'Scarf', 'variants' => [['sku' => 'SCARF', 'options' => ['M']]]]);
        $gone->removeAt(1);

        foreach ([
            '' => ['Hat', 'Wool coat'], '?search=coat-l' => ['Wool coat'], '?search=acme' => ['Wool coat'], '?search=9638' => ['Hat'], '?search=scarf' => [], '?state=draft' => ['Hat'],
            '?state=published' => ['Wool coat'], '?state=deleted' => ['Scarf'], '?category=coats' => ['Wool coat'], '?stock=sold_out' => ['Wool coat'], '?price=none' => ['Hat'], '?price=waiting' => [],
            '?state=wrong&category[]=x&stock[a]=1' => ['Hat', 'Wool coat'], '?state=draft&search=coat' => [],
        ] as $query => $titles) {
            $this->get("/admin/shop/products$query")->assertOk()->assertInertia(fn (Assert $inertia) => $inertia->component('modules/shop/products')
                ->where('products.data', fn ($rows): bool => $rows->pluck('title')->all() === $titles));
        }

        $this->get('/admin/shop/products?state=published')->assertInertia(fn (Assert $inertia) => $inertia
            ->where('products.data.0.price', ['from' => 10000, 'to' => 10000, 'currency' => 'EUR'])->where('products.data.0.stock', 3)->where('filters', ['state' => 'published']));
        $this->get('/admin/shop/products?price=sale')->assertInertia(fn (Assert $inertia) => $inertia->where('products.data', [])->where('counts', fn ($counts): bool => $counts->all() === [
            'all' => 2, 'state.published' => 1, 'state.draft' => 1, 'price.sale' => 0, 'stock.none' => 0, 'stock.sold_out' => 1, 'price.waiting' => 0, 'price.none' => 1, 'state.deleted' => 1,
        ]));
        self::price($coat, ['price' => 10000, 'sale_price' => 9000]);
        $this->get('/admin/shop/products?price=sale')->assertInertia(fn (Assert $inertia) => $inertia->where('products.data.0.title', 'Wool coat')->where('products.data.0.on_sale', true)->where('products.total', 1));
        Variant::query()->update(['stock' => 0]);
        $this->get('/admin/shop/products?stock=none')->assertInertia(fn (Assert $inertia) => $inertia->where('products.total', 2));
        Variant::query()->where('sku', 'HAT-1')->update(['stock' => 5]);
        $this->tool(ListProducts::class, ['search' => 'hat-1', 'status' => 'draft'])->assertOk()->assertStructuredContent([
            'products' => [['id' => $hat->id, 'code' => 'HAT', 'title' => 'Hat', 'path' => '/products/hat', 'status' => 'draft', 'category' => null, 'variants' => [
                ['sku' => 'HAT-1', 'options' => ['M'], 'stock' => 5, 'availability' => 'in_stock', 'price' => null, 'sale_price' => null, 'waits' => false],
            ], 'revision' => 1]],
            'total' => 1, 'page' => 1, 'next_page' => null, 'currency' => 'EUR', 'categories' => [['slug' => 'coats', 'name' => 'Coats']],
        ]);
        $this->tool(ListProducts::class, ['category' => 'nothing'])->assertHasErrors();
        $this->assertNotNull($coat->category_id);
    }

    public function test_a_deleted_product_comes_back_as_a_draft(): void
    {
        $this->signIn(false);
        $coat = self::publicCoat();
        $this->delete("/admin/shop/products/$coat->id", ['revision' => 1])->assertSessionHasErrors('revision');
        $this->delete("/admin/shop/products/$coat->id", ['revision' => $coat->revision])->assertSessionHasNoErrors();
        $this->assertSame(0, Product::public()->count());
        $this->get("/admin/shop/products/$coat->id")->assertNotFound();
        $this->assertFalse($coat->variants[0]->prices()->reorder('id', 'desc')->firstOrFail()->is_public);

        $this->post("/admin/shop/products/$coat->id/restore", ['revision' => $coat->revision + 1])->assertSessionHasNoErrors();
        $this->assertNull($coat->refresh()->published_at);
        $this->assertSame(2, $coat->variants->count());
    }

    public function test_a_picture_of_a_product_is_not_deleted_from_the_library(): void
    {
        Storage::fake('public');
        $this->signIn();
        $coat = self::coat(['variants' => [['sku' => 'COAT-M', 'options' => ['M'], 'picture' => self::picture('coat-medium')]]]);

        foreach (['picture1', 'coat-medium'] as $name) {
            $this->delete('/admin/media/'.Media::query()->firstWhere('path', "media/$name.jpg")->id)->assertSessionHasErrors('usages/0');
        }

        // A deleted product can come back.
        $deleted = self::coat(['title' => 'Hat', 'options' => [], 'variants' => [['sku' => 'HAT']]]);
        $deleted->removeAt(1);
        $this->delete('/admin/media/'.Media::query()->firstWhere('path', 'media/picture1.jpg')->id)->assertSessionHasErrors(['usages/0' => 'The deleted product "Hat" uses this image.', 'usages/1' => 'The product "Wool coat" uses this image.'])
            ->assertInertiaFlash('usedAt', ['usages/1' => "/admin/shop/products/$coat->id"]);
        $deleted->variants()->withTrashed()->forceDelete();
        $deleted->forceDelete();

        $coat->write(['pictures' => []], 1, false);
        $this->delete('/admin/media/'.Media::query()->firstWhere('path', 'media/picture1.jpg')->id)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('media', ['path' => 'media/picture1.jpg']);
    }

    public function test_a_person_manages_the_categories(): void
    {
        $this->signIn(false);
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
        $sent = ['name' => 'Winter coats', 'slug' => '', 'names' => ['it' => 'Cappotti'], 'google_category' => '5598'];
        $this->post('/admin/shop/categories', $sent)->assertSessionHasNoErrors();
        $this->post('/admin/shop/categories', $sent)->assertSessionHasErrors('slug');
        $this->post('/admin/shop/categories', [...$sent, 'slug' => 'b', 'names' => ['fr' => 'Manteaux']])->assertSessionHasErrors('names');
        $category = Category::query()->sole();
        $this->assertSame(['winter-coats', 'Cappotti', 'Winter coats'], [$category->slug, $category->nameIn('it'), $category->nameIn('en')]);

        $coat = self::coat(['category' => 'winter-coats']);
        $this->put("/admin/shop/categories/$category->id", [...$sent, 'slug' => 'winter-coats', 'names' => ['it' => null], 'revision' => 1])->assertSessionHasNoErrors();
        $this->put("/admin/shop/categories/$category->id", [...$sent, 'slug' => 'winter-coats', 'revision' => 1])->assertSessionHasErrors('revision');
        $this->get('/admin/shop/categories')->assertInertia(fn (Assert $inertia) => $inertia->where('categories.data.0.products', 1)->where('categories.data.0.revision', 2));
        $this->delete("/admin/shop/categories/$category->id")->assertSessionHasNoErrors();
        $this->assertNull($coat->refresh()->category_id);
    }

    public function test_an_agent_adds_and_changes_a_product(): void
    {
        $sent = ['title' => ' Wool coat ', 'options' => [['name' => 'Size']], 'variants' => [['sku' => 'COAT-M', 'options' => ['M'], 'stock' => 2], ['sku' => 'COAT-L', 'options' => ['L']]]];

        $this->tool(SaveProduct::class, [...$sent, 'dry_run' => true])->assertOk()->assertSee(['"id":null', '"code":"WOOL-COAT"', 'A public product needs a picture.']);
        $this->assertDatabaseCount('shop_products', 0);
        $this->tool(SaveProduct::class, ['title' => 'Coat'])->assertHasErrors()->assertSee('/variants');
        $this->tool(SaveProduct::class, $sent)->assertOk();
        $coat = Product::query()->sole();
        $this->assertSame(['Wool coat', true], [$coat->title, $coat->title_by_ai]);

        // One variant is changed, and the other stays.
        $this->tool(SaveProduct::class, ['id' => $coat->id, 'revision' => 1, 'variants' => [['sku' => 'COAT-M', 'mpn' => 'X'], ['sku' => 'COAT-S', 'options' => ['S']]]])->assertOk();
        $this->assertSame([['COAT-M', 2, 'X'], ['COAT-L', 0, null], ['COAT-S', 0, null]], $coat->refresh()->variants->map(fn (Variant $variant): array => [$variant->sku, $variant->stock, $variant->mpn])->all());

        $this->tool(SaveProduct::class, ['id' => $coat->id, 'revision' => 1, 'brand' => 'A'])->assertHasErrors()->assertSee('conflict');
        $this->tool(SaveProduct::class, ['id' => $coat->id, 'revision' => 2, 'variants' => [['sku' => 'COAT-M', 'price' => 100]]])->assertHasErrors()->assertSee('administrator');
        $this->tool(SaveProduct::class, ['id' => $coat->id, 'revision' => 2, 'status' => 'published'])->assertHasErrors()->assertSee('pictures');
        $this->tool(SaveProduct::class, ['id' => $coat->id, 'revision' => 2, 'remove_variants' => ['NOTHING']])->assertHasErrors()->assertSee('NOTHING');
        $this->tool(SaveProduct::class, ['id' => $coat->id, 'revision' => 2, 'remove_variants' => ['COAT-M', 'COAT-L', 'COAT-S']])->assertHasErrors();
        $this->tool(SaveProduct::class, ['id' => $coat->id, 'revision' => 2, 'remove_variants' => ['COAT-S']])->assertOk();
        $this->tool(SaveProduct::class, ['id' => 999, 'revision' => 1])->assertHasErrors()->assertSee('exists');

        $this->tool(GetProduct::class, ['sku' => 'COAT-L'])->assertOk()->assertSee(['"revision":3', '"missing":{"description"']);
        $this->tool(GetProduct::class, ['sku' => 'COAT-S'])->assertHasErrors()->assertSee('exists');
        $this->tool(GetProduct::class)->assertHasErrors();
    }

    public function test_only_approved_users_reach_the_panel_of_the_shop(): void
    {
        $this->get('/admin/shop/products')->assertRedirect('/login');
        $this->actingAs(User::factory()->unapproved()->create());
        $this->get('/admin/shop/products')->assertRedirect(route('approval.pending'));
    }
}
