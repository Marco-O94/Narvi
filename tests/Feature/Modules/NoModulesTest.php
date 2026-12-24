<?php

namespace Tests\Feature\Modules;

use App\Models\Page;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\PackageManifest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Modules\Modules;
use Tests\InstallsBlocks;
use Tests\TestCase;

/**
 * The core as it boots when no package is a module.
 */
class NoModulesTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    public static function setUpBeforeClass(): void
    {
        // The tables of the core alone.
        RefreshDatabaseState::$migrated = false;
    }

    public static function tearDownAfterClass(): void
    {
        // The next class needs the tables of the modules again.
        RefreshDatabaseState::$migrated = false;
    }

    public function createApplication(): Application
    {
        $app = require Application::inferBasePath().'/bootstrap/app.php';

        // Laravel finds the providers of packages here: leave out those of the modules.
        $app->extend(PackageManifest::class, function (PackageManifest $manifest) use ($app): PackageManifest {
            $modules = array_column(array_merge([], ...array_values(Modules::packages($app->basePath('vendor')))), 'package');
            $manifest->providers();
            $manifest->manifest = array_diff_key($manifest->manifest, array_flip($modules));

            return $manifest;
        });

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_no_module_is_registered(): void
    {
        $this->assertSame([], app(Modules::class)->names());

        foreach (Route::getRoutes() as $route) {
            $this->assertMatchesRegularExpression('~^(App|Laravel|Illuminate|Closure|Inertia)\b~', ltrim((string) $route->getActionName(), '\\'));
        }
    }

    public function test_people_register_wait_and_use_the_panel(): void
    {
        $this->post(route('register.store'), ['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertRedirect('/admin');
        $user = User::query()->sole();
        $user->markEmailAsVerified();
        $this->actingAs($user)->get('/admin')->assertRedirect(route('approval.pending'));

        $user->forceFill(['approved_at' => now()])->save();

        $this->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('moduleNavigation', [])
            ->where('moduleSummaries', []));

        foreach (['admin.pages.index', 'admin.pages.create', 'admin.media.index', 'admin.blocks.index'] as $route) {
            $this->get(route($route))->assertOk();
        }

        $user->makeAdministrator();
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('administration.moduleSetup', []));
        $this->get(route('admin.site.edit'))->assertOk();
        $this->withSession(['auth.password_confirmed_at' => time()])->get(route('admin.marketplace.index'))->assertInertia(fn (Assert $page) => $page->where('modules', []));
    }

    public function test_the_public_site_and_the_mcp_server_answer(): void
    {
        $page = Page::factory()->create(['path' => '/']);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia->component('site/page')->has('blocks', count($page->blocks)));
        $this->get('/nowhere')->assertNotFound();
        $this->assertArrayHasKey('core/heading', app(BlockRegistry::class)->blocks);

        $token = User::factory()->create()->createToken('Agent', ['read'])->plainTextToken;
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Authorization' => "Bearer $token"])
            ->assertOk()
            ->assertJsonCount(28, 'result.tools');
    }
}
