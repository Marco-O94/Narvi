<?php

namespace Tests\Feature\Updates;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\GetUpdates;
use App\Models\Setting;
use App\Models\User;
use App\Updates\Installation;
use App\Updates\Preflight;
use App\Updates\ReleaseKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Mcp\Server\Tool;
use ReflectionProperty;
use Tests\TestCase;

class PanelTest extends TestCase
{
    use FakesASite, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAs(User::factory()->admin()->create());
        $this->write('storage/updates/heartbeat', '');
    }

    public function test_only_an_administrator_opens_it_and_a_change_needs_the_password(): void
    {
        $this->publish();

        foreach ([['post', 'admin.updates.store'], ['put', 'admin.updates.automatic']] as [$method, $route]) {
            $this->$method(route($route), ['version' => '1.1.0', 'level' => 'all'])->assertRedirect(route('password.confirm'));
        }

        // The person comes back to a screen that says so, once.
        $this->get(route('admin.updates.index'))->assertInertia(fn (Assert $page) => $page->where('wasInterrupted', true));
        $this->get(route('admin.updates.index'))->assertInertia(fn (Assert $page) => $page->where('wasInterrupted', false));

        $this->actingAs(User::factory()->create());
        $this->confirmed();

        foreach ([['get', 'admin.updates.index'], ['post', 'admin.updates.check'], ['post', 'admin.updates.store'], ['put', 'admin.updates.automatic']] as [$method, $route]) {
            $this->$method(route($route), ['version' => '1.1.0', 'level' => 'all'])->assertForbidden();
        }

        $this->get(route('admin.updates.log', '20270101-000000-000-1.0.0-1.1.0'))->assertForbidden();
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('administration', null));
        $this->assertNoRequest();
        $this->assertSame('off', Setting::automaticUpdates());
    }

    public function test_it_shows_the_release_what_is_new_and_that_nothing_stops_it(): void
    {
        $this->publish(about: ['security' => true]);

        $this->get(route('admin.updates.index'))->assertInertia(fn (Assert $page) => $page
            ->component('admin/updates')
            ->where('installed', '1.0.0')
            ->where('mode', 'on')
            ->where('releases', [['version' => '1.1.0', 'date' => '2027-01-20', 'security' => true, 'notes' => ['Added' => ['News of 1.1.0.']]]])
            ->where('choices', ['1.1.0'])
            ->where('checkError', null)
            ->where('hasScheduler', true)
            ->where('open', null)
            ->where('outcome', null)
            ->missing('preflight')
            ->loadDeferredProps(fn (Assert $page) => $page->where('preflight', ['stops' => ['1.1.0' => []], 'withoutCopy' => [], 'changes' => null])));

        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('administration.update', ['version' => '1.1.0', 'state' => 'security']));
        // Neither screen waits for the network.
        Http::assertSentCount(1);
    }

    public function test_a_fix_of_the_same_version_is_a_second_choice_and_what_cannot_be_reached_is_none(): void
    {
        $far = ['requires' => ['narvi' => '1.2.0'] + $this->entry('1.3.0')['requires']] + $this->entry('1.3.0');
        $this->publishIndex([$far, $this->entry('1.2.0'), $this->entry('1.0.2'), $this->entry('1.0.1')]);
        $this->post(route('admin.updates.check'))->assertRedirect();

        $this->get(route('admin.updates.index'))->assertInertia(fn (Assert $page) => $page
            ->where('releases.0.version', '1.3.0')
            ->where('choices', ['1.2.0', '1.0.2']));

        foreach (['1.3.0', '1.0.1', '1.0.0', '9.9.9'] as $version) {
            $this->confirmed()->post(route('admin.updates.store'), ['version' => $version])->assertSessionHasErrors('version');
        }

        $this->assertNoRequest();
    }

    public function test_the_button_leaves_a_request_and_changes_nothing_else(): void
    {
        $this->publish();
        $before = $this->snapshot();

        $this->confirmed()->post(route('admin.updates.store'), ['version' => '1.1.0'])->assertRedirect(route('admin.updates.index'));

        $this->assertSame($before, $this->snapshot());
        $request = json_decode($this->read('storage/updates/request.json'), true);
        $this->assertSame(['1.1.0', null, false, auth()->id()], [$request['version'], $request['changes'], $request['without_copy'], $request['by']]);

        $this->get(route('admin.updates.index'))->assertInertia(fn (Assert $page) => $page
            ->where('open', ['state' => 'waiting', 'version' => '1.1.0', 'progress' => $request['progress']]));

        // A second click does not ask twice.
        $this->post(route('admin.updates.store'), ['version' => '1.1.0'])->assertSessionHasErrors('version');

        $this->travel(16)->minutes();
        touch("$this->site/storage/updates/request.json");
        $this->write('storage/updates/request.json', (string) json_encode(['at' => time() - 16 * 60] + $request));
        $this->get(route('admin.updates.index'))->assertInertia(fn (Assert $page) => $page->where('open.state', 'late'));
    }

    public function test_consent_counts_for_the_files_that_were_shown(): void
    {
        $this->publish();
        $this->write('releases/1.0.0/app/Code.php', 'mine');

        $consent = app(Preflight::class)->fingerprint(app(Preflight::class)->lost());
        $this->get(route('admin.updates.index'))->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $page) => $page
            ->where('preflight.stops', ['1.1.0' => []])
            ->where('preflight.changes.total', 1)
            ->where('preflight.changes.files', [['path' => 'releases/1.0.0/app/Code.php', 'kind' => 'changed']])
            ->where('preflight.changes.consent', $consent)));

        foreach ([[], ['changes' => str_repeat('a', 64)]] as $wrong) {
            $this->confirmed()->post(route('admin.updates.store'), ['version' => '1.1.0', ...$wrong])->assertSessionHasErrors('changes');
        }

        $this->write('releases/1.0.0/app/Code.php', 'mine again');
        $this->post(route('admin.updates.store'), ['version' => '1.1.0', 'changes' => $consent])->assertSessionHasErrors('changes');
        $this->assertNoRequest();

        $this->write('releases/1.0.0/app/Code.php', 'mine');
        $this->post(route('admin.updates.store'), ['version' => '1.1.0', 'changes' => $consent])->assertSessionHasNoErrors();
        $this->assertSame($consent, json_decode($this->read('storage/updates/request.json'), true)['changes']);
    }

    public function test_without_pg_dump_a_person_has_to_agree(): void
    {
        config(['narvi.pg_dump' => '/nowhere']);
        $this->publish(about: ['migrations' => ['2099_01_01_000000_new']]);

        $this->get(route('admin.updates.index'))->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $page) => $page
            ->where('preflight.withoutCopy', fn ($reasons): bool => str_contains($reasons['1.1.0'], 'NARVI_PG_DUMP') && ! str_contains($reasons['1.1.0'], '--without'))));

        $this->confirmed()->post(route('admin.updates.store'), ['version' => '1.1.0'])->assertSessionHasErrors('database_copy');
        $this->post(route('admin.updates.store'), ['version' => '1.1.0', 'without_copy' => true])->assertSessionHasNoErrors();
        $this->assertTrue(json_decode($this->read('storage/updates/request.json'), true)['without_copy']);
    }

    public function test_what_nobody_can_agree_to_stops_the_button(): void
    {
        $this->publish();
        $this->write('releases/1.0.0/composer.json', 'mine');

        $this->get(route('admin.updates.index'))->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $page) => $page
            ->where('preflight.stops', fn ($stops): bool => $stops['1.1.0'][0]['name'] === 'own_code' && $stops['1.1.0'][0]['fix'] !== null)));

        $this->confirmed()->post(route('admin.updates.store'), ['version' => '1.1.0', 'without_copy' => true])->assertSessionHasErrors('own_code');
        $this->assertNoRequest();
    }

    public function test_without_cron_there_is_no_button(): void
    {
        $this->publish();
        touch("$this->site/storage/updates/heartbeat", time() - 301);

        $this->get(route('admin.updates.index'))->assertInertia(fn (Assert $page) => $page->where('hasScheduler', false)->where('root', $this->site));
        $this->confirmed()->post(route('admin.updates.store'), ['version' => '1.1.0'])->assertSessionHasErrors('version');
        $this->assertNoRequest();
    }

    public function test_notify_and_git_show_the_release_without_a_button_and_off_shows_the_version_only(): void
    {
        $this->publish();
        $this->confirmed();

        foreach (['notify', 'git', 'off'] as $mode) {
            config(['narvi.updates' => $mode === 'git' ? 'on' : $mode]);
            $this->runsAs('1.0.0', $mode !== 'git');

            $this->get(route('admin.updates.index'))->assertInertia(fn (Assert $page) => $page
                ->where('installed', '1.0.0')
                ->where('mode', $mode === 'off' ? 'off' : 'notify')
                ->where('choices', [])
                ->has('releases', $mode === 'off' ? 0 : 1));
            $this->post(route('admin.updates.store'), ['version' => '1.1.0'])->assertNotFound();
            $this->put(route('admin.updates.automatic'), ['level' => 'all'])->assertNotFound();
            $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('administration.update', $mode === 'off' ? null : ['version' => '1.1.0', 'state' => 'available']));
        }

        $this->post(route('admin.updates.check'))->assertNotFound();
        $this->assertNoRequest();
    }

    public function test_a_check_that_fails_keeps_what_was_known_and_says_why(): void
    {
        $this->publish();
        $this->answers[self::SOURCE.'/latest/download/releases.json'] = Http::response(str_replace('1.1.0', '1.1.1', $this->publishIndex([$this->entry('1.1.0')])));

        $this->post(route('admin.updates.check'))->assertRedirect();
        $this->travel(8)->days();

        $this->get(route('admin.updates.index'))->assertInertia(fn (Assert $page) => $page
            ->where('checkError', fn (string $error): bool => str_starts_with($error, 'The answer of the official source could not be verified.'))
            ->where('isStale', true)
            ->where('choices', ['1.1.0']));
    }

    public function test_a_version_without_keys_offers_nothing(): void
    {
        $this->publish();
        $this->app->instance(ReleaseKeys::class, new ReleaseKeys([]));

        $this->get(route('admin.updates.index'))->assertInertia(fn (Assert $page) => $page->where('releases', [])->where('choices', []));
        $this->confirmed()->post(route('admin.updates.store'), ['version' => '1.1.0'])->assertSessionHasErrors('version');
        $this->assertNoRequest();
    }

    public function test_a_failed_update_stays_on_the_screens_until_one_works(): void
    {
        $this->publish(artisan: self::REFUSES);
        $result = $this->updater()->run('1.1.0');
        $this->travel(1)->hours();

        $this->get(route('admin.updates.index'))->assertInertia(fn (Assert $page) => $page
            ->where('outcome.state', 'failed')
            ->where('outcome.message', $result['message'])
            ->where('runs.0.id', $result['run']));
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('administration.update', ['version' => '1.1.0', 'state' => 'failed']));

        $this->get(route('admin.updates.log', $result['run']))->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
            ->assertSee('Preflight');
        $this->get(route('admin.updates.log', '20270101-000000-000-1.0.0-1.1.0'))->assertNotFound();

        // What fixes it comes first.
        $this->publish('1.1.1', about: ['security' => true]);
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('administration.update', ['version' => '1.1.1', 'state' => 'security']));

        $this->travelBack();
        $this->publish('1.1.1');
        $this->updater()->run('1.1.1');
        $this->runsAs('1.1.1');
        $this->get(route('admin.updates.index'))->assertInertia(fn (Assert $page) => $page->where('outcome.state', 'done')->has('runs', 2));
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('administration.update', null));

        // After a way back by hand.
        $this->runsAs('1.0.0');
        $this->get(route('admin.updates.index'))->assertInertia(fn (Assert $page) => $page->where('outcome', null));
    }

    public function test_the_level_of_the_automatic_updates_is_one_of_three(): void
    {
        $this->confirmed()->put(route('admin.updates.automatic'), ['level' => 'fixes'])->assertSessionHasNoErrors();
        $this->put(route('admin.updates.automatic'), ['level' => 'always'])->assertSessionHasErrors('level');

        $this->get(route('admin.updates.index'))->assertInertia(fn (Assert $page) => $page->where('automatic', 'fixes')->where('sendsMail', false));
    }

    public function test_an_agent_reads_the_releases(): void
    {
        $this->publish(about: ['security' => true]);
        Setting::write(Setting::AUTOMATIC_UPDATES, 'fixes');

        NarviServer::tool(GetUpdates::class)->assertOk()->assertStructuredContentPaths([
            'installed' => '1.0.0',
            'installation' => 'archive',
            'available' => '1.1.0',
            'security' => true,
            'automatic' => 'fixes',
            'releases' => [['version' => '1.1.0', 'date' => '2027-01-20', 'security' => true, 'notes' => ['Added' => ['News of 1.1.0.']]]],
        ]);
        // The answer of the last check, and no new one.
        Http::assertSentCount(1);

        config(['narvi.updates' => 'off']);
        NarviServer::tool(GetUpdates::class)->assertOk()->assertStructuredContentPaths(['available' => null, 'automatic' => 'off', 'releases' => []]);
    }

    public function test_no_tool_can_ask_for_an_update_or_configure_one(): void
    {
        $this->publish();
        $before = $this->snapshot();
        $arguments = [
            'version' => '1.1.0', 'to' => '1.1.0', 'level' => 'all', 'automatic' => 'all', 'updates' => 'all', 'automatic_updates' => 'all', 'update' => true, 'install' => true,
            'changes' => null, 'without_copy' => true, 'revision' => 0, 'name' => 'Site', 'id' => 1, 'path' => '/a', 'title' => 'A', 'blocks' => [], 'type' => 'site/a',
        ];
        $tools = (new ReflectionProperty(NarviServer::class, 'tools'))->getDefaultValue();
        $this->assertContains(GetUpdates::class, $tools);

        /** @var class-string<Tool> $tool */
        foreach ($tools as $tool) {
            NarviServer::tool($tool, $arguments);
            // With only what it knows, so that the call is not refused for the rest.
            $known = array_keys((array) (app($tool)->toArray()['inputSchema']['properties'] ?? []));
            NarviServer::tool($tool, array_intersect_key($arguments, array_flip($known)));
        }

        $this->assertNoRequest();
        $this->assertSame('off', Setting::automaticUpdates());
        // Its lock is all that a refused block leaves.
        $this->assertSame($before, array_diff_key($this->snapshot(), ['storage/app/blocks/.lock' => '']));
        File::isDirectory("$this->site/storage/updates/runs") && $this->fail('A tool started an update.');
    }

    private function runsAs(string $version, bool $fromArchive = true): void
    {
        $this->app->instance(Installation::class, new Installation($this->site, $version, $fromArchive));

        // A route keeps its controller for the next request of the test.
        foreach (Route::getRoutes() as $route) {
            $route->flushController();
        }
    }

    private function confirmed(): static
    {
        return $this->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function assertNoRequest(): void
    {
        $this->assertFileDoesNotExist("$this->site/storage/updates/request.json");
    }
}
