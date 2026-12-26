<?php

namespace Narvi\Seo\Tests;

use App\Mcp\Servers\NarviServer;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Modules\Modules;
use Narvi\Seo\ListMissing;
use Narvi\Seo\MissingAddress;
use Tests\TestCase;

class MissingAddressTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadModule('seo');

        Page::factory()->create(['path' => '/']);
    }

    public function test_an_address_is_counted_with_nothing_about_who_asked(): void
    {
        $this->travelTo('2026-12-01 10:00:00');
        $this->get('/Caff%C3%A8?email=ada@example.com', ['Referer' => 'http://localhost/menu?q=ada', 'User-Agent' => 'Secret'])->assertNotFound();
        $this->travelTo('2026-12-02 10:00:00');
        $this->get('/Caff%C3%A8', ['Referer' => 'https://elsewhere.example/page'])->assertNotFound();

        $this->assertSame([[
            'path' => '/Caffè', 'hits' => 2, 'referrer' => '/menu', 'first_seen_at' => '2026-12-01 10:00:00', 'last_seen_at' => '2026-12-02 10:00:00',
        ]], array_map(fn (object $row): array => (array) $row, DB::table('seo_missing_addresses')->get()->all()));
    }

    public function test_a_page_with_a_secret_in_its_address_is_never_written_down(): void
    {
        $this->get('/gone', ['Referer' => 'http://localhost/shop/orders/'.str_repeat('aB3x', 12)])->assertNotFound();
        $this->assertDatabaseHas('seo_missing_addresses', ['path' => '/gone', 'referrer' => null]);
    }

    public function test_probes_and_what_is_not_a_missing_page_are_left_out(): void
    {
        Page::factory()->create(['path' => '/about']);
        Redirect::add('/old', '/about');
        Redirect::add('/gone', null);

        foreach (['/wp-login.php', '/blog/wp-admin/setup.php', '/.env', '/api/.git/config', '/wp-content/plugins/x.php', '/'.str_repeat('a', 300)] as $probe) {
            $this->get($probe)->assertNotFound();
        }

        $this->get('/old')->assertMovedPermanently();
        $this->get('/gone')->assertGone();
        $this->get('/about')->assertOk();
        $this->getJson('/nowhere')->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/admin/nowhere')->assertNotFound();
        $this->assertDatabaseEmpty('seo_missing_addresses');

        $this->get('/wp-content/uploads/2019/menu.pdf')->assertNotFound();
        $this->assertDatabaseCount('seo_missing_addresses', 1);
    }

    public function test_the_log_has_a_limit_and_keeps_what_people_ask_for(): void
    {
        $row = fn (int $number, int $hits): array => ['path' => "/p-$number", 'hits' => $hits, 'referrer' => null, 'first_seen_at' => now()->subDays(10), 'last_seen_at' => now()->subDays(9)->addMinutes($number)];
        MissingAddress::query()->insert(array_map(fn (int $number): array => $row($number, $number === 1 ? 5 : 1), range(1, MissingAddress::MAX_ROWS)));

        $this->get('/new')->assertNotFound();

        $this->assertDatabaseCount('seo_missing_addresses', MissingAddress::MAX_ROWS);
        $this->assertSame(['/new', '/p-1'], MissingAddress::query()->whereIn('path', ['/new', '/p-1', '/p-2'])->orderBy('path')->pluck('path')->all());
    }

    public function test_a_full_log_takes_a_new_address_however_often_the_others_were_asked_for(): void
    {
        $now = now();
        MissingAddress::query()->insert(array_map(fn (int $number): array => ['path' => "/junk-$number", 'hits' => 2, 'referrer' => null, 'first_seen_at' => $now, 'last_seen_at' => $now], range(1, MissingAddress::MAX_ROWS)));

        $this->travel(1)->seconds();

        // Also while other new ones come.
        foreach (['/old-shop', '/other-1', '/other-2', '/old-shop'] as $path) {
            $this->get($path)->assertNotFound();
            $this->travel(1)->hours();
        }

        $this->assertDatabaseCount('seo_missing_addresses', MissingAddress::MAX_ROWS);
        $this->assertSame(2, MissingAddress::query()->find('/old-shop')?->hits);
    }

    public function test_an_address_that_a_draft_holds_is_shown_without_a_redirect(): void
    {
        $page = Page::factory()->create(['path' => '/new']);
        Redirect::add('/old', '/new');
        $page->update(['published_at' => null]);
        // The list puts the last one seen first: within one moment the path decides.
        $this->freezeTime();

        foreach (['/new', '/old', '/other'] as $path) {
            $this->get($path)->assertNotFound();
        }

        NarviServer::tool(ListMissing::class)->assertStructuredContentPaths(['total' => 3, 'addresses.0.draft' => '/new', 'addresses.1.draft' => '/new', 'addresses.2.draft' => null]);
        $this->actingAs(User::factory()->admin()->create())->get('/admin/seo/missing')->assertInertia(fn (Assert $page) => $page
            ->where('addresses.data.1.path', '/old')
            ->where('addresses.data.1.draft', '/new')
            ->where('addresses.data.1.redirectUrl', null)
            ->whereNot('addresses.data.2.redirectUrl', null));
    }

    public function test_what_nobody_asks_for_is_deleted_by_the_scheduler(): void
    {
        foreach (['/old-one' => 91, '/new-one' => 89] as $path => $days) {
            $this->travelTo(now()->subDays($days), fn () => MissingAddress::record($path, null));
        }

        $command = array_find(app(Schedule::class)->events(), fn (Event $event): bool => str_contains((string) $event->command, 'MissingAddress'));
        $this->assertSame('0 0 * * *', $command?->expression);
        Artisan::call('model:prune', ['--model' => [MissingAddress::class]]);

        $this->assertSame(['/new-one'], MissingAddress::query()->pluck('path')->all());
    }

    public function test_people_and_agents_find_what_still_needs_a_redirect(): void
    {
        Page::factory()->create(['path' => '/about']);

        foreach (['/once', '/100% wool?', '/100% wool?', '/about', '/moved'] as $path) {
            MissingAddress::record($path, null);
        }

        Redirect::add('/moved', '/about');

        NarviServer::tool(ListMissing::class)->assertOk()
            ->assertStructuredContentPaths(['addresses.0.path' => '/100%25 wool%3F', 'addresses.0.hits' => 2, 'addresses.1.path' => '/once', 'total' => 2, 'next_page' => null]);
        // What the tool gives is what a redirect takes.
        $this->assertSame('/100% wool?', Redirect::add('/100%25 wool%3F', '/about')->path);

        $this->assertSame([['/once', '1 visit']], collect(app(Modules::class)->dashboardLists['seo']['missing']['rows']())->map(fn (array $row): array => [$row['title'], $row['detail']])->all());

        $this->actingAs(User::factory()->create())->get('/admin/seo/missing')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('modules/seo/missing')
            ->has('addresses.data', 1)
            ->where('addresses.data.0.path', '/once')
            ->where('addresses.data.0.redirectUrl', null));
        $this->actingAs(User::factory()->admin()->create())->get('/admin/seo/missing')->assertInertia(fn (Assert $page) => $page
            ->where('addresses.data.0.redirectUrl', '/admin/site?redirect_from=%2Fonce#redirects'));
    }
}
