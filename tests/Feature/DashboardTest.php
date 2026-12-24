<?php

namespace Tests\Feature;

use App\Installation\Checks;
use App\Models\Media;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Modules\Modules;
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
                    'setup' => ['homePage' => false, 'header' => false, 'registrationClosed' => false, 'storageLink' => false],
                    'moduleSetup' => [],
                    'rendering' => json_decode((string) json_encode(Checks::rendering()), true),
                    'update' => null,
                ]));

        $home->update(['published_at' => now()]);
        Site::current()->save(['header' => $home->blocks]);
        Setting::write(Setting::REGISTRATION_OPEN, false);
        File::link(Storage::disk('public')->path(''), "$public/storage");

        $this->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('administration.setup', ['homePage' => true, 'header' => true, 'registrationClosed' => true, 'storageLink' => true]));
    }
}
