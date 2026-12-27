<?php

namespace Tests\Feature;

use App\Dashboard;
use App\Installation\Checks;
use App\Models\Media;
use App\Models\Page;
use App\Models\Revision;
use App\Models\Setting;
use App\Models\User;
use App\Site;
use App\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Modules\Modules;
use RuntimeException;
use Tests\InstallsBlocks;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    public function test_only_verified_and_approved_users_reach_the_dashboard(): void
    {
        $this->assertSame('/admin', route('dashboard', absolute: false));
        $this->get('/admin')->assertRedirect(route('login'));

        $this->actingAs(User::factory()->unverified()->create())
            ->get('/admin')->assertRedirect(route('verification.notice'));

        $this->actingAs(User::factory()->unapproved()->create())
            ->get('/admin')->assertRedirect(route('approval.pending'));
    }

    public function test_the_old_address_leads_to_the_new_one(): void
    {
        $this->get('/dashboard')->assertRedirect('/admin');
    }

    public function test_an_approved_user_sees_the_content_of_the_site_and_nothing_of_its_administration(): void
    {
        $this->travelTo('2026-01-01');
        Page::factory()->count(5)->create();
        $this->travelTo('2026-01-02');
        $draft = Page::factory()->draft()->create(['title' => 'Newest']);
        Media::query()->create(['path' => 'media/a.png', 'name' => 'a.png', 'mime_type' => 'image/png', 'size' => 1, 'width' => 1, 'height' => 1]);

        $this->actingAs(User::factory()->create())->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('counts.published', 5)
                ->where('counts.drafts', 1)
                ->where('counts.proposals', 0)
                ->where('counts.shippedBlocks', count(array_filter(File::glob(base_path('blocks/*/*'), GLOB_ONLYDIR), fn (string $directory): bool => ! in_array(basename(dirname($directory)), app(Modules::class)->off, true))))
                ->where('counts.installedBlocks', 0)
                ->where('counts.media', 1)
                ->has('recentPages', 5)
                ->where('recentPages.0.id', $draft->id)
                ->where('recentPages.0.published', false)
                ->missing('recentPages.0.blocks')
                ->where('administration', null));
    }

    public function test_an_administrator_sees_the_accounts_that_can_be_approved_and_the_setup_left(): void
    {
        // The assets are not in this public directory.
        $this->withoutVite();
        $public = storage_path('public');
        File::ensureDirectoryExists($public);
        $this->app->usePublicPath($public);
        Storage::fake('public');
        config(['filesystems.disks.public.root' => Storage::disk('public')->path('')]);
        User::factory()->unapproved()->create();
        User::factory()->unapproved()->unverified()->create();
        $home = Page::factory()->draft()->create(['path' => '/']);

        $this->actingAs(User::factory()->admin()->create())->get('/admin')
            ->assertInertia(fn (Assert $page) => $page
                ->where('administration', [
                    'pendingAccounts' => 1,
                    'waitingBlocks' => 0,
                    'failingBlocks' => 0,
                    'setup' => ['homePage' => false, 'header' => false, 'registrationClosed' => false, 'storageLink' => false],
                    'moduleSetup' => [],
                    'rendering' => json_decode((string) json_encode(Checks::rendering()), true),
                    'fonts' => json_decode((string) json_encode(Checks::fonts(Theme::defaults())), true),
                    'update' => null,
                ]));

        $home->update(['published_at' => now()]);
        Site::current()->save(['header' => $home->blocks]);
        Setting::write(Setting::REGISTRATION_OPEN, false);
        File::link(Storage::disk('public')->path(''), "$public/storage");

        $this->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('administration.setup', ['homePage' => true, 'header' => true, 'registrationClosed' => true, 'storageLink' => true]));
    }

    public function test_a_site_that_never_changed_the_dashboard_shows_the_default_one_to_everybody(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('sections', Dashboard::DEFAULT)
            ->where('customise', null));

        $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('sections', Dashboard::DEFAULT)
            ->where('customise.default', Dashboard::DEFAULT)
            ->where('customise.revision', 0)
            ->where('customise.components.0.name', 'core/needs-attention'));
    }

    public function test_an_administrator_closes_a_component_for_everybody_and_customise_can_bring_it_back(): void
    {
        $this->deleteJson('/admin/dashboard/core/setup')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->deleteJson('/admin/dashboard/core/setup')->assertForbidden();
        $this->assertNull(Site::current()->dashboard);

        $this->actingAs(User::factory()->admin()->create());
        $this->delete('/admin/dashboard/core/clock')->assertNotFound();

        // The second click of two finds nothing to close.
        foreach (range(1, 2) as $click) {
            $this->delete('/admin/dashboard/core/setup')->assertRedirect(route('dashboard'))->assertInertiaFlash('toast.message', '"Set up your site" is no longer on the dashboard. Customise brings it back.');
        }

        $this->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('sections', [Dashboard::DEFAULT[0], ['columns' => [['core/needs-attention', 'core/server-rendering']]], Dashboard::DEFAULT[2]])
            ->where('customise.revision', 1));
    }

    public function test_closing_a_component_keeps_that_of_a_module_that_is_off(): void
    {
        Site::current()->save(['dashboard' => [['columns' => [['core/setup', 'demo/orders'], ['core/recent-pages']], 'wide' => true]]]);

        $this->actingAs(User::factory()->admin()->create())->delete('/admin/dashboard/core/setup')->assertRedirect(route('dashboard'));

        $this->assertEquals([(object) ['columns' => [['demo/orders'], ['core/recent-pages']], 'wide' => true]], Site::current()->dashboard);
    }

    public function test_a_local_site_does_not_warn_about_rendering_until_an_administrator_asks(): void
    {
        config(['inertia.ssr.enabled' => false]);
        $this->app->detectEnvironment(fn (): string => 'local');
        $start = [Dashboard::DEFAULT[0], ['columns' => [['core/needs-attention', 'core/setup']]], Dashboard::DEFAULT[2]];
        $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('sections', $start)
            ->where('customise.default', $start)
            // The renderer is not asked for a warning that nobody sees.
            ->where('administration.rendering', null));

        Dashboard::save(Site::current(), Dashboard::DEFAULT);
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('sections', Dashboard::DEFAULT)
            ->where('administration.rendering.status', 'warning'));

        Dashboard::save(Site::current(), $start);
        $this->assertNull(Site::current()->dashboard);
    }

    public function test_only_an_administrator_changes_the_layout_and_everybody_gets_it(): void
    {
        $sections = [['columns' => [['core/at-a-glance'], [], ['core/recent-pages']]], ['columns' => [['core/setup'], []], 'wide' => true]];
        $this->putJson(route('admin.dashboard.update'), ['sections' => $sections, 'revision' => 0])->assertUnauthorized();
        $this->actingAs($user = User::factory()->create());
        $this->putJson(route('admin.dashboard.update'), ['sections' => $sections, 'revision' => 0])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->put(route('admin.dashboard.update'), ['sections' => [[...$sections[0], 'wide' => false], $sections[1]], 'revision' => 0])
            ->assertRedirect(route('dashboard'))->assertInertiaFlash('toast.type', 'success');
        $this->actingAs($user)->get('/admin')->assertInertia(fn (Assert $page) => $page->where('sections', $sections));
        $this->assertSame('dashboard changed', Revision::query()->sole()->summary);
    }

    public function test_a_layout_that_is_not_valid_or_is_based_on_an_old_revision_changes_nothing(): void
    {
        Site::current()->save(['name' => 'Oak']);
        $this->actingAs(User::factory()->admin()->create());
        $save = fn (mixed $sections, mixed $revision = 1) => $this->putJson(route('admin.dashboard.update'), ['sections' => $sections, 'revision' => $revision]);

        $save([['columns' => [['core/setup', 'core/<script>']]]])->assertUnprocessable()->assertOnlyJsonValidationErrors('sections/0/columns/0/1');
        $save(null)->assertUnprocessable()->assertOnlyJsonValidationErrors('sections');
        $save(Dashboard::DEFAULT, null)->assertUnprocessable()->assertOnlyJsonValidationErrors('revision');
        $save(Dashboard::DEFAULT, 0)->assertUnprocessable()->assertOnlyJsonValidationErrors(['revision' => 'This site was changed']);

        $this->assertNull(Site::current()->dashboard);
        $this->assertSame(1, Site::current()->revision);
    }

    public function test_the_default_layout_is_not_kept_as_a_change(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->put(route('admin.dashboard.update'), ['sections' => [['columns' => [['core/setup']]]], 'revision' => 0]);
        $this->assertNotNull(Site::current()->dashboard);

        $this->put(route('admin.dashboard.update'), ['sections' => Dashboard::DEFAULT, 'revision' => 1])->assertSessionHasNoErrors();
        $this->assertNull(Site::current()->dashboard);
    }

    public function test_the_list_of_a_module_is_shown_to_who_may_see_it_and_goes_away_with_the_module(): void
    {
        $this->app->instance(Modules::class, $modules = new Modules);
        $rows = fn (): array => [['title' => '#12', 'detail' => 'paid', 'href' => '/admin/pages', 'at' => now()->toImmutable()->setDate(2026, 1, 2)->setTime(3, 4)], ['title' => '#11', 'detail' => 'sent']];
        $modules->dashboardList('demo', 'orders', 'Latest orders', 'The last five orders.', 'admin.pages.index', $rows);
        $modules->dashboardList('demo', 'payments', 'Latest payments', 'The last five payments.', 'admin.site.edit', $rows, 'administer');
        $modules->dashboardList('demo', 'broken', 'Broken', 'Cannot be read.', 'admin.pages.index', fn () => throw new RuntimeException('Not there.'));
        $modules->dashboardList('demo', 'apart', 'Apart', 'Nobody placed it.', 'admin.pages.index', fn () => $this->fail('Asked for a list that is not on the dashboard.'));
        $sections = [['columns' => [['demo/orders', 'demo/payments', 'core/recent-pages', 'demo/broken']]]];
        app(Dashboard::class)->save(Site::current(), $sections);
        Exceptions::fake();

        $this->actingAs(User::factory()->create())->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('sections', $sections)
            ->where('lists', ['demo/orders' => ['title' => 'Latest orders', 'icon' => null, 'href' => '/admin/pages', 'rows' => [
                ['title' => '#12', 'detail' => 'paid', 'href' => '/admin/pages', 'at' => '2026-01-02T03:04:00+00:00'],
                ['title' => '#11', 'detail' => 'sent', 'href' => null, 'at' => null],
            ]]]));
        Exceptions::assertReported(RuntimeException::class);

        $this->actingAs($administrator = User::factory()->admin()->create())->get('/admin')
            ->assertInertia(fn (Assert $page) => $page->has('lists.demo/payments')->where('customise.components.5.name', 'demo/orders'));

        $this->app->instance(Modules::class, new Modules);
        $this->actingAs($administrator)->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('sections', [['columns' => [['core/recent-pages']]]])
            ->where('lists', [])
            ->has('customise.components', 5));
        // It is back with the module.
        $this->assertSame('demo/orders', Site::current()->dashboard[0]->columns[0][0]);
    }

    public function test_a_list_keeps_its_place_when_the_rest_is_changed_while_its_module_is_off(): void
    {
        $this->app->instance(Modules::class, $modules = new Modules);
        $modules->include(['demo' => ['provider' => ServiceProvider::class, 'title' => 'Demo shop', 'icon' => 'store']]);
        Dashboard::save(Site::current(), [['columns' => [['demo/orders', 'core/setup'], []]]]);
        $this->actingAs(User::factory()->admin()->create());

        $page = $this->get('/admin')->assertOk()->viewData('page')['props'];
        $this->assertSame([['columns' => [['demo/orders', 'core/setup'], []]]], $page['sections']);
        $this->assertSame([], (array) $page['lists']);
        $off = array_column($page['customise']['components'], null, 'name')['demo/orders'];
        $this->assertSame(['Demo shop (off): orders', 'store'], [$off['title'], $off['icon']]);

        $this->put(route('admin.dashboard.update'), ['sections' => [['columns' => [['core/setup'], ['demo/orders']]]], 'revision' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['demo/orders'], Site::current()->dashboard[0]->columns[1]);

        // Who takes it away sees it go, and cannot place it again before the module is on.
        $this->put(route('admin.dashboard.update'), ['sections' => [['columns' => [['core/setup']]]], 'revision' => 2])->assertSessionHasNoErrors();
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->has('customise.components', 5));
        $this->put(route('admin.dashboard.update'), ['sections' => [['columns' => [['demo/orders']]]], 'revision' => 3])->assertSessionHasErrors('sections/0/columns/0/0');
    }

    public function test_an_old_state_of_the_site_brings_back_its_dashboard(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Dashboard::class)->save(Site::current(), [['columns' => [['core/setup']]]]);

        $this->post(route('admin.site.restore', 0), ['revision' => 1])->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
        $this->assertNull(Site::current()->dashboard);
    }
}
