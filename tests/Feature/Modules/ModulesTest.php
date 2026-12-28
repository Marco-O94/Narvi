<?php

namespace Tests\Feature\Modules;

use App\Http\Requests\Settings\TokenRequest;
use App\Mcp\Administration;
use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\NarviTool;
use App\Models\Integration;
use App\Models\Page;
use App\Models\Proposal;
use App\Models\User;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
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
use Narvi\Core\Modules\ConsentPolicy;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Modules\Publisher;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use stdClass;
use Tests\fixtures\modules\demo\src\DemoStatistics;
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
        $this->package = storage_path('demo');
    }

    /**
     * @param  callable(Modules, string): void  $register
     */
    #[DataProvider('registrations')]
    public function test_the_same_thing_is_not_added_twice(callable $register): void
    {
        $register($this->modules, 'demo');
        $this->assertSame(['demo'], $this->modules->names());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('already added');
        $register($this->modules, 'demo');
    }

    /**
     * @param  callable(Modules, string): void  $register
     */
    #[DataProvider('registrations')]
    public function test_a_module_cannot_take_the_name_of_the_core_or_of_the_site(callable $register): void
    {
        foreach (['core', 'site', 'Demo', '../demo', "demo\n", ''] as $name) {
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
            'tool' => [fn (Modules $modules, string $name) => $modules->tool($name, DemoReport::class)],
            'navigation' => [fn (Modules $modules, string $name) => $modules->navigation($name, 'Orders', 'home')],
            'summary' => [fn (Modules $modules, string $name) => $modules->summary($name, 'Orders', 'home', fn (): array => ['total' => 1, 'detail' => 'new'])],
            'setup step' => [fn (Modules $modules, string $name) => $modules->setupStep($name, 'Add a product', 'home', fn (): bool => false)],
            'dashboard list' => [fn (Modules $modules, string $name) => $modules->dashboardList($name, 'orders', 'Latest orders', 'The last five.', 'home', fn (): array => [])],
            'structured data' => [fn (Modules $modules, string $name) => $modules->structuredData($name, fn (): array => [])],
            'head' => [fn (Modules $modules, string $name) => $modules->head($name, fn (): array => [])],
            'starter page' => [fn (Modules $modules, string $name) => $modules->starterPage($name, '/shop', 'Shop', '/tmp/shop.json')],
            'source' => [fn (Modules $modules, string $name) => $modules->source($name, 'products', fn (): array => [])],
            'page tab' => [fn (Modules $modules, string $name) => $modules->pageTab($name, 'product', fn (): array => [])],
            'sitemap' => [fn (Modules $modules, string $name) => $modules->sitemap($name, fn (): array => [])],
            'public addresses' => [fn (Modules $modules, string $name) => $modules->publicAddresses($name, fn (): null => null, fn (): bool => false)],
            'translations' => [fn (Modules $modules, string $name) => $modules->translations($name, fn (): null => null)],
            'shared routes' => [fn (Modules $modules, string $name) => $modules->sharedRoutes($name, "$name.site.", fn (): bool => false)],
            'measurement' => [fn (Modules $modules, string $name) => $modules->measurement($name, Counter::class, '/tmp/counter.ts')],
            'integration' => [fn (Modules $modules, string $name) => $modules->integration($name, 'statistics', DemoStatistics::class)],
            'images' => [fn (Modules $modules, string $name) => $modules->images($name, fn (): array => [])],
            'account policy' => [fn (Modules $modules, string $name) => $modules->accountPolicy($name, DemoAccounts::class)],
            'consent policy' => [fn (Modules $modules, string $name) => $modules->consentPolicy($name, DemoConsent::class)],
        ];
    }

    public function test_only_one_module_replaces_the_account_policy(): void
    {
        $this->modules->accountPolicy('demo', DemoAccounts::class);

        $this->expectException(LogicException::class);
        $this->modules->accountPolicy('forum', DemoAccounts::class);
    }

    public function test_only_one_module_says_how_visitors_are_asked(): void
    {
        $this->modules->consentPolicy('demo', DemoConsent::class);

        $this->expectException(LogicException::class);
        $this->modules->consentPolicy('shop', DemoConsent::class);
    }

    public function test_the_composites_of_a_module_are_used_from_its_package(): void
    {
        $this->write('demo/title', self::composite('demo/title'));
        $this->write('other/title', self::composite('other/title'));
        $this->modules->blocks('demo', "$this->package/blocks");

        $blocks = app(BlockRegistry::class)->blocks;

        $this->assertFalse($blocks['demo/title']->installed);
        $this->assertArrayNotHasKey('other/title', $blocks);

        foreach (['blocks', './blocks'] as $directory) {
            Artisan::call('narvi:verify', ['directory' => $directory, '--json' => true, '--no-execute' => true]);
            $report = json_decode(Artisan::output(), true);
            // The published blocks of modules/articles, modules/booking, modules/measurement and modules/shop, whose sources nobody registers here.
            $this->assertSame([], array_filter($report['violations'], fn (array $violation): bool => $violation['rule'] !== 'source' || preg_match('#^blocks/(articles|booking|measurement|shop)/#', $violation['file']) !== 1));
            $this->assertStringEndsWith('demo/blocks/demo/title', implode(' ', $report['blocks']));
        }

        // The gate sees what is wrong in the package too.
        $this->write('demo/title', self::composite('demo/title', ['tree' => self::tree('demo/missing')]));
        Artisan::call('narvi:verify', ['--json' => true, '--no-execute' => true]);
        $this->assertSame(['reference'], array_values(array_diff(array_unique(array_column(json_decode(Artisan::output(), true)['violations'], 'rule')), ['source'])));
    }

    public function test_no_block_is_installed_in_the_namespace_of_a_module(): void
    {
        $rules = fn (array $violations): array => array_map(fn (Violation $violation): string => $violation->rule, $violations);

        // Installed before the module was.
        $this->assertSame([], app(Installer::class)->install(['demo/old' => self::composite('demo/old')]));
        $this->assertArrayHasKey('demo/old', app(BlockRegistry::class)->blocks);

        // The module has no blocks: its namespace is still its own.
        $this->modules->tool('demo', DemoReport::class);
        $this->app->forgetInstance(BlockRegistry::class);
        $this->app->forgetInstance(Installer::class);

        $this->assertArrayNotHasKey('demo/old', app(BlockRegistry::class)->blocks);
        $this->assertSame(['namespace'], $rules(app(Installer::class)->install(['demo/new' => self::composite('demo/new')])));
        $this->assertSame(['namespace'], $rules(app(Installer::class)->install(['demo/old' => self::composite('demo/old')])));
        $this->assertSame([], app(Installer::class)->install(['demonstration/new' => self::composite('demonstration/new')]));
        $this->assertSame([], app(Installer::class)->remove('demo/old'));
        $this->assertDirectoryDoesNotExist("$this->installed/demo/old");

        foreach (['blocks', './blocks'] as $directory) {
            $this->artisan('narvi:make:block', ['type' => 'demo/card', '--directory' => $directory])->expectsOutputToContain('belongs to a module')->assertExitCode(1);
            $this->assertDirectoryDoesNotExist(base_path('blocks/demo'));
        }
    }

    public function test_a_module_that_is_off_stays_off_when_another_package_adds_an_integration_under_its_name(): void
    {
        $this->modules->include(['demo' => ['provider' => ServiceProvider::class]]);
        $this->modules->integration('demo', 'statistics', DemoStatistics::class);

        $this->assertSame(['demo'], $this->modules->names());
        // Null and not an empty list: its blocks are known as those of a module that is off.
        $this->assertSame(['demo' => null], $this->modules->composites());
        $this->assertSame([false], array_column($this->modules->all(), 'on'));
    }

    public function test_publishing_copies_primitives_and_pages_and_says_what_changed(): void
    {
        $project = storage_path('project');
        $primitive = ['block.json' => '{}', 'fixtures.json' => '[]', 'index.tsx' => 'one'];
        $this->write('demo/card', $primitive);
        $this->write('demo/title', self::composite('demo/title'));
        File::ensureDirectoryExists("$this->package/pages/orders");
        File::put("$this->package/pages/orders/index.tsx", 'page');
        $this->modules->blocks('demo', "$this->package/blocks");
        $this->modules->pages('demo', "$this->package/pages");
        File::put("$this->package/counter.ts", 'script');
        $this->modules->measurement('demo', Counter::class, "$this->package/counter.ts");
        $publisher = new Publisher($project, $this->modules);

        $all = ['blocks/demo/card/block.json', 'blocks/demo/card/fixtures.json', 'blocks/demo/card/index.tsx', 'resources/js/pages/modules/demo/orders/index.tsx', 'resources/js/measurement/demo/counter.ts'];
        $created = ['demo' => ['created' => $all, 'updated' => [], 'extra' => []]];

        $this->assertSame($created, $publisher->publish(write: false));
        $this->assertDirectoryDoesNotExist($project);
        $this->assertSame($created, $publisher->publish());
        $this->assertSame('page', File::get("$project/{$all[3]}"));
        $this->assertSame(['demo' => ['created' => [], 'updated' => [], 'extra' => []]], $publisher->publish());

        File::put("$this->package/blocks/demo/card/index.tsx", 'two');
        File::ensureDirectoryExists("$project/blocks/demo/mine");
        File::put("$project/blocks/demo/mine/block.json", 'mine');

        $this->assertSame(['demo' => ['created' => [], 'updated' => [$all[2]], 'extra' => ['blocks/demo/mine/block.json']]], $publisher->publish());
        $this->assertSame('two', File::get("$project/{$all[2]}"));
        $this->assertSame('mine', File::get("$project/blocks/demo/mine/block.json"));
    }

    public function test_the_list_says_what_a_module_adds_and_what_is_wrong(): void
    {
        $this->write('demo/title', self::composite('demo/title'));
        $this->modules->blocks('demo', "$this->package/blocks");
        $this->modules->tool('demo', DemoReport::class);
        $this->modules->navigation('demo', 'Orders', 'home', 'administer');
        $this->modules->summary('demo', 'Orders', 'home', fn (): array => ['total' => 1, 'detail' => 'new']);
        $this->modules->setupStep('demo', 'Add a product', 'home', fn (): bool => false);
        $this->modules->dashboardList('demo', 'latest', 'Latest orders', 'The last five.', 'home', fn (): array => []);
        $this->modules->pageTemplate('demo', 'story', 'Stories', 'home', fn (): array => [], fn (): array => [], fn (): null => null);
        $this->modules->accountPolicy('demo', DemoAccounts::class);
        $this->modules->source('demo', 'products', fn (): array => []);
        File::put("$this->package/counter.ts", 'script');
        $this->modules->measurement('demo', Counter::class, "$this->package/counter.ts");

        $this->modules->integration('demo', 'statistics', DemoStatistics::class);

        $this->assertSame(1, Artisan::call('narvi:modules', ['--json' => true]));
        $report = json_decode(Artisan::output(), true);

        $this->assertFalse($report['ok']);
        $this->assertStringContainsString('no installed package declares it', implode(' ', $report['problems']));
        $this->assertContains([
            'name' => 'demo',
            'package' => null,
            'version' => null,
            'title' => 'Demo',
            'on' => true,
            'switchable' => false,
            'blocks' => ['demo/title'],
            'pages' => false,
            'page_templates' => ['story'],
            'tools' => ['demo_report'],
            'navigation' => [['title' => 'Orders', 'route' => 'home', 'gate' => 'administer']],
            'summaries' => ['Orders'],
            'setup_steps' => ['Add a product'],
            'dashboard_lists' => ['latest'],
            'account_policy' => DemoAccounts::class,
            'consent_policy' => null,
            'structured_data' => false,
            'head' => false,
            'starter_pages' => [],
            'sources' => ['products'],
            'page_tab' => false,
            'sitemap' => false,
            'measurement' => ['counter'],
            'integrations' => ['statistics'],
        ], $report['modules']);
    }

    public function test_the_menu_and_the_dashboard_show_what_modules_add_to_those_who_may_see_it(): void
    {
        $this->modules->navigation('demo', 'Orders', 'admin.pages.index');
        $this->modules->navigation('demo', 'Payments', 'admin.site.edit', 'administer');
        $this->modules->summary('demo', 'Orders', 'admin.pages.index', fn (): array => ['total' => 3, 'detail' => 'to ship'], ['view' => 'drafts']);
        $this->modules->setupStep('demo', 'Add a product', 'admin.pages.index', fn (): bool => false);
        $orders = ['title' => 'Orders', 'icon' => null, 'href' => '/admin/pages?view=drafts'];
        $entry = fn (string $title, string $href, int $waiting): array => ['title' => $title, 'href' => $href, 'group' => 'Demo', 'icon' => null, 'waiting' => $waiting];

        $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('moduleNavigation', []));
        $this->actingAs(User::factory()->unapproved()->create())->get('/account/pending')
            ->assertInertia(fn (Assert $page) => $page->where('moduleNavigation', []));

        $this->actingAs(User::factory()->create())->get('/admin')->assertInertia(fn (Assert $page) => $page
            // A group also for who sees one of its entries.
            ->where('moduleNavigation', [$entry('Orders', '/admin/pages', 3)])
            ->where('moduleSummaries', [[...$orders, 'total' => 3, 'detail' => 'to ship']])
            ->where('administration', null));

        $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('moduleNavigation', [$entry('Orders', '/admin/pages', 3), $entry('Payments', '/admin/site', 0)])
            ->where('administration.moduleSetup', [['label' => 'Add a product', 'href' => '/admin/pages', 'done' => false]]));
    }

    public function test_the_menu_puts_the_modules_in_order_and_survives_a_number_that_cannot_be_read(): void
    {
        Exceptions::fake();
        $this->modules->include([
            'zoo' => ['provider' => ServiceProvider::class, 'title' => 'The zoo', 'icon' => 'inbox', 'position' => 1],
            'ark' => ['provider' => ServiceProvider::class],
        ]);
        $this->modules->navigation('ark', 'Animals', 'admin.pages.index');
        $this->modules->navigation('zoo', 'Cages', 'admin.media.index');
        $this->modules->navigation('zoo', 'Tickets', 'admin.pages.index');
        $this->modules->summary('zoo', 'Tickets', 'admin.pages.index', fn (): array => ['total' => 2, 'detail' => 'to print']);
        $this->modules->summary('zoo', 'Refunds', 'admin.pages.index', fn (): array => ['total' => 1, 'detail' => 'to give']);
        $this->modules->summary('ark', 'Animals', 'admin.pages.index', fn (): array => throw new RuntimeException('It sank.'));

        $menu = $this->modules->menu(fn (): bool => true, true);
        $this->assertSame(['Cages', 'Tickets', 'Animals'], array_column($menu, 'title'));
        $this->assertSame(['The zoo', 'The zoo', null], array_column($menu, 'group'));
        $this->assertSame(['inbox', 'inbox', null], array_column($menu, 'icon'));
        $this->assertSame([0, 3, 0], array_column($menu, 'waiting'));
        Exceptions::assertReported(RuntimeException::class);
        // Nobody asks the modules for a number that is not shown.
        $this->assertSame([0, 0, 0], array_column($this->modules->menu(fn (): bool => true, false), 'waiting'));
    }

    public function test_the_menu_says_what_of_the_core_waits_to_those_who_can_decide(): void
    {
        $this->modules->integration('demo', 'statistics', DemoStatistics::class);
        Integration::query()->create(['name' => 'demo/statistics', 'proposal' => (object) ['site' => '1']]);
        // Of a module that is off.
        Integration::query()->create(['name' => 'gone/service', 'proposal' => (object) ['site' => '1']]);
        User::factory()->unapproved()->create();
        Proposal::query()->create(['page_id' => Page::factory()->create()->id, 'revision' => 1, 'content' => (object) [], 'keep_redirect' => false]);

        $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('waiting', null));
        $this->actingAs(User::factory()->create())->get('/admin')->assertInertia(fn (Assert $page) => $page->where('waiting', ['pages' => 1, 'blocks' => 0, 'integrations' => 0, 'users' => 0]));
        $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertInertia(fn (Assert $page) => $page->where('waiting', ['pages' => 1, 'blocks' => 0, 'integrations' => 1, 'users' => 1]));
    }

    public function test_a_module_adds_structured_data_and_cannot_break_the_page_with_it(): void
    {
        Exceptions::fake();
        $this->modules->structuredData('forum', fn (): array => throw new RuntimeException('No forum.'));
        $this->modules->structuredData('blog', fn (): array => [['@type' => 'Blog', 'name' => "\xB1"]]);
        $this->modules->structuredData('demo', fn (Page $page, Site $site): array => [['@type' => 'Product', 'name' => "$page->title </script> & $site->name"]]);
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
        $this->modules->tool('demo', DemoShip::class);
        $this->modules->tool('demo', DemoCount::class);
        NarviServer::tool(DemoShip::class)->assertOk();
        Site::current()->save(['person_publishes' => true]);

        NarviServer::tool(DemoShip::class)->assertHasErrors()->assertStructuredContentPath('violations.0.rule', 'person');
        NarviServer::tool(DemoCount::class)->assertOk();

        $this->modules->tool('demo', DemoLoose::class);
        Artisan::call('narvi:modules', ['--json' => true]);
        $problems = implode(' ', json_decode(Artisan::output(), true)['problems']);
        $this->assertStringContainsString('DemoLoose of "demo" does not extend', $problems);
        $this->assertStringNotContainsString('DemoShip', $problems);
    }

    public function test_the_tools_of_a_module_follow_the_scopes(): void
    {
        $this->modules->tool('demo', DemoReport::class);
        $this->modules->tool('demo', DemoShip::class);
        $this->modules->tool('demo', DemoRefund::class);

        $allowed = function (User $user, string $scope): array {
            $token = $user->createToken('Agent', TokenRequest::SCOPES[$scope])->plainTextToken;

            return array_values(array_filter(['demo_report', 'demo_ship', 'demo_refund'], function (string $tool) use ($token): bool {
                $this->app['auth']->forgetGuards();

                return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) []]], ['Authorization' => "Bearer $token"])
                    ->assertOk()->json('result.structuredContent.ok');
            }));
        };

        $user = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->assertSame(['demo_report'], $allowed($user, 'read'));
        $this->assertSame(['demo_report', 'demo_ship'], $allowed($user, 'write'));
        $this->assertSame(['demo_report', 'demo_ship'], $allowed($user, 'admin'));
        $this->assertSame(['demo_report', 'demo_ship'], $allowed($admin, 'write'));
        $this->assertSame(['demo_report', 'demo_ship', 'demo_refund'], $allowed($admin, 'admin'));
    }

    public function test_the_log_says_how_a_call_ended_whatever_the_tool_answers(): void
    {
        $this->modules->tool('demo', DemoCount::class);
        $token = User::factory()->create()->createToken('Agent', TokenRequest::SCOPES['write'])->plainTextToken;

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'demo_count', 'arguments' => (object) []]], ['Authorization' => "Bearer $token"])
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
        $this->modules->accountPolicy('demo', DemoAccounts::class);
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
        $this->modules->accountPolicy('demo', ClosedAccounts::class);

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

#[Name('demo_ship')]
class DemoShip extends NarviTool
{
    public function run(): ResponseFactory
    {
        return Response::structured(['ok' => true]);
    }
}

#[Name('demo_count')]
class DemoCount extends NarviTool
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

#[Name('demo_report')]
#[IsReadOnly]
class DemoReport extends DemoShip {}

#[Name('demo_refund')]
class DemoRefund extends DemoShip implements Administration {}

#[Name('demo_loose')]
class DemoLoose extends Tool {}

class DemoAccounts implements AccountPolicy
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

class ClosedAccounts extends DemoAccounts
{
    public function allowsRegistration(): bool
    {
        return false;
    }
}

class DemoConsent implements ConsentPolicy
{
    public function version(): string
    {
        return '1';
    }

    public function isExempt(string $tool, stdClass $settings): bool
    {
        return true;
    }
}
