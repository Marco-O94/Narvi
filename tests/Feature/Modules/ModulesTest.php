<?php

namespace Tests\Feature\Modules;

use App\Http\Requests\Settings\TokenRequest;
use App\Mcp\Administration;
use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\NarviTool;
use App\Models\Page;
use App\Models\User;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use JsonException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use LogicException;
use Monolog\Handler\TestHandler;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Modules\AccountPolicy;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Modules\Publisher;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\InstallsBlocks;
use Tests\TestCase;

class ModulesTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    private Modules $modules;

    private string $package;

    protected function setUp(): void
    {
        parent::setUp();

        // Only what each test registers, whatever is installed.
        $this->app->instance(Modules::class, $this->modules = new Modules);
        $this->package = storage_path('shop');
    }

    /**
     * @param  callable(Modules, string): void  $register
     */
    #[DataProvider('registrations')]
    public function test_the_same_thing_is_not_added_twice(callable $register): void
    {
        $register($this->modules, 'shop');
        $this->assertSame(['shop'], $this->modules->names());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('already added');
        $register($this->modules, 'shop');
    }

    /**
     * @param  callable(Modules, string): void  $register
     */
    #[DataProvider('registrations')]
    public function test_a_module_cannot_take_the_name_of_the_core_or_of_the_site(callable $register): void
    {
        foreach (['core', 'site', 'Shop', '../shop', "shop\n", ''] as $name) {
            try {
                $register($this->modules, $name);
                $this->fail("\"$name\" was accepted.");
            } catch (InvalidArgumentException) {
                $this->assertSame([], $this->modules->names());
            }
        }
    }

    /**
     * @return array<string, array{callable(Modules, string): void}>
     */
    public static function registrations(): array
    {
        return [
            'blocks' => [fn (Modules $modules, string $name) => $modules->blocks($name, '/tmp')],
            'pages' => [fn (Modules $modules, string $name) => $modules->pages($name, '/tmp')],
            'tool' => [fn (Modules $modules, string $name) => $modules->tool($name, ShopReport::class)],
            'navigation' => [fn (Modules $modules, string $name) => $modules->navigation($name, 'Orders', 'home')],
            'summary' => [fn (Modules $modules, string $name) => $modules->summary($name, 'Orders', 'home', fn (): array => ['total' => 1, 'detail' => 'new'])],
            'setup step' => [fn (Modules $modules, string $name) => $modules->setupStep($name, 'Add a product', 'home', fn (): bool => false)],
            'structured data' => [fn (Modules $modules, string $name) => $modules->structuredData($name, fn (): array => [])],
            'source' => [fn (Modules $modules, string $name) => $modules->source($name, 'products', fn (): array => [])],
            'sitemap' => [fn (Modules $modules, string $name) => $modules->sitemap($name, fn (): array => [])],
            'measurement' => [fn (Modules $modules, string $name) => $modules->measurement($name, Counter::class, '/tmp/counter.ts')],
            'account policy' => [fn (Modules $modules, string $name) => $modules->accountPolicy($name, ShopAccounts::class)],
        ];
    }

    public function test_only_one_module_replaces_the_account_policy(): void
    {
        $this->modules->accountPolicy('shop', ShopAccounts::class);

        $this->expectException(LogicException::class);
        $this->modules->accountPolicy('forum', ShopAccounts::class);
    }

    public function test_the_composites_of_a_module_are_used_from_its_package(): void
    {
        $this->write('shop/title', self::composite('shop/title'));
        $this->write('other/title', self::composite('other/title'));
        $this->modules->blocks('shop', "$this->package/blocks");

        $blocks = app(BlockRegistry::class)->blocks;

        $this->assertFalse($blocks['shop/title']->installed);
        $this->assertArrayNotHasKey('other/title', $blocks);

        foreach (['blocks', './blocks'] as $directory) {
            Artisan::call('narvi:verify', ['directory' => $directory, '--json' => true, '--no-execute' => true]);
            $report = json_decode(Artisan::output(), true);
            $this->assertTrue($report['ok']);
            $this->assertStringEndsWith('shop/blocks/shop/title', implode(' ', $report['blocks']));
        }

        // The gate sees what is wrong in the package too.
        $this->write('shop/title', self::composite('shop/title', ['tree' => self::tree('shop/missing')]));
        Artisan::call('narvi:verify', ['--json' => true, '--no-execute' => true]);
        $this->assertSame(['reference'], array_unique(array_column(json_decode(Artisan::output(), true)['violations'], 'rule')));
    }

    public function test_no_block_is_installed_in_the_namespace_of_a_module(): void
    {
        $rules = fn (array $violations): array => array_map(fn (Violation $violation): string => $violation->rule, $violations);

        // Installed before the module was.
        $this->assertSame([], app(Installer::class)->install(['shop/old' => self::composite('shop/old')]));
        $this->assertArrayHasKey('shop/old', app(BlockRegistry::class)->blocks);

        // The module has no blocks: its namespace is still its own.
        $this->modules->tool('shop', ShopReport::class);
        $this->app->forgetInstance(BlockRegistry::class);
        $this->app->forgetInstance(Installer::class);

        $this->assertArrayNotHasKey('shop/old', app(BlockRegistry::class)->blocks);
        $this->assertSame(['namespace'], $rules(app(Installer::class)->install(['shop/new' => self::composite('shop/new')])));
        $this->assertSame(['namespace'], $rules(app(Installer::class)->install(['shop/old' => self::composite('shop/old')])));
        $this->assertSame([], app(Installer::class)->install(['shopping/new' => self::composite('shopping/new')]));
        $this->assertSame([], app(Installer::class)->remove('shop/old'));
        $this->assertDirectoryDoesNotExist("$this->installed/shop/old");

        foreach (['blocks', './blocks'] as $directory) {
            $this->artisan('narvi:make:block', ['type' => 'shop/card', '--directory' => $directory])->expectsOutputToContain('belongs to a module')->assertExitCode(1);
            $this->assertDirectoryDoesNotExist(base_path('blocks/shop'));
        }
    }

    public function test_publishing_copies_primitives_and_pages_and_says_what_changed(): void
    {
        $project = storage_path('project');
        $primitive = ['block.json' => '{}', 'fixtures.json' => '[]', 'index.tsx' => 'one'];
        $this->write('shop/card', $primitive);
        $this->write('shop/title', self::composite('shop/title'));
        File::ensureDirectoryExists("$this->package/pages/orders");
        File::put("$this->package/pages/orders/index.tsx", 'page');
        $this->modules->blocks('shop', "$this->package/blocks");
        $this->modules->pages('shop', "$this->package/pages");
        File::put("$this->package/counter.ts", 'script');
        $this->modules->measurement('shop', Counter::class, "$this->package/counter.ts");
        $publisher = new Publisher($project, $this->modules);

        $all = ['blocks/shop/card/block.json', 'blocks/shop/card/fixtures.json', 'blocks/shop/card/index.tsx', 'resources/js/pages/modules/shop/orders/index.tsx', 'resources/js/measurement/shop/counter.ts'];
        $created = ['shop' => ['created' => $all, 'updated' => [], 'extra' => []]];

        $this->assertSame($created, $publisher->publish(write: false));
        $this->assertDirectoryDoesNotExist($project);
        $this->assertSame($created, $publisher->publish());
        $this->assertSame('page', File::get("$project/{$all[3]}"));
        $this->assertSame(['shop' => ['created' => [], 'updated' => [], 'extra' => []]], $publisher->publish());

        File::put("$this->package/blocks/shop/card/index.tsx", 'two');
        File::ensureDirectoryExists("$project/blocks/shop/mine");
        File::put("$project/blocks/shop/mine/block.json", 'mine');

        $this->assertSame(['shop' => ['created' => [], 'updated' => [$all[2]], 'extra' => ['blocks/shop/mine/block.json']]], $publisher->publish());
        $this->assertSame('two', File::get("$project/{$all[2]}"));
        $this->assertSame('mine', File::get("$project/blocks/shop/mine/block.json"));
    }

    public function test_the_list_says_what_a_module_adds_and_what_is_wrong(): void
    {
        $this->write('shop/title', self::composite('shop/title'));
        $this->modules->blocks('shop', "$this->package/blocks");
        $this->modules->tool('shop', ShopReport::class);
        $this->modules->navigation('shop', 'Orders', 'home', 'administer');
        $this->modules->summary('shop', 'Orders', 'home', fn (): array => ['total' => 1, 'detail' => 'new']);
        $this->modules->setupStep('shop', 'Add a product', 'home', fn (): bool => false);
        $this->modules->accountPolicy('shop', ShopAccounts::class);
        $this->modules->source('shop', 'products', fn (): array => []);
        File::put("$this->package/counter.ts", 'script');
        $this->modules->measurement('shop', Counter::class, "$this->package/counter.ts");

        $this->assertSame(1, Artisan::call('narvi:modules', ['--json' => true]));
        $report = json_decode(Artisan::output(), true);

        $this->assertFalse($report['ok']);
        $this->assertStringContainsString('no installed package declares it', implode(' ', $report['problems']));
        $this->assertContains([
            'name' => 'shop',
            'package' => null,
            'version' => null,
            'title' => 'Shop',
            'on' => true,
            'switchable' => false,
            'blocks' => ['shop/title'],
            'pages' => false,
            'tools' => ['shop_report'],
            'navigation' => [['title' => 'Orders', 'route' => 'home', 'gate' => 'administer']],
            'summaries' => ['Orders'],
            'setup_steps' => ['Add a product'],
            'account_policy' => ShopAccounts::class,
            'structured_data' => false,
            'sources' => ['products'],
            'sitemap' => false,
            'measurement' => ['counter'],
        ], $report['modules']);
    }

    public function test_the_menu_and_the_dashboard_show_what_modules_add_to_those_who_may_see_it(): void
    {
        $this->modules->navigation('shop', 'Orders', 'admin.pages.index');
        $this->modules->navigation('shop', 'Payments', 'admin.site.edit', 'administer');
        $this->modules->summary('shop', 'Orders', 'admin.pages.index', fn (): array => ['total' => 3, 'detail' => 'to ship']);
        $this->modules->setupStep('shop', 'Add a product', 'admin.pages.index', fn (): bool => false);
        $orders = ['title' => 'Orders', 'href' => '/admin/pages'];

        $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('moduleNavigation', []));
        $this->actingAs(User::factory()->unapproved()->create())->get('/account/pending')
            ->assertInertia(fn (Assert $page) => $page->where('moduleNavigation', []));

        $this->actingAs(User::factory()->create())->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('moduleNavigation', [$orders])
            ->where('moduleSummaries', [[...$orders, 'total' => 3, 'detail' => 'to ship']])
            ->where('administration', null));

        $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('moduleNavigation', [$orders, ['title' => 'Payments', 'href' => '/admin/site']])
            ->where('administration.moduleSetup', [['label' => 'Add a product', 'href' => '/admin/pages', 'done' => false]]));
    }

    public function test_a_module_adds_structured_data_and_cannot_break_the_page_with_it(): void
    {
        Exceptions::fake();
        $this->modules->structuredData('forum', fn (): array => throw new RuntimeException('No forum.'));
        $this->modules->structuredData('blog', fn (): array => [['@type' => 'Blog', 'name' => "\xB1"]]);
        $this->modules->structuredData('shop', fn (Page $page, Site $site): array => [['@type' => 'Product', 'name' => "$page->title </script> & $site->name"]]);
        Page::factory()->create(['path' => '/chair', 'title' => 'Chair']);
        Page::factory()->create(['path' => '/hidden', 'noindex' => true]);

        $html = (string) $this->get('/chair')->assertOk()->getContent();
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $script);
        $nodes = json_decode($script[1], true, flags: JSON_THROW_ON_ERROR)['@graph'];
        $this->assertSame(['WebPage', 'Product'], array_column($nodes, '@type'));
        $this->assertSame('Chair </script> & '.config('app.name'), $nodes[1]['name']);
        Exceptions::assertReported(RuntimeException::class);
        Exceptions::assertReported(JsonException::class);

        $this->get('/hidden')->assertDontSee('ld+json')->assertDontSee('Product');
    }

    public function test_a_tool_of_a_module_writes_where_a_person_publishes_only_when_it_says_that_visitors_do_not_see_it(): void
    {
        $this->modules->tool('shop', ShopShip::class);
        $this->modules->tool('shop', ShopCount::class);
        NarviServer::tool(ShopShip::class)->assertOk();
        Site::current()->save(['person_publishes' => true]);

        NarviServer::tool(ShopShip::class)->assertHasErrors()->assertStructuredContentPath('violations.0.rule', 'person');
        NarviServer::tool(ShopCount::class)->assertOk();

        $this->modules->tool('shop', ShopLoose::class);
        Artisan::call('narvi:modules', ['--json' => true]);
        $problems = implode(' ', json_decode(Artisan::output(), true)['problems']);
        $this->assertStringContainsString('ShopLoose of "shop" does not extend', $problems);
        $this->assertStringNotContainsString('ShopShip', $problems);
    }

    public function test_the_tools_of_a_module_follow_the_scopes(): void
    {
        $this->modules->tool('shop', ShopReport::class);
        $this->modules->tool('shop', ShopShip::class);
        $this->modules->tool('shop', ShopRefund::class);

        $allowed = function (User $user, string $scope): array {
            $token = $user->createToken('Agent', TokenRequest::SCOPES[$scope])->plainTextToken;

            return array_values(array_filter(['shop_report', 'shop_ship', 'shop_refund'], function (string $tool) use ($token): bool {
                $this->app['auth']->forgetGuards();

                return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) []]], ['Authorization' => "Bearer $token"])
                    ->assertOk()->json('result.structuredContent.ok');
            }));
        };

        $user = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->assertSame(['shop_report'], $allowed($user, 'read'));
        $this->assertSame(['shop_report', 'shop_ship'], $allowed($user, 'write'));
        $this->assertSame(['shop_report', 'shop_ship'], $allowed($user, 'admin'));
        $this->assertSame(['shop_report', 'shop_ship'], $allowed($admin, 'write'));
        $this->assertSame(['shop_report', 'shop_ship', 'shop_refund'], $allowed($admin, 'admin'));
    }

    public function test_the_log_says_how_a_call_ended_whatever_the_tool_answers(): void
    {
        $this->modules->tool('shop', ShopCount::class);
        $token = User::factory()->create()->createToken('Agent', TokenRequest::SCOPES['write'])->plainTextToken;

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'shop_count', 'arguments' => (object) []]], ['Authorization' => "Bearer $token"])
            ->assertJsonPath('result.isError', false);

        $handler = Log::channel('mcp')->getLogger()->getHandlers()[0];
        $this->assertInstanceOf(TestHandler::class, $handler);
        $this->assertTrue($handler->getRecords()[0]->context['ok']);
    }

    public function test_the_core_opens_registration_and_every_account_waits_for_approval(): void
    {
        $this->register();
        $user = User::query()->sole();

        $this->assertTrue($user->needs_approval);
        $user->markEmailAsVerified();
        $this->actingAs($user)->get('/admin')->assertRedirect(route('approval.pending'));

        $this->flushSession()->actingAs(User::factory()->admin()->create())->get('/admin')
            ->assertInertia(fn (Assert $page) => $page->where('administration.pendingAccounts', 1));
    }

    public function test_a_module_can_let_in_customers_who_never_reach_the_panel(): void
    {
        $this->modules->accountPolicy('shop', ShopAccounts::class);
        User::factory()->unapproved()->create(['name' => 'Employee', 'needs_approval' => true, 'created_at' => now()->subYear()]);

        $this->register();
        $customer = User::query()->where('email', 'test@example.com')->sole();

        // A valid account, with no way into the panel, that nobody is asked to approve.
        $this->assertFalse($customer->needs_approval);
        $this->assertFalse($customer->isApproved());
        $customer->markEmailAsVerified();
        $this->actingAs($customer)->get('/admin')->assertRedirect(route('home'));
        $this->get('/admin/pages')->assertRedirect(route('home'));
        $this->get('/account/pending')->assertRedirect(route('home'));

        $admin = User::factory()->admin()->create();
        $this->flushSession()->actingAs($admin)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('administration.pendingAccounts', 1)
            ->where('administration.setup.registrationClosed', true));
        $this->withSession(['auth.password_confirmed_at' => time()])->get(route('users.index'))->assertInertia(fn (Assert $page) => $page
            ->where('registrationOpen', null)
            ->where('users.data.0.name', 'Employee'));

        // An administrator can still make a colleague of a customer.
        $this->put(route('users.approve', $customer));
        $this->assertTrue($customer->refresh()->isApproved());
    }

    public function test_the_policy_of_a_module_can_close_registration(): void
    {
        $this->modules->accountPolicy('shop', ClosedAccounts::class);

        $this->get(route('register'))->assertNotFound();
        $this->post(route('register.store'))->assertNotFound();
        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('canRegister', false));
    }

    private function register(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            // Never from the request.
            'needs_approval' => '0',
            'approved_at' => '2020-01-01',
        ]);

        $this->assertAuthenticated();
    }

    /**
     * @param  array<string, string>  $files
     */
    private function write(string $type, array $files): void
    {
        File::ensureDirectoryExists("$this->package/blocks/$type");

        foreach ($files as $file => $content) {
            File::put("$this->package/blocks/$type/$file", $content);
        }
    }
}

#[Name('shop_ship')]
class ShopShip extends NarviTool
{
    public function run(): ResponseFactory
    {
        return Response::structured(['ok' => true]);
    }
}

#[Name('shop_count')]
class ShopCount extends NarviTool
{
    public function run(): ResponseFactory
    {
        return Response::structured(['id' => 5]);
    }

    protected function changesPublicSite(Request $request): bool
    {
        return false;
    }
}

#[Name('shop_report')]
#[IsReadOnly]
class ShopReport extends ShopShip {}

#[Name('shop_refund')]
class ShopRefund extends ShopShip implements Administration {}

#[Name('shop_loose')]
class ShopLoose extends Tool {}

class ShopAccounts implements AccountPolicy
{
    public function allowsRegistration(): bool
    {
        return true;
    }

    public function needsApproval(): bool
    {
        return false;
    }
}

class ClosedAccounts extends ShopAccounts
{
    public function allowsRegistration(): bool
    {
        return false;
    }
}
