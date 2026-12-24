<?php

namespace Tests\Feature\Modules;

use App\Http\Controllers\Site\PageController;
use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\GetBlock;
use App\Mcp\Tools\ListBlocks;
use App\Mcp\Tools\SavePage;
use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use App\PublicPage;
use App\Site;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use Narvi\Core\Blocks\BlockLoader;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Verifier;
use Narvi\Core\Modules\MeasurementAdapter;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Modules\Purpose;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use stdClass;
use Tests\TestCase;
use Throwable;
use UnexpectedValueException;

/**
 * What a module adds to the public site, proved with the shop in tests/fixtures/modules.
 */
class PublicExtensionsTest extends TestCase
{
    use RefreshDatabase;

    private const string SHOP = __DIR__.'/../../fixtures/modules/shop';

    private Modules $modules;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(Modules::class, $this->modules = new Modules);
        $this->app->instance(BlockRegistry::class, new BlockRegistry([
            ...$this->app->make(BlockRegistry::class)->blocks,
            'shop/products' => (new BlockLoader)->load(self::SHOP.'/blocks/shop/products'),
        ]));
    }

    public function test_a_block_shows_what_its_source_answers_and_the_page_stores_only_the_question(): void
    {
        $asked = [];
        $this->modules->source('shop', 'products', function (stdClass $props) use (&$asked): array {
            $asked[] = $props->category;

            return ['products' => [['name' => "New $props->category", 'image' => '/storage/media/a.jpg']]];
        });
        $this->image();
        Site::current()->save(['header' => [self::products('nav')]]);
        $page = Page::factory()->create(['path' => '/shop', 'blocks' => [self::section([self::products('chairs')])]]);
        $data = fn (string $category): array => ['products' => [['name' => "New $category", 'image' => '/storage/media/a.jpg']]];

        $this->get('/shop')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('header.0.data', $data('nav'))
            ->missing('blocks.0.data')
            ->where('blocks.0.children.0', ['type' => 'shop/products', 'props' => ['category' => 'chairs'], 'children' => [], 'data' => $data('chairs')])
            // The size and the preload of an image that no page stores.
            ->has('images', 1)
            ->where('lead', '/storage/media/a.jpg'));

        $this->assertSame(['nav', 'chairs'], $asked);
        $this->assertStringNotContainsString('New chairs', (string) json_encode($page->refresh()->blocks));
    }

    /**
     * @param  class-string<Throwable>  $reported
     */
    #[DataProvider('failures')]
    public function test_a_source_that_fails_leaves_out_its_block_and_not_the_page(?Closure $answer, string $reported): void
    {
        Exceptions::fake();
        Page::factory()->create(['path' => '/shop', 'blocks' => [
            self::section([self::products('chairs'), self::heading('All products')]),
            // An empty band without its only block.
            [...self::section([self::products('tables')]), 'id' => 'band'],
        ]]);

        if ($answer !== null) {
            $this->modules->source('shop', 'products', $answer);
        }

        $this->get('/shop')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('blocks', 1)
            ->where('blocks.0.children.0', ['type' => 'shop/products', 'props' => [], 'children' => [], 'data' => null]));
        // Not a line in the log for each visit.
        $this->get('/shop')->assertOk();
        Exceptions::assertReported($reported);
        Exceptions::assertReportedCount(1);
    }

    /**
     * @return array<string, array{Closure|null, class-string<Throwable>}>
     */
    public static function failures(): array
    {
        return [
            'not registered' => [null, UnexpectedValueException::class],
            'throws' => [fn () => throw new RuntimeException('No database.'), RuntimeException::class],
            'another shape' => [fn (): array => ['products' => [['name' => 'Chair']]], UnexpectedValueException::class],
            'not an object' => [fn (): array => [], UnexpectedValueException::class],
        ];
    }

    public function test_the_panel_and_agents_know_that_the_content_comes_from_the_site(): void
    {
        $this->modules->source('shop', 'products', fn (stdClass $props): array => ['products' => $props->category === 'fail' ? throw new RuntimeException : []]);
        $this->actingAs(User::factory()->create());
        $ask = fn (mixed $sent) => $this->postJson('/admin/blocks/data', $sent)->assertOk()->json('data');

        $this->assertSame(['products' => []], $ask(['type' => 'shop/products', 'props' => ['category' => 'chairs']]));
        $this->assertNull($ask(['type' => 'shop/products', 'props' => ['category' => 'fail']]));
        $this->assertNull($ask(['type' => 'shop/products', 'props' => ['category' => '']]));
        $this->assertNull($ask(['type' => 'core/heading', 'props' => ['text' => 'x', 'level' => 1]]));
        $this->assertNull($ask(['type' => ['x']]));

        $this->get('/admin/blocks/shop/products')->assertInertia(fn (Assert $page) => $page
            ->where('block.data', 'shop/products')
            ->where('block.fixtures.0.tree.data.products.0.name', 'Oak chair')
            ->where('block.fixtures.1.tree.data.products', []));
        $this->get('/admin/pages/create')->assertInertia(fn (Assert $page) => $page
            ->where('catalogue', fn ($blocks): bool => collect($blocks)->firstWhere('type', 'shop/products')['data'] === 'shop/products'));

        NarviServer::tool(ListBlocks::class)->assertOk()->assertStructuredContent(fn ($json) => $json
            ->where('blocks', fn ($blocks): bool => collect($blocks)->whereNotNull('data')->pluck('data', 'type')->all() === ['shop/products' => 'shop/products']));
        NarviServer::tool(GetBlock::class, ['type' => 'shop/products'])->assertOk()->assertStructuredContentPath('data.source', 'shop/products');
        NarviServer::tool(SavePage::class, ['title' => 'Shop', 'path' => '/shop', 'blocks' => [[...self::products('chairs'), 'data' => ['products' => []]]]])
            ->assertHasErrors();
    }

    public function test_the_guest_of_the_panel_does_not_ask_a_source(): void
    {
        $this->postJson('/admin/blocks/data', ['type' => 'shop/products', 'props' => ['category' => 'chairs']])->assertUnauthorized();
    }

    public function test_the_gate_checks_a_block_with_a_source(): void
    {
        $directory = self::SHOP.'/blocks';
        $verifier = new Verifier(base_path());

        $this->assertSame([], $verifier->verify($directory, sources: ['shop/products'])->violations);
        $this->assertSame(['source'], array_column($verifier->verify($directory, sources: ['shop/orders'])->violations, 'rule'));

        $this->modules->source('shop', 'products', fn (): array => []);
        $this->assertSame(0, Artisan::call('narvi:verify', ['directory' => $directory, '--json' => true]), Artisan::output());
    }

    public function test_a_module_answers_its_own_address_with_its_page_inside_the_site(): void
    {
        // The build does not have the page of the fixture.
        $this->withoutVite();
        $this->modules->structuredData('blog', fn (Page $page): array => [['@type' => 'Blog', 'name' => $page->exists ? 'stored' : 'not stored']]);
        Site::current()->save(['header' => [self::heading('Top')], 'language' => 'it']);
        $this->image();
        Route::middleware('web')->get('/shop/{name}', fn (Request $request, string $name) => $name === 'chair'
            ? app(PublicPage::class)->show(
                $request,
                new Page(['path' => '/shop/chair', 'title' => 'Chair', 'description' => 'Made of oak.']),
                'modules/shop/site/product',
                ['product' => ['name' => 'Chair', 'image' => '/storage/media/a.jpg']],
                lead: '/storage/media/a.jpg',
                structuredData: [['@type' => 'Product', 'name' => 'Chair']],
            )
            : app(PageController::class)($request));

        $response = $this->get('/shop/chair')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('modules/shop/site/product', false)
            ->where('title', 'Chair · '.config('app.name'))
            ->where('product.name', 'Chair')
            ->where('header.0.props.text', 'Top')
            ->where('blocks', [])
            ->has('images', 1)
            ->has('skip')
            ->missing('measurement'))
            ->assertSee('<html lang="it"', false)
            ->assertSee('Made of oak.')
            ->assertSee('rel="canonical" href="'.Site::url('/shop/chair').'"', false)
            ->assertSee('fetchpriority="high"', false);

        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', (string) $response->getContent(), $script);
        $nodes = json_decode($script[1], true, flags: JSON_THROW_ON_ERROR)['@graph'];
        $this->assertSame(['WebPage', 'Blog', 'Product'], array_column($nodes, '@type'));
        $this->assertSame('not stored', $nodes[1]['name']);
        $this->get('/shop/chair', ['If-None-Match' => (string) $response->headers->get('ETag')])->assertStatus(304);

        // An address where the module has nothing is like any other that does not exist.
        $this->get('/shop/table')->assertNotFound()->assertInertia(fn (Assert $page) => $page->component('site/not-found'));
    }

    public function test_a_module_answers_its_own_address_with_blocks(): void
    {
        Route::middleware('web')->get('/shop', fn (Request $request) => app(PublicPage::class)->show($request, new Page([
            'path' => '/shop',
            'title' => 'Shop',
            'noindex' => true,
            'layout' => 'blank',
            'blocks' => [(object) self::section([self::heading('All products')])],
        ])));

        $this->get('/shop')->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->assertInertia(fn (Assert $page) => $page
            ->component('site/page')
            ->where('header', [])
            ->where('blocks.0.children.0.props.text', 'All products'));
    }

    public function test_a_page_of_a_module_cannot_replace_what_is_around_it(): void
    {
        $show = fn (?string $component, array $props) => app(PublicPage::class)->show(Request::create('/shop'), new Page(['path' => '/shop', 'title' => 'Shop']), $component, $props);

        foreach ([['modules/shop/orders', []], ['admin/dashboard', []], ['modules/shop/site/product', ['header' => []]], ['modules/shop/site/product', ['measurement' => []]]] as [$component, $props]) {
            try {
                $show($component, $props);
                $this->fail("$component was accepted.");
            } catch (InvalidArgumentException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
    }

    public function test_a_module_adds_addresses_to_the_sitemap_and_cannot_break_it(): void
    {
        Exceptions::fake();
        Page::factory()->create(['path' => '/about']);
        $this->modules->sitemap('forum', fn (): array => throw new RuntimeException('No forum.'));
        $this->modules->sitemap('shop', function () {
            yield ['path' => '/shop/chair', 'changed_at' => now()->setDate(2026, 5, 4)];
            yield ['path' => '/shop/a&b'];
        });

        $xml = simplexml_load_string((string) $this->get('/sitemap.xml')->assertOk()->getContent());
        $this->assertNotFalse($xml);
        $found = [];

        foreach ($xml->url as $url) {
            $found[(string) $url->loc] = substr((string) $url->lastmod, 0, 10);
        }

        $this->assertSame([Site::url('/about'), Site::url('/shop/chair'), Site::url('/shop/a&b')], array_keys($found));
        $this->assertSame(['2026-05-04', ''], array_slice(array_values($found), 1));
        Exceptions::assertReported(RuntimeException::class);

        Site::current()->save(['discourage_search' => true]);
        $this->get('/sitemap.xml')->assertDontSee('chair');
    }

    public function test_a_page_names_the_measurement_scripts_of_the_connected_adapters(): void
    {
        Exceptions::fake();
        Page::factory()->create(['path' => '/about']);
        $this->modules->measurement('shop', Counter::class, self::SHOP.'/measurement/counter.ts');

        $this->get('/about')->assertInertia(fn (Assert $page) => $page->missing('measurement'));

        Counter::$settings = ['property' => 'A-1'];
        $this->get('/about')->assertInertia(fn (Assert $page) => $page
            ->where('measurement', [['script' => 'shop/counter', 'purpose' => 'statistics', 'settings' => ['property' => 'A-1']]]));
        $this->get('/nowhere')->assertNotFound()->assertInertia(fn (Assert $page) => $page->missing('measurement'));

        // Wrong settings, such as a secret that the schema does not have, do not reach a visitor.
        Counter::$settings = ['property' => 'A-1', 'secret' => 'x'];
        $this->get('/about')->assertOk()->assertInertia(fn (Assert $page) => $page->missing('measurement'));
        Exceptions::assertReported(UnexpectedValueException::class);
    }

    public function test_a_measurement_script_must_be_a_plain_typescript_file(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->modules->measurement('shop', Counter::class, '/tmp/Counter.js');
    }

    protected function tearDown(): void
    {
        Counter::$settings = null;

        parent::tearDown();
    }

    private function image(): void
    {
        Media::query()->create(['path' => 'media/a.jpg', 'name' => 'a.jpg', 'mime_type' => 'image/jpeg', 'size' => 1, 'width' => 10, 'height' => 10]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function products(string $category): array
    {
        return ['id' => "products-$category", 'type' => 'shop/products', 'version' => 1, 'props' => ['category' => $category], 'children' => []];
    }

    /**
     * @return array<string, mixed>
     */
    private static function heading(string $text): array
    {
        return ['id' => 'heading', 'type' => 'core/heading', 'version' => 1, 'props' => ['text' => $text, 'level' => 2], 'children' => []];
    }

    /**
     * @param  list<array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private static function section(array $children): array
    {
        return ['id' => 'section', 'type' => 'core/section', 'version' => 1, 'props' => (object) [], 'children' => $children];
    }
}

class Counter implements MeasurementAdapter
{
    /** @var array<string, mixed>|null */
    public static ?array $settings = null;

    public function title(): string
    {
        return 'Counter';
    }

    public function purpose(): Purpose
    {
        return Purpose::Statistics;
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['property'],
            'properties' => ['property' => ['type' => 'string', 'description' => 'The code of the site.']],
        ];
    }

    public function settings(): ?array
    {
        return self::$settings;
    }

    public function hosts(): array
    {
        return [];
    }
}
