<?php

namespace Tests\Feature\Modules;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\GetSite;
use App\Mcp\Tools\ListModules;
use App\Mcp\Tools\SavePage;
use App\Models\Page;
use App\Models\Revision;
use App\Models\User;
use App\ModuleSwitch;
use App\Site;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\PackageManifest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Blocks\BlockLoader;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Modules\AccountPolicy;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Modules\Publisher;
use stdClass;
use Tests\fixtures\modules\demo\src\DemoCustomers;
use Tests\fixtures\modules\demo\src\DemoServiceProvider;
use Tests\InstallsBlocks;
use Tests\TestCase;

/**
 * A module that is on and one that is off, each time in an application that starts again, as the next request does: the contact
 * form of this repository, and the demo of tests/fixtures/modules, which starts off.
 */
class MarketplaceTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    /** None: the application that starts again reads what the one before stored. */
    protected array $connectionsToTransact = [];

    public static function setUpBeforeClass(): void
    {
        RefreshDatabaseState::$migrated = false;
    }

    protected function tearDown(): void
    {
        // The next test, of this class or another, makes the tables again. One without a database starts with the modules as they are.
        DB::table('settings')->delete();
        RefreshDatabaseState::$migrated = false;

        parent::tearDown();
    }

    public function createApplication(): Application
    {
        $app = require Application::inferBasePath().'/bootstrap/app.php';

        $app->extend(PackageManifest::class, function (PackageManifest $manifest): PackageManifest {
            $manifest->providers();
            // Not the other modules of this repository: this counts what is there.
            $manifest->manifest = array_filter($manifest->manifest, fn (array $package): bool => ! isset($package['narvi']) || isset($package['narvi']['contact']));
            $manifest->manifest['acme/demo'] = ['narvi' => ['demo' => DemoServiceProvider::MANIFEST]];

            return $manifest;
        });

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_a_module_adds_everything_while_it_is_on_and_nothing_while_it_is_off(): void
    {
        $admin = User::factory()->admin()->create();
        // Of the module, which is off: its tables are there.
        DB::table('demo_products')->insert(['name' => 'Chair']);
        Page::factory()->create(['path' => '/', 'noindex' => false]);
        $before = $this->found($admin);

        $this->assertSame([
            'route' => false, 'command' => false, 'schedule' => false, 'listener' => 0, 'block' => false, 'tool' => false,
            'menu' => ['Messages'], 'summary' => ['Messages'], 'setup' => [], 'source' => [], 'structured data' => false, 'head' => false, 'starter page' => [],
            'page tab' => [], 'sitemap' => false, 'measurement' => false, 'integrations' => false, 'policy' => false, 'images' => false,
        ], $before);

        $this->turn('demo', true);
        $this->assertSame([
            'route' => true, 'command' => true, 'schedule' => true, 'listener' => 1, 'block' => true, 'tool' => true,
            'menu' => ['Messages', 'Products'], 'summary' => ['Messages', 'Products'], 'setup' => ['Add a product'], 'source' => ['demo/products'],
            'structured data' => true, 'head' => true, 'starter page' => ['demo'], 'page tab' => [['name' => 'demo/product', 'props' => ['path' => '/'], 'last' => false]], 'sitemap' => true, 'measurement' => true, 'integrations' => true, 'policy' => true, 'images' => true,
        ], $this->found($admin));

        $this->turn('demo', false);
        $this->assertSame($before, $this->found($admin));
        $this->assertSame(1, DB::table('demo_products')->count());
        $this->assertTrue(Schema::hasTable('contact_messages'));
    }

    /**
     * Everything that the demo can add.
     *
     * @return array<string, mixed>
     */
    private function found(User $admin): array
    {
        DemoServiceProvider::$missing = 0;
        $this->get('/nowhere')->assertNotFound();
        $home = (string) $this->get('/')->assertOk()->getContent();
        $sitemap = (string) $this->get('/sitemap.xml')->assertOk()->getContent();
        $page = $this->actingAs($admin)->get('/admin')->assertOk()->viewData('page')['props'];
        $parts = $this->get(route('admin.pages.edit', Page::query()->firstOrFail()))->assertOk()->viewData('page')['props']['moduleParts'];
        $this->app['auth']->forgetGuards();
        $modules = app(Modules::class);

        return [
            'route' => Route::has('demo.product') && $this->get('/demo/chair')->isOk(),
            'command' => array_key_exists('demo:restock', Artisan::all()),
            'schedule' => array_any(app(Schedule::class)->events(), fn (Event $event): bool => str_contains((string) $event->command, 'demo:restock')),
            'listener' => DemoServiceProvider::$missing,
            'block' => isset(app(BlockRegistry::class)->blocks['demo/offer']),
            'tool' => in_array('list_demo_products', array_column(NarviServer::catalogue(), 'name'), true),
            'menu' => array_column($page['moduleNavigation'], 'title'),
            'summary' => array_column($page['moduleSummaries'], 'title'),
            'setup' => array_column($page['administration']['moduleSetup'], 'label'),
            'source' => $modules->sourceNames(),
            'structured data' => str_contains($home, 'The demo'),
            'head' => str_contains($home, 'title="The demo feed"'),
            'starter page' => array_keys($modules->starterPages),
            'page tab' => $parts,
            'sitemap' => str_contains($sitemap, '/demo/chair'),
            'measurement' => str_contains($home, 'demo/counter') || str_contains($home, 'demo\/counter'),
            'integrations' => $page['hasIntegrations'],
            'policy' => app(AccountPolicy::class) instanceof DemoCustomers,
            'images' => isset($modules->images['demo']),
        ];
    }

    public function test_the_contact_form_is_on_until_an_administrator_turns_it_off(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Ada']);
        $this->assertTrue(Route::has('contact.messages.store'));
        $this->assertArrayHasKey('contact/form', app(BlockRegistry::class)->blocks);

        $this->actingAs($admin)->put('/admin/marketplace/contact', ['on' => false])->assertRedirect(route('password.confirm'));
        $this->assertSame([], Site::current()->modules);

        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->put('/admin/marketplace/contact', ['on' => 'perhaps'])->assertSessionHasErrors('on');
        $this->put('/admin/marketplace/nothing', ['on' => true])->assertNotFound();
        $this->put('/admin/marketplace/contact', ['on' => true])->assertRedirect('/admin/marketplace');
        $this->assertSame(0, Site::current()->revision, 'It was on already.');
        $this->put('/admin/marketplace/contact', ['on' => false])->assertRedirect('/admin/marketplace');

        $entry = Revision::query()->with('user')->sole();
        $this->assertSame(['module “Contact form” turned off', 'Ada'], [$entry->summary, $entry->user?->name]);

        $this->boot();
        $this->assertFalse(Route::has('contact.messages.store'));
        // The published copy is in the build, and is not offered.
        $this->assertArrayNotHasKey('contact/form', app(BlockRegistry::class)->blocks);
        $this->assertDirectoryExists(base_path('blocks/contact/form'));
        $this->assertTrue(Schema::hasTable('contact_messages'));

        $this->assertSame(['namespace'], array_column(app(Installer::class)->install(['contact/new' => self::composite('contact/new')]), 'rule'));

        // An old state of the site does not bring it back, nor does it show where settings are read.
        Site::current()->save(Site::at(0) ?? []);
        $this->assertSame(['contact' => false], Site::current()->modules);
        NarviServer::tool(GetSite::class)->assertOk()->assertStructuredContent(fn ($json) => $json->missing('modules')->etc());
    }

    public function test_a_module_can_stay_on_for_a_while_and_says_why(): void
    {
        $reason = 'Somebody is paying now.';
        app(Modules::class)->staysOn('contact', function () use (&$reason): ?string {
            return $reason;
        });
        app(Modules::class)->turningOff('contact', fn () => null, deleted: ['The messages']);
        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => time()]);
        $this->put('/admin/marketplace/contact', ['on' => false])->assertSessionHasErrors(['module' => $reason]);
        $this->artisan('narvi:modules:turn contact off')->expectsOutputToContain($reason)->doesntExpectOutputToContain('Deleted for good')->assertFailed();
        $this->assertNotContains('contact', app(Modules::class)->off);

        $reason = null;
        $this->put('/admin/marketplace/contact', ['on' => false])->assertSessionHasNoErrors();
        $this->assertFalse(Site::current()->modules['contact']);
    }

    public function test_a_module_that_is_off_has_its_name_in_the_language_of_the_panel(): void
    {
        $this->assertContains('demo', app(Modules::class)->off);

        app()->setLocale('xx');

        $this->assertSame('Omed', __('Demo'));
    }

    public function test_only_administrators_open_the_marketplace(): void
    {
        $this->get('/admin/marketplace')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);
        $this->get('/admin/marketplace')->assertForbidden();
        $this->put('/admin/marketplace/demo', ['on' => true])->assertForbidden();
        $this->assertSame([], Site::current()->modules);

        $says = ['deleted' => ['The messages'], 'stays' => ['The form'], 'notes' => ['Nobody can write.']];
        app(Modules::class)->turningOff('contact', fn () => null, ...$says);
        $this->actingAs(User::factory()->admin()->create())->get('/admin/marketplace')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/marketplace')
            ->has('modules', 2)
            ->where('modules.0.name', 'contact')
            ->where('modules.0.on', true)
            ->where('modules.0.title', 'Contact form')
            ->where('modules.0.screens', [['title' => 'Messages', 'href' => route('contact.messages.index', absolute: false)]])
            ->where('modules.0.turning_off', $says)
            ->where('modules.1', ['name' => 'demo', 'title' => 'Demo', 'icon' => null, 'description' => 'Sell from the site.', 'adds' => ['The products', 'Their pages'], 'on' => false, 'switchable' => true, 'usages' => [], 'screens' => [], 'turning_off' => null]));
    }

    public function test_a_page_loses_only_the_blocks_of_a_module_that_is_off(): void
    {
        // A composite of the site that holds one of the module.
        $this->assertSame([], app(Installer::class)->install(['site/call' => self::composite('site/call', ['tree' => [
            'type' => 'core/section', 'version' => 1, 'props' => new stdClass, 'children' => [
                self::tree('core/heading', ['text' => ['$bind' => 'text'], 'level' => 2]),
                self::tree('contact/form', []),
            ],
        ]])]));
        // And one that holds nothing else.
        $this->assertSame([], app(Installer::class)->install(['site/form' => self::composite('site/form', ['tree' => [
            'type' => 'core/section', 'version' => 1, 'props' => new stdClass, 'children' => [self::tree('contact/form', [])],
        ], 'props' => ['type' => 'object', 'additionalProperties' => false, 'properties' => new stdClass]], [['name' => 'default', 'props' => new stdClass]])]));
        Page::factory()->create(['path' => '/contact', 'blocks' => [
            self::block('a', 'core/section', children: [self::block('b', 'core/heading', ['text' => 'Write to us', 'level' => 1]), self::block('c', 'contact/form')]),
            self::block('d', 'core/section', children: [self::block('e', 'contact/form')]),
            self::block('f', 'site/call', ['text' => 'Call us']),
            self::block('g', 'contact/form'),
            self::block('h', 'site/form'),
        ]]);
        Page::factory()->create(['path' => '/about', 'blocks' => [self::block('a', 'site/call', ['text' => 'Call us'])]]);
        Page::factory()->create(['path' => '/other']);
        $this->get('/contact')->assertInertia(fn (Assert $page) => $page->has('blocks', 5)->missing('blocks.0.children.1.data'));

        $this->assertSame(['page /about', 'page /contact', 'site/call/block.json', 'site/form/block.json'], app(ModuleSwitch::class)->usages('contact'));
        $storage = storage_path();
        $this->turn('contact', false);
        $this->app->useStoragePath($storage);

        Log::spy();
        $gone = ['type' => 'contact/form', 'props' => [], 'children' => [], 'data' => null];
        $this->get('/contact')->assertOk()->assertInertia(fn (Assert $page) => $page
            // Not the section that held nothing else, nor the one at the top.
            ->has('blocks', 2)
            ->where('blocks.0.children.0.props.text', 'Write to us')
            ->where('blocks.0.children.1', $gone)
            ->where('blocks.1.children.0.props.text', 'Call us')
            ->where('blocks.1.children.1', $gone));
        // The administrator was told.
        Log::shouldNotHaveReceived('error');

        // The page keeps its blocks, a change says why visitors would not see them, and a draft is saved.
        $page = Page::query()->where('path', '/contact')->sole();
        $this->assertCount(5, $page->blocks);
        NarviServer::tool(SavePage::class, ['id' => $page->id, 'revision' => $page->revision, 'blocks' => $page->blocks])
            ->assertHasErrors()->assertSee('or its module is off');
        $this->actingAs(User::factory()->create())->get("/admin/pages/$page->id/edit")->assertOk();

        $this->turn('contact', true);
        $this->app->useStoragePath($storage);
        $this->get('/contact')->assertInertia(fn (Assert $page) => $page->has('blocks', 5)->missing('blocks.0.children.1.data'));
    }

    public function test_a_block_of_the_site_that_shows_data_of_the_module_is_named_too(): void
    {
        $directory = storage_path('site/latest');
        File::copyDirectory(__DIR__.'/../../fixtures/modules/demo/blocks/demo/products', $directory);
        File::replaceInFile('"type": "demo/products"', '"type": "site/latest"', "$directory/block.json");
        $this->app->instance(BlockRegistry::class, new BlockRegistry([...app(BlockRegistry::class)->blocks, 'site/latest' => (new BlockLoader)->load($directory)]));
        Page::factory()->create(['path' => '/', 'blocks' => [self::block('a', 'site/latest', ['category' => 'chairs'])]]);

        $this->assertSame(['page /'], app(ModuleSwitch::class)->usages('demo'));

        // Off, as the demo is, it is not an error on each visit.
        Exceptions::fake();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->has('blocks', 0));
        Exceptions::assertNothingReported();
    }

    public function test_a_test_loads_a_module_that_starts_off(): void
    {
        app(Modules::class)->load($this->app, 'demo');

        $this->assertStringEndsWith('/demo/chair', route('demo.product', 'chair'));
        $this->actingAs(User::factory()->create())->get('/admin')->assertOk();
    }

    public function test_agents_read_which_modules_are_on_and_cannot_change_it(): void
    {
        NarviServer::tool(ListModules::class)->assertOk()->assertStructuredContent(fn ($json) => $json
            ->has('modules', 2)
            ->where('modules.1', ['name' => 'demo', 'title' => 'Demo', 'description' => 'Sell from the site.', 'adds' => ['The products', 'Their pages'], 'on' => false]));
        NarviServer::tool(ListModules::class, ['on' => true])->assertHasErrors();
    }

    public function test_the_terminal_shows_and_turns_a_module(): void
    {
        $states = function (): array {
            Artisan::call('narvi:modules', ['--json' => true]);

            return array_intersect_key(array_column(json_decode(Artisan::output(), true)['modules'], 'on', 'name'), ['contact' => 0, 'demo' => 0]);
        };
        // It lists what the demo would add too.
        $this->assertSame(['contact' => true, 'demo' => false], $states());

        $this->boot();
        $this->artisan('narvi:modules:turn', ['module' => 'demo', 'state' => 'perhaps'])->assertFailed();
        $this->artisan('narvi:modules:turn', ['module' => 'nothing', 'state' => 'on'])->expectsOutputToContain('These can: contact, demo.')->assertFailed();
        $this->artisan('narvi:modules:turn', ['module' => 'demo', 'state' => 'on'])->expectsOutputToContain('"demo" is on.')->assertSuccessful();
        $this->assertNull(Revision::query()->sole()->user_id);

        $this->boot();
        $this->assertSame(['contact' => true, 'demo' => true], $states());
        Page::factory()->create(['path' => '/offers', 'blocks' => [self::block('a', 'demo/offer', ['text' => 'Chairs'])]]);
        $turnOff = ['module' => 'demo', 'state' => 'off'];
        app(Modules::class)->turningOff('demo', fn () => null, deleted: ['The carts', 'The mails'], stays: ['The products'], notes: ['Nobody can buy.']);
        $this->artisan('narvi:modules:turn', $turnOff)
            ->expectsOutput('Deleted for good:')->expectsOutput('- The carts')->expectsOutput('- The mails')
            ->expectsOutput('Stays, and is there again when you turn it back on:')->expectsOutput('- The products')
            ->expectsOutput('While it is off:')->expectsOutput('- Nobody can buy.')
            ->expectsOutputToContain('page /offers')->expectsConfirmation('Turn it off?', 'no')->assertFailed();
        $this->assertSame(['demo' => true], Site::current()->modules);
        $this->artisan('narvi:modules:turn', [...$turnOff, '--force' => true])->assertSuccessful();
        $this->assertSame(['demo' => false], Site::current()->modules);
    }

    public function test_the_gate_and_the_build_look_at_a_module_that_is_off_too(): void
    {
        Artisan::call('narvi:verify', ['--json' => true, '--no-execute' => true]);
        $report = json_decode(Artisan::output(), true);

        // The published blocks of modules/articles, modules/booking, modules/measurement and modules/shop, which are not installed here.
        $this->assertSame([], array_filter($report['violations'], fn (array $violation): bool => $violation['rule'] !== 'source' || preg_match('#^blocks/(articles|booking|measurement|shop)/#', $violation['file']) !== 1));
        $this->assertStringContainsString('composites/demo/offer', implode(' ', $report['blocks']));
        $this->assertContains('demo', app(Modules::class)->names());
        $this->assertArrayHasKey('resources/js/measurement/demo/counter.ts', array_flip($this->toPublish()));
    }

    public function test_the_command_that_deletes_files_keeps_those_of_a_module_that_is_off(): void
    {
        $disk = Storage::fake('public');
        DB::table('demo_products')->insert(['name' => 'chair']);

        foreach (['media/chair.png', 'media/chair-480.webp', 'media/lamp.png'] as $path) {
            $disk->put($path, 'x');
            touch($disk->path($path), now()->subHours(2)->getTimestamp());
        }

        // As "php artisan optimize" leaves them: without the routes of a module that is off.
        app('router')->setCompiledRoutes(app('router')->getRoutes()->compile());

        $this->artisan('narvi:media:orphans', ['--delete' => true])->expectsOutputToContain('kept media/chair.png, 1 KB, used by the product "chair"')->assertSuccessful();
        $this->assertSame(['media/chair-480.webp', 'media/chair.png'], $disk->allFiles());
    }

    /**
     * @return list<string>
     */
    private function toPublish(): array
    {
        $this->boot();
        Artisan::call('narvi:modules', ['--json' => true]);

        return (new Publisher(storage_path('nowhere'), app(Modules::class)))->publish(write: false)['demo']['created'];
    }

    public function test_the_caches_of_another_state_are_removed_or_nothing_changes(): void
    {
        $file = storage_path('routes.php');
        $config = storage_path('config.php');
        [$_ENV['APP_ROUTES_CACHE'], $_ENV['APP_CONFIG_CACHE']] = [$file, $config];

        try {
            // What cannot be deleted as a file.
            File::makeDirectory($file);

            try {
                app(ModuleSwitch::class)->turn('demo', true);
                $this->fail('The routes of before are still there.');
            } catch (ValidationException $exception) {
                $this->assertStringContainsString('narvi:modules:turn demo on', $exception->getMessage());
                $this->assertSame([], Site::current()->modules);
            }

            File::deleteDirectory($file);
            File::put($file, '<?php');
            File::put($config, '<?php');
            app(ModuleSwitch::class)->turn('demo', true);
            $this->assertFileDoesNotExist($file);
            $this->assertFileDoesNotExist($config);
            $this->assertSame(['demo' => true], Site::current()->modules);
        } finally {
            unset($_ENV['APP_ROUTES_CACHE'], $_ENV['APP_CONFIG_CACHE']);
        }
    }

    /**
     * Turn a module on or off, then start again.
     */
    private function turn(string $module, bool $on): void
    {
        app(ModuleSwitch::class)->turn($module, $on);
        $this->boot();
    }

    private function boot(): void
    {
        DB::disconnect();
        $this->refreshApplication();
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  list<stdClass>  $children
     */
    private static function block(string $id, string $type, array $props = [], array $children = []): stdClass
    {
        return (object) ['id' => $id, 'type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => $children];
    }
}
