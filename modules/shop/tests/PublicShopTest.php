<?php

namespace Narvi\Shop\Tests;

use App\Models\Media;
use App\Models\Page;
use App\Site;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Payments\Money;
use Narvi\Seo\Audit;
use Narvi\Shop\Category;
use Narvi\Shop\Product;
use Narvi\Shop\PublicController;
use Narvi\Shop\Shop;
use Symfony\Component\HttpFoundation\Response;

require_once __DIR__.'/ShopTestCase.php';

class PublicShopTest extends ShopTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://example.com']);
        Site::current()->save(['name' => 'Rossi', 'language' => 'en']);
    }

    public function test_each_variant_has_one_price_and_one_availability_on_the_page_and_in_the_structured_data(): void
    {
        $category = Category::query()->create(['name' => 'Coats', 'slug' => 'coats']);
        $coat = self::publicCoat([
            'brand' => 'Rossi', 'category' => $category->slug, 'details' => ['material' => 'Wool', 'gender' => 'female'], 'warnings' => 'Keep away from fire.',
            'variants' => [
                ['sku' => 'COAT-S', 'options' => ['S'], 'gtin' => '4006381333931', 'mpn' => 'R-S'],
                ['sku' => 'COAT-M', 'options' => ['M'], 'stock' => 3, 'mpn' => 'R-M', 'picture' => self::picture('coat-m')],
                ['sku' => 'COAT-L', 'options' => ['L'], 'when_sold_out' => 'preorder', 'available_on' => '2027-06-01'],
            ],
        ]);
        $this->travelTo('2027-03-15 10:00:00');
        self::price($coat, ['sale_price' => 8000, 'sale_until' => '2027-04-01T00:00:00Z']);

        $expected = [
            'COAT-S' => ['Out of stock', 'https://schema.org/OutOfStock'],
            'COAT-M' => ['In stock', 'https://schema.org/InStock'],
            'COAT-L' => ['Not out yet. Available from June 1, 2027', 'https://schema.org/PreOrder'],
        ];

        foreach ($expected as $sku => [$text, $availability]) {
            $response = $this->get("/products/wool-coat?sku=$sku")->assertOk()->assertSee('<link rel="canonical" href="https://example.com/products/wool-coat">', false);
            $shown = self::shown($response);
            $group = self::node($response, 'ProductGroup');
            $this->assertSame([Money::shown(8000, 'EUR', 'en'), Money::shown(10000, 'EUR', 'en'), $text], [$shown['price'], $shown['before'], $shown['availability']]);
            $this->assertSame(['sku' => $sku, 'value' => 8000, 'currency' => 'EUR'], $shown['event']);
            $this->assertSame([
                'VAT included', 'Lowest price of the 30 days before the reduction: '.Money::shown(10000, 'EUR', 'en'), 'Reduced until March 31, 2027',
            ], $shown['notes']);
            $this->assertSame(['Rossi', 'Wool', 'Women'], array_map(fn (string $name): ?string => array_column($shown['facts'], 'text', 'name')[$name] ?? null, ['Brand', 'Material', 'For']));
            $this->assertSame([$sku, 'Reduced', 'Keep away from fire.'], [array_column($shown['maker'], 'text', 'name')['Code'], $shown['reduced'], $shown['warnings']['text']]);
            $this->assertSame([$sku], array_column(array_filter($shown['variants'], fn (array $variant): bool => $variant['isChosen']), 'code'));

            // Every variant, from whichever address.
            $this->assertSame(array_column($expected, 0), array_column($shown['variants'], 'availability'));
            $this->assertSame(array_column($expected, 1), array_map(fn (array $variant): string => $variant['offers']['availability'], $group['hasVariant']));
            $this->assertSame(['80.00'], array_values(array_unique(array_map(fn (array $variant): string => $variant['offers']['price'], $group['hasVariant']))));
            $this->assertSame(array_keys($expected), array_column($group['hasVariant'], 'sku'));
            $this->assertSame(array_map(fn (string $sku): string => "https://example.com/products/wool-coat?sku=$sku", array_keys($expected)), array_map(fn (array $variant): string => $variant['offers']['url'], $group['hasVariant']));

            // What the page shows of the chosen one alone.
            foreach ($group['hasVariant'] as $variant) {
                $this->assertSame($variant['sku'] === $sku, isset($variant['offers']['priceSpecification'], $variant['offers']['priceValidUntil']));
                $this->assertSame($variant['sku'] === $sku ? ['COAT-S' => 'R-S', 'COAT-M' => 'R-M'][$sku] ?? null : null, $variant['mpn'] ?? null);
            }

            // Nothing that machines are told is missing from what the browser gets.
            $page = (string) json_encode($shown, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            foreach ([$group['name'], $group['description'], $group['brand']['name'], $group['productGroupID'], '4006381333931', $group['hasVariant'][0]['material']] as $said) {
                $this->assertStringContainsString($said, $page);
            }
        }

        $this->assertSame(['https://schema.org/size'], $group['variesBy']);
        $this->assertSame('female', $group['hasVariant'][0]['audience']['suggestedGender']);
        $this->assertSame(['title' => 'Category', 'name' => 'Coats', 'href' => '/products/category/coats'], $shown['category']);

        // Without a choice, the first that is there, with its own picture first. A code that is not there chooses nothing.
        foreach (['', '?sku=NOTHING', '?sku[]=COAT-S'] as $query) {
            $shown = self::shown($this->get("/products/wool-coat$query")->assertOk());
            $this->assertSame(['COAT-M', [self::picture('coat-m'), self::picture('picture1')]], [$shown['event']['sku'], array_column($shown['pictures'], 'src')]);
        }
    }

    public function test_the_last_day_of_a_reduction_is_that_of_the_shop(): void
    {
        Shop::save([...Shop::settings(), 'timezone' => 'America/New_York']);
        $coat = self::publicCoat(['options' => [], 'variants' => [['sku' => 'COAT', 'stock' => 1]]]);
        $this->travel(1)->days();
        self::price($coat, ['sale_price' => 8000, 'sale_until' => '2027-04-01T00:00:00-04:00']);

        $response = $this->get('/products/wool-coat');
        $this->assertContains('Reduced until March 31, 2027', self::shown($response)['notes']);
        $this->assertSame('2027-03-31', self::node($response, 'Product')['offers']['priceValidUntil']);
    }

    public function test_a_list_shows_the_first_picture_that_is_still_there(): void
    {
        $category = Category::query()->create(['name' => 'Coats', 'slug' => 'coats']);
        self::publicCoat(['category' => $category->slug, 'pictures' => [['src' => self::picture('gone')], ['src' => self::picture('there')]]]);
        // As while the module is off, when nothing keeps it.
        Media::query()->where('path', 'media/gone.jpg')->delete();

        $this->get('/products/category/coats')->assertInertia(fn (Assert $inertia) => $inertia->where('blocks.0.children.1.data.products.0.image', '/storage/media/there.jpg'));
    }

    public function test_a_card_says_what_is_reduced_what_is_gone_and_what_there_is_to_choose(): void
    {
        $categories = array_map(fn (string $name): Category => Category::query()->create(['name' => $name, 'slug' => strtolower($name)]), ['Coats', 'Shoes', 'Empty']);
        $coat = self::publicCoat([
            'category' => 'coats', 'options' => [['name' => 'Size', 'kind' => 'size'], ['name' => 'Colour', 'kind' => 'color']],
            'variants' => [
                ['sku' => 'M-RED', 'options' => ['M', 'Red'], 'stock' => 1, 'picture' => self::picture('red')],
                ['sku' => 'L-BLUE', 'options' => ['L', 'Blue'], 'picture' => self::picture('blue')],
            ],
        ]);
        self::publicCoat(['title' => 'Boots', 'category' => 'shoes', 'options' => [], 'variants' => [['sku' => 'BOOTS', 'when_sold_out' => 'backorder', 'available_on' => '2027-06-01']]]);
        $this->travelTo('2027-03-15 10:00:00');
        $cards = fn (): array => array_column(self::shown($this->get('/shop')->assertOk())['products'], null, 'title');
        Page::factory()->create(['path' => '/shop', 'published_at' => now(), 'blocks' => [self::block('list', [])]]);

        $card = $cards()['Wool coat'];
        $this->assertArrayNotHasKey('before', $card);
        $this->assertSame([['Red', false], ['Blue, out of stock', true]], array_map(fn (array $color): array => [$color['alt'], $color['isSoldOut']], $card['colors']));
        $this->assertSame('M, L', $card['choices']);
        $this->assertSame(['Out of stock', 'Available again from June 1, 2027'], [$cards()['Boots']['availability'], $cards()['Boots']['later']]);

        self::price($coat, ['sale_price' => 8000]);
        $this->assertSame([Money::shown(8000, 'EUR', 'en'), Money::shown(10000, 'EUR', 'en'), 'Reduced'], array_values(array_intersect_key($cards()['Wool coat'], array_flip(['price', 'before', 'reduced']))));

        // An agent that reads the page gets it in words.
        $markdown = (string) $this->get('/products/category/coats.md')->assertOk()->getContent();
        $this->assertStringContainsString('- [Shoes]('.$categories[1]->pathIn('en').')', $markdown);
        $this->assertStringContainsString(Money::shown(8000, 'EUR', 'en').' – Before: '.Money::shown(10000, 'EUR', 'en').' – Reduced', $markdown);

        // From one category to the others, and only to those with something in them.
        $this->get('/products/category/shoes')->assertInertia(fn (Assert $inertia) => $inertia->where('blocks.0.children.1.data.categories.links', [
            ['name' => 'Coats', 'href' => $categories[0]->pathIn('en'), 'isCurrent' => false],
            ['name' => 'Shoes', 'href' => $categories[1]->pathIn('en'), 'isCurrent' => true],
        ]));
    }

    public function test_the_settings_of_the_site_are_not_read_for_each_product(): void
    {
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
        $category = Category::query()->create(['name' => 'Coats', 'slug' => 'coats']);
        $count = function (string $path): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($path)->assertOk();
            DB::disableQueryLog();

            return count(array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], '"settings"')));
        };
        $paths = ['/sitemap.xml', '/llms.txt', '/products/category/coats'];
        $counts = [];

        foreach (range(1, 4) as $number) {
            self::publicCoat(['title' => "Coat $number", 'category' => $category->slug, 'variants' => [['sku' => "C$number", 'options' => ['M']]], 'translations' => ['it' => ['title' => "Cappotto $number", 'description' => 'Caldo.']]]);

            if ($number === 1 || $number === 4) {
                $counts[] = array_map($count, $paths);
            }
        }

        $this->assertSame($counts[0], $counts[1]);
    }

    public function test_a_reduction_that_may_not_be_announced_is_only_a_price(): void
    {
        $this->publicCoat(['options' => [], 'variants' => [['sku' => 'COAT', 'stock' => 1, 'measure' => 500, 'measure_unit' => 'g']]]);
        $response = $this->get('/products/wool-coat');
        $shown = self::shown($response);

        $this->assertArrayNotHasKey('before', $shown);
        $this->assertArrayNotHasKey('variants', $shown);
        $this->assertArrayNotHasKey('href', $shown);
        $this->assertSame(['VAT included', Money::shown(20000, 'EUR', 'en').' per kilogram'], $shown['notes']);
        $product = self::node($response, 'Product');
        $this->assertSame(['@type' => 'Offer', 'url' => 'https://example.com/products/wool-coat', 'price' => '100.00', 'priceCurrency' => 'EUR', 'availability' => 'https://schema.org/InStock', 'itemCondition' => 'https://schema.org/NewCondition'], $product['offers']);
        $this->assertSame(['https://example.com/storage/media/picture1.jpg'], $product['image']);
    }

    public function test_each_value_of_an_option_leads_to_the_variant_most_like_the_chosen_one(): void
    {
        $this->publicCoat([
            'options' => [['name' => 'Size', 'kind' => 'size'], ['name' => 'Colour', 'kind' => 'color']],
            'variants' => [
                ['sku' => 'M-RED', 'options' => ['M', 'Red'], 'stock' => 1], ['sku' => 'M-BLUE', 'options' => ['M', 'Blue'], 'stock' => 1],
                ['sku' => 'L-BLUE', 'options' => ['L', 'Blue']], ['sku' => 'XL-RED', 'options' => ['XL', 'Red'], 'stock' => 1],
            ],
        ]);

        $this->assertSame([
            ['name' => 'Size', 'values' => [
                ['text' => 'M', 'href' => '/products/wool-coat?sku=M-BLUE', 'isChosen' => true],
                ['text' => 'L', 'href' => '/products/wool-coat?sku=L-BLUE', 'note' => 'out of stock', 'isChosen' => false],
                ['text' => 'XL', 'href' => '/products/wool-coat?sku=XL-RED', 'isChosen' => false],
            ]],
            ['name' => 'Colour', 'values' => [
                ['text' => 'Red', 'href' => '/products/wool-coat?sku=M-RED', 'isChosen' => false],
                ['text' => 'Blue', 'href' => '/products/wool-coat?sku=M-BLUE', 'isChosen' => true],
            ]],
        ], self::shown($this->get('/products/wool-coat?sku=M-BLUE'))['options']);
    }

    public function test_only_a_public_product_has_a_page_and_an_old_address_leads_to_the_new_one(): void
    {
        $coat = self::coat();
        $this->get('/products/wool-coat')->assertNotFound();
        $this->get('/products/wool-coat.md')->assertNotFound();

        self::price($coat, ['price' => 10000]);
        $coat->write(['status' => 'published'], $coat->revision, false);
        $coat->write(['slug' => 'warm-coat'], $coat->revision, false);

        $this->get('/products/warm-coat')->assertOk();
        $this->get('/products/wool-coat?sku=COAT-M')->assertRedirect('/products/warm-coat?sku=COAT-M')->assertStatus(301);
        $this->get('/products/wool-coat.md')->assertRedirect('/products/warm-coat.md');
        $this->get('/en/products/warm-coat')->assertNotFound();

        $coat->removeAt($coat->refresh()->revision);
        $this->get('/products/warm-coat')->assertNotFound();
        $this->get('/products/wool-coat')->assertNotFound();
    }

    public function test_a_product_in_two_languages_has_a_page_in_each_with_its_words(): void
    {
        Site::current()->save(['languages' => (object) ['it' => (object) [], 'de' => (object) []]]);
        $category = Category::query()->create(['name' => 'Coats', 'slug' => 'coats', 'names' => ['it' => 'Cappotti']]);
        self::publicCoat(['category' => $category->slug, 'translations' => ['it' => ['title' => 'Cappotto', 'description' => 'Caldo.', 'words' => ['Size' => 'Taglia', 'M' => 'Media']]]]);

        $response = $this->get('/it/products/cappotto?sku=COAT-M')->assertOk()->assertSee('<html lang="it"', false);
        $shown = self::shown($response);
        $this->assertSame(['Cappotto', 'Disponibile', 'Taglia', 'Media', 'Cappotti'], [$shown['title'], $shown['availability'], $shown['options'][0]['name'], $shown['options'][0]['values'][0]['text'], $shown['category']['name']]);
        $this->assertSame(Money::shown(10000, 'EUR', 'it'), $shown['price']);
        $this->assertSame('Cappotto, Media', self::node($response, 'ProductGroup')['hasVariant'][0]['name']);
        $this->get('/de/products/wool-coat')->assertNotFound();
        $this->get('/it/products/category/coats')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia->where('title', 'Cappotti · Rossi')->where('blocks.0.children.1.data.products.0.href', '/it/products/cappotto'));
        $this->get('/de/products/category/coats')->assertNotFound();

        $paths = ['/products/wool-coat', '/products/category/coats', '/it/products/cappotto', '/it/products/category/coats'];
        preg_match_all('~<loc>https://example.com(/[^<]*products[^<]*)</loc>~', (string) $this->get('/sitemap.xml')->assertOk()->getContent(), $found);
        $this->assertSame($paths, $found[1]);
        $llms = (string) $this->get('/llms.txt')->assertOk()->getContent();
        $this->assertStringContainsString("## Shop\n\n- [Wool coat](https://example.com/products/wool-coat.md)", $llms);

        // Each address that they name answers.
        foreach ($paths as $path) {
            $this->assertStringContainsString("https://example.com$path.md", $llms);
            $this->get("$path.md")->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8');
        }
    }

    public function test_a_visitor_who_changes_language_stays_on_the_same_product_category_or_cart(): void
    {
        Site::current()->save(['languages' => (object) ['it' => (object) [], 'de' => (object) []], 'header' => [(object) ['id' => 'languages', 'type' => 'core/language-switch', 'version' => 1, 'props' => (object) [], 'children' => []]]]);
        Page::factory()->create(['path' => '/de', 'language' => 'de', 'translation_group' => Page::factory()->create(['path' => '/'])->group()]);
        $category = Category::query()->create(['name' => 'Coats', 'slug' => 'coats']);
        self::publicCoat(['category' => $category->slug, 'translations' => ['it' => ['title' => 'Cappotto', 'description' => 'Caldo.']]]);
        $shown = function (string $path): array {
            $paths = array_column($this->get($path)->assertOk()->inertiaProps('header.0.data.languages'), 'href', 'language');
            ksort($paths);

            return $paths;
        };

        // Nothing of the shop is in German, whose home page is there.
        $product = ['de' => '/de', 'en' => '/products/wool-coat', 'it' => '/it/products/cappotto'];
        $this->assertSame($product, $shown('/products/wool-coat'));
        $this->assertSame($product, $shown('/it/products/cappotto'));
        $this->assertSame(['de' => '/de', 'en' => '/products/category/coats', 'it' => '/it/products/category/coats'], $shown('/it/products/category/coats'));

        // Search engines read the same, with the product in the language of the site for the others.
        foreach (['en' => '/products/wool-coat', 'it' => '/it/products/cappotto', 'x-default' => '/products/wool-coat'] as $code => $address) {
            $this->get('/it/products/cappotto')->assertSee('hreflang="'.$code.'" href="'.Site::url($address).'"', false);
        }

        $path = fn (string $path, string $language): ?string => PublicController::pathIn(new Page(['path' => $path]), $language);
        $this->assertSame(['/it/shop/cart', '/shop/cart'], [$path('/shop/cart', 'it'), $path('/it/shop/cart', 'en')]);
        // An order belongs to one visitor.
        $this->assertNull($path('/shop/orders/'.str_repeat('a', 48), 'it'));
        $this->assertSame([null, null], [$path('/about', 'it'), $path('/book/shop/cart', 'it')]);
    }

    public function test_the_markdown_says_what_the_page_shows(): void
    {
        self::publicCoat();
        $price = Money::shown(10000, 'EUR', 'en');

        $this->assertSame(implode("\n\n", [
            '![A coat](/storage/media/picture1.jpg)', '# Wool coat', $price, '- VAT included', 'In stock', 'Warm.',
            'Details', "- Size – M\n- Condition – New", 'Manufacturer and codes', "- Code – COAT-M\n- Code of the product – WOOL-COAT", 'All variants',
            "- [M](/products/wool-coat?sku=COAT-M) – $price – In stock – COAT-M\n- [L](/products/wool-coat?sku=COAT-L) – $price – Out of stock – COAT-L",
        ])."\n", $this->get('/products/wool-coat.md')->assertOk()->getContent());

        Site::current()->save(['allow_ai_search' => false]);
        $this->get('/products/wool-coat.md')->assertNotFound();
    }

    public function test_a_list_asks_again_on_each_view(): void
    {
        $category = Category::query()->create(['name' => 'Coats', 'slug' => 'coats']);

        foreach (['Anorak' => 9000, 'Cape' => 5000, 'Blazer' => 7000] as $title => $price) {
            $this->travel(1)->minutes();
            $product = self::coat(['title' => $title, 'options' => [], 'variants' => [['sku' => strtoupper($title), 'stock' => $title === 'Cape' ? 0 : 1]], 'category' => $title === 'Cape' ? null : $category->slug]);
            self::price($product, ['price' => $price]);
            $product->write(['status' => 'published'], $product->revision, false);
        }

        self::coat();
        $page = Page::factory()->create(['path' => '/shop', 'published_at' => now(), 'blocks' => []]);
        $titles = function (array $props, string $query = '') use ($page): array {
            $page->update(['blocks' => [self::block('list', $props)]]);

            return array_column(self::shown($this->get("/shop$query")->assertOk())['products'], 'title');
        };

        $this->assertSame(['Blazer', 'Cape', 'Anorak'], $titles([]));
        $this->assertSame(['Anorak', 'Blazer', 'Cape'], $titles(['order' => 'name']));
        $this->assertSame(['Cape', 'Blazer', 'Anorak'], $titles(['order' => 'cheapest']));
        $this->assertSame(['Anorak', 'Blazer'], $titles(['order' => 'dearest', 'count' => 2]));
        $this->assertSame(['Blazer', 'Anorak'], $titles(['category' => 'coats']));
        $this->assertSame(['Anorak'], $titles(['count' => 2, 'paging' => true], '?page=2'));
        $this->get('/shop?page=2')->assertSee('<link rel="canonical" href="https://example.com/shop?page=2">', false);

        // A reduction moves the product, and the page stays as it was stored.
        $blocks = $page->refresh()->getRawOriginal('blocks');
        self::price(Product::query()->where('title', 'Anorak')->firstOrFail(), ['sale_price' => 1000, 'sale_until' => '2027-04-01T00:00:00Z']);
        $this->assertSame(['Anorak', 'Cape', 'Blazer'], $titles(['order' => 'cheapest']));
        $this->assertStringNotContainsString('Anorak', (string) $blocks);
        $list = self::shown($this->get('/shop'))['products'];
        $this->assertSame([Money::shown(1000, 'EUR', 'en'), 'Out of stock'], [$list[0]['price'], $list[1]['availability']]);

        $this->travelTo('2027-04-01 00:00:00');
        $this->assertSame(['Cape', 'Blazer', 'Anorak'], $titles(['order' => 'cheapest']));
    }

    public function test_one_product_on_a_page_of_the_site(): void
    {
        $coat = self::publicCoat(['description' => str_repeat('Warm. ', 100)]);
        $page = Page::factory()->create(['path' => '/winter', 'published_at' => now(), 'blocks' => [self::block('product', ['product' => 'WOOL-COAT', 'level' => 3])]]);

        $response = $this->get('/winter')->assertOk();
        $shown = self::shown($response);
        $this->assertSame([3, 'Wool coat', '/products/wool-coat', Money::shown(10000, 'EUR', 'en')], [$shown['level'], $shown['title'], $shown['href'], $shown['price']]);
        $this->assertLessThan(210, strlen($shown['description']));
        // Only seen whole does it count as viewed, and only its own page speaks for it.
        $this->assertArrayNotHasKey('event', $shown);
        $this->assertNull(self::node($response, 'ProductGroup'));

        $page->update(['blocks' => [self::block('product', ['product' => 'WOOL-COAT', 'layout' => 'whole'])]]);
        $this->assertSame(['/products/wool-coat', 'COAT-M'], [self::shown($this->get('/winter'))['href'], self::shown($this->get('/winter'))['event']['sku']]);

        $coat->refresh()->write(['status' => 'draft'], $coat->revision, false);
        $this->get('/winter')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia->has('blocks', 0));
    }

    public function test_the_seo_check_finds_a_link_to_a_product_that_is_not_there(): void
    {
        $this->loadModule('seo');
        self::publicCoat();
        $link = fn (string $id, string $href): array => ['id' => $id, 'type' => 'core/button', 'version' => 1, 'props' => ['label' => 'See it', 'href' => $href], 'children' => []];
        Page::factory()->create(['path' => '/winter', 'published_at' => now(), 'blocks' => [$link('a', '/products/wool-coat'), $link('b', '/products/gone'), $link('c', '/products/category/none')]]);

        $broken = array_filter(app(Audit::class)->run(), fn (array $finding): bool => str_contains($finding['message'], '/products/'));
        $this->assertSame(['link', 'link'], array_column($broken, 'rule'));
        $this->assertStringNotContainsString('wool-coat', implode(' ', array_column($broken, 'message')));
    }

    public function test_the_starter_adds_the_page_of_the_products(): void
    {
        Artisan::call('narvi:starter');
        $page = Page::query()->firstWhere('path', '/products');
        $this->assertNotNull($page);
        $this->assertNull($page->published_at);
        $page->update(['published_at' => now()]);
        self::publicCoat();
        $this->get('/products')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia->where('blocks.0.children.1.data.products.0.title', 'Wool coat'));
    }

    public function test_the_shop_says_which_pictures_a_channel_would_refuse(): void
    {
        $picture = function (string $name, array $values): string {
            self::picture($name);
            Media::query()->where('path', "media/$name.jpg")->update($values);

            return "/storage/media/$name.jpg";
        };
        $share = fn (int $width, int $height, int $bytes): array => ['mime_type' => 'image/webp', 'width' => 4000, 'height' => 1600, 'share' => json_encode(['path' => 'media/x-share.jpg', 'width' => $width, 'height' => $height, 'bytes' => $bytes])];
        $coat = self::coat(['pictures' => array_map(fn (string $src): array => ['src' => $src], [
            $picture('good', $share(1200, 500, 1000)),
            // The copy counts, and not the original.
            $picture('low', $share(1200, 480, 1000)),
            $picture('moves', ['mime_type' => 'image/gif', 'share' => '[]']),
            $picture('heavy', ['size' => 9_000_000]),
        ]), 'options' => [], 'variants' => [['sku' => 'COAT', 'picture' => $picture('small', ['width' => 499])]]]);

        $this->assertSame([['low', 'dimensions'], ['moves', 'format'], ['heavy', 'bytes'], ['small', 'dimensions']], array_map(fn (array $problem): array => [basename($problem['src'], '.jpg'), $problem['rule']], $coat->pictureProblems()));
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return array<string, mixed> the answer that the first block of the shop got
     */
    private static function shown(TestResponse $response): array
    {
        $blocks = json_decode((string) json_encode($response->viewData('page')['props']['blocks']), true);
        $block = $blocks[0]['type'] === 'core/section' ? $blocks[0]['children'][0] : $blocks[0];

        return $block['data'];
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return array<string, mixed>|null
     */
    private static function node(TestResponse $response, string $type): ?array
    {
        preg_match('~<script type="application/ld\+json"[^>]*>(.*?)</script>~s', (string) $response->getContent(), $match);

        return array_find(json_decode($match[1] ?? '{"@graph":[]}', true, flags: JSON_THROW_ON_ERROR)['@graph'], fn (array $node): bool => $node['@type'] === $type);
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private static function block(string $name, array $props): array
    {
        return ['id' => $name, 'type' => "shop/$name", 'version' => 1, 'props' => (object) $props, 'children' => []];
    }
}
