<?php

namespace Narvi\Measurement\Tests;

use App\Mcp\Servers\NarviServer;
use App\Models\Integration;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Site;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Modules\Modules;
use Narvi\Measurement\Count;
use Narvi\Measurement\GetResults;
use Narvi\Measurement\ListChanges;
use Narvi\Measurement\Results;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ResultsTest extends TestCase
{
    use RefreshDatabase;

    private const array PLAUSIBLE = ['address' => 'https://stats.example.com', 'script' => 'pa-AbC12_x', 'site' => 'oak.example'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadModule('measurement');
        Http::preventStrayRequests();
        $this->travelTo('2026-12-24 05:30:00');
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $answers
     * @param  list<array{string, string, int}>  $expected
     */
    #[DataProvider('tools')]
    public function test_the_scheduler_reads_a_day_from_each_tool(string $name, array $settings, array $answers, array $expected, string $header): void
    {
        $key = $name === 'google-analytics' ? $this->googleKey() : 'secret-key';
        $this->connect($name, $settings, $key);
        Http::fake(array_map(fn (mixed $answer) => is_array($answer) ? Http::response($answer) : $answer, $answers));

        $this->read();

        $connection = Integration::connected("measurement/$name");
        $this->assertNull($connection?->error);
        $this->assertNotNull($connection?->worked_at);
        $this->assertSame($expected, Count::query()->where('day', '2026-12-23')->orderBy('path')->orderBy('event')->get()->map(fn (Count $count): array => [$count->path, $count->event, $count->count])->all());
        // The key opens the numbers, and is never in an address, which logs keep.
        Http::assertSent(fn (Request $request): bool => $header === '' ? $request['token_auth'] === 'secret-key' : $request->hasHeader('Authorization', $header));
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'secret-key'));
    }

    /**
     * @return array<string, array{string, array<string, mixed>, array<string, mixed>, list<array{string, string, int}>, string}>
     */
    public static function tools(): array
    {
        return [
            'matomo' => ['matomo', ['address' => 'https://stats.example.com/matomo/', 'site' => 3], [
                'https://stats.example.com/matomo/index.php' => fn (Request $request) => Http::response($request['method'] === 'Actions.getPageUrls'
                    ? [['label' => '/about', 'url' => 'https://oak.example/about/', 'nb_hits' => 7, 'nb_visits' => 5], ['label' => 'Others', 'nb_hits' => 2]]
                    : [['label' => 'form_sent', 'nb_events' => 3], ['label' => 'something else', 'nb_events' => 9]]),
            ], [['', 'form_sent', 3], ['', 'page_view', 2], ['/about', 'page_view', 7]], ''],
            'google-analytics' => ['google-analytics', ['measurementId' => 'G-ABC123DEF4', 'property' => '123456789'], [
                'https://oauth2.googleapis.com/token' => ['access_token' => 'pass'],
                'https://analyticsdata.googleapis.com/v1beta/properties/123456789:runReport' => ['rows' => [
                    ['dimensionValues' => [['value' => '/about'], ['value' => 'page_view']], 'metricValues' => [['value' => '7']]],
                    ['dimensionValues' => [['value' => '/about'], ['value' => 'generate_lead']], 'metricValues' => [['value' => '2']]],
                    ['dimensionValues' => [['value' => '(other)'], ['value' => 'page_view']], 'metricValues' => [['value' => '9']]],
                ]],
            ], [['', 'page_view', 9], ['/about', 'form_sent', 2], ['/about', 'page_view', 7]], 'Bearer pass'],
            'plausible' => ['plausible', self::PLAUSIBLE, [
                'https://stats.example.com/api/v2/query' => fn (Request $request) => Http::response(['results' => $request['metrics'] === ['pageviews']
                    ? [['dimensions' => ['/about'], 'metrics' => [7]], ['dimensions' => ['/about/'], 'metrics' => [1]]]
                    : [['dimensions' => ['/about', 'Form: Submission'], 'metrics' => [2]], ['dimensions' => ['/about', 'Own goal'], 'metrics' => [9]]]]),
            ], [['', 'page_view', 0], ['/about', 'form_sent', 2], ['/about', 'page_view', 8]], 'Bearer secret-key'],
            'posthog' => ['posthog', ['region' => 'eu', 'projectKey' => 'phc_abc123', 'project' => '77'], [
                'https://eu.posthog.com/api/projects/77/query/' => ['results' => [['/about', '$pageview', 7], [null, 'form_sent', 2]]],
            ], [['', 'form_sent', 2], ['', 'page_view', 0], ['/about', 'page_view', 7]], 'Bearer secret-key'],
            'umami' => ['umami', ['address' => 'https://cloud.umami.is', 'website' => '94db1cb1-74f4-4a40-ad6c-962362670409'], [
                'https://api.umami.is/v1/websites/94db1cb1-74f4-4a40-ad6c-962362670409/metrics/expanded*' => [['name' => '/about', 'pageviews' => 7, 'visits' => 5]],
                'https://api.umami.is/v1/websites/94db1cb1-74f4-4a40-ad6c-962362670409/metrics?*' => [['x' => 'form_sent', 'y' => 2]],
            ], [['', 'form_sent', 2], ['', 'page_view', 0], ['/about', 'page_view', 7]], 'Bearer secret-key'],
        ];
    }

    public function test_visitors_do_not_get_what_only_the_server_needs(): void
    {
        Page::factory()->create(['path' => '/']);
        $this->connect('plausible', self::PLAUSIBLE);
        Http::fake();

        $answer = $this->get('/')->assertInertia(fn (Assert $page) => $page->where('measurement.tools.0.settings', ['address' => 'https://stats.example.com', 'script' => 'pa-AbC12_x']));
        $this->assertStringNotContainsString('secret-key', (string) $answer->getContent());
        Http::assertNothingSent();
    }

    public function test_it_reads_the_missing_days_and_the_last_ones_again(): void
    {
        $this->connect('plausible', self::PLAUSIBLE);
        Http::fake(['*' => Http::response(['results' => []])]);

        $this->read();
        // Two questions for each day.
        Http::assertSentCount(60);
        $this->read();
        Http::assertSentCount(60 + 2 * 29);
        $this->read();
        Http::assertSentCount(60 + 2 * 29 + 2 * 3);
        // A day without visits is a day that was read.
        $this->assertSame(56, Count::query()->count());

        // Another site: its numbers do not follow those of the first.
        Integration::connected('measurement/plausible')?->update(['settings' => (object) [...self::PLAUSIBLE, 'site' => 'elm.example']]);
        $this->assertSame([], (new Results)->sources());
        $this->read();
        $this->assertSame(30, Count::query()->count());
    }

    public function test_the_numbers_stay_when_a_tool_refuses(): void
    {
        Exceptions::fake();
        $this->connect('plausible', self::PLAUSIBLE);
        $this->counted('/about', 'page_view', '2026-12-20', 5);
        $this->read(['results' => []]);

        foreach ([
            'refused the key' => fn () => Http::response(['error' => "Wrong secret-key\0"], 401),
            'did not give the numbers' => fn () => throw new ConnectionException('private address'),
        ] as $error => $answer) {
            $this->travel(1)->days();
            Http::swap(new Factory);
            Http::fake(['*' => $answer]);
            $this->read();

            $source = (new Results)->sources()[0];
            $this->assertStringContainsString($error, (string) $source['error']);
            $this->assertStringNotContainsString('secret-key', (string) $source['error']);
            $this->assertStringNotContainsString('private address', (string) $source['error']);
            $this->assertSame('2026-12-23', $source['to']);
        }
    }

    public function test_an_agent_reads_the_site_and_a_page_with_its_old_address(): void
    {
        NarviServer::tool(GetResults::class)->assertHasErrors(['No statistics tool gives its numbers']);

        $this->travelTo('2026-11-01 10:00:00');
        $page = Page::factory()->create(['path' => '/old', 'title' => 'About us']);
        $this->travelTo('2026-12-10 10:00:00');
        $page->fill(['path' => '/about'])->save(['keep_redirect' => true]);
        $this->travelTo('2026-12-24 05:30:00');
        $this->connect('plausible', self::PLAUSIBLE);
        $this->daysRead(56);
        $this->counted('/about', 'page_view', '2026-12-20', 100);
        $this->counted('/old', 'page_view', '2026-12-01', 50);
        $this->counted('/old', 'page_view', '2026-11-10', 60);
        $this->counted('/about', 'form_sent', '2026-12-20', 4);
        $this->counted('/about', 'form_sent', '2026-11-10', 1);
        $this->counted('/other', 'page_view', '2026-12-20', 7);
        $this->counted('/other', 'page_view', '2026-10-29', 1);

        NarviServer::tool(GetResults::class)->assertOk()->assertStructuredContentPaths([
            'sources.0.title' => 'Plausible', 'sources.0.counts' => 'agreed', 'sources.0.compared' => true,
            'sources.0.from' => '2026-11-26', 'sources.0.to' => '2026-12-23',
            'sources.0.events.0' => ['event' => 'page_view', 'count' => 157, 'before' => 61, 'change' => 'more'],
            // Four against one is nothing yet.
            'sources.0.events.1' => ['event' => 'form_sent', 'count' => 4, 'before' => 1, 'change' => 'no clear change'],
            'total' => 3, 'pages.0.path' => '/about', 'pages.0.page_id' => $page->id, 'pages.0.title' => 'About us',
            'pages.0.events' => ['form_sent' => 4, 'page_view' => 100],
            'pages.1.path' => '/old', 'pages.1.page_id' => null,
        ]);
        NarviServer::tool(GetResults::class, ['path' => '/about/'])->assertOk()->assertStructuredContentPaths([
            'page_id' => $page->id, 'sources.0.events.0.count' => 150, 'sources.0.events.0.before' => 60,
        ]);
        NarviServer::tool(GetResults::class, ['path' => "/a\0"])->assertHasErrors();
        // Not the numbers of the whole site.
        NarviServer::tool(GetResults::class, ['path' => '/about%0A'])->assertHasErrors(['control character']);

        // With only the last days there is nothing to compare with.
        Count::query()->where('day', '<', '2026-11-26')->delete();
        NarviServer::tool(GetResults::class)->assertStructuredContentPaths(['sources.0.compared' => false, 'sources.0.events.0.before' => null, 'sources.0.events.0.change' => null]);
    }

    public function test_an_agent_sees_what_changed_next_to_how_the_numbers_moved(): void
    {
        $this->travelTo('2026-12-01 10:00:00');
        $page = Page::factory()->create(['path' => '/about', 'title' => 'About us']);
        $draft = Page::factory()->draft()->create(['path' => '/draft']);
        $this->travelTo('2026-12-10 10:00:00');
        $page->fill(['title' => 'About'])->save(['summary' => 'Shorter title']);
        $page->fill(['title' => 'Us'])->save(['summary' => 'Even shorter']);
        $draft->fill(['title' => 'Still a draft'])->save();
        $this->travelTo('2026-12-22 10:00:00');
        Site::current()->save(['name' => 'Oak']);
        $draft->fill(['published_at' => now()])->save(['summary' => 'Published']);
        $this->travelTo('2026-12-24 06:00:00');

        // Without a tool it is still the history.
        NarviServer::tool(ListChanges::class)->assertOk()->assertStructuredContentPaths(['sources' => [], 'changes.0.numbers' => []]);

        $this->connect('plausible', self::PLAUSIBLE);
        $this->daysRead(56);
        $this->counted('/about', 'page_view', '2026-12-03', 40);
        $this->counted('/about', 'page_view', '2026-12-10', 999);
        $this->counted('/about', 'page_view', '2026-12-17', 10);
        $this->counted('/about', 'page_view', '2026-12-18', 999);

        NarviServer::tool(ListChanges::class)->assertOk()->assertStructuredContentPaths([
            'total' => 4,
            'changes.0.page_id' => null, 'changes.0.day' => '2026-12-22', 'changes.0.summaries' => ['name changed'],
            // The week after is not over.
            'changes.0.numbers.0.events' => null,
            'changes.1.page_id' => $draft->id, 'changes.1.summaries' => ['Published'],
            'changes.2.page_id' => $page->id, 'changes.2.day' => '2026-12-10', 'changes.2.title' => 'Us', 'changes.2.summaries' => ['Shorter title', 'Even shorter'],
            'changes.2.numbers.0.events' => [['event' => 'page_view', 'count' => 10, 'before' => 40, 'change' => 'less']],
            'changes.3.page_id' => $page->id, 'changes.3.day' => '2026-12-01', 'changes.3.summaries' => ['published'],
        ]);
        NarviServer::tool(ListChanges::class, ['path' => '/about'])->assertOk()->assertStructuredContentPaths(['total' => 2]);
        NarviServer::tool(ListChanges::class, ['path' => '/none'])->assertHasErrors(['No page has this path']);
    }

    public function test_the_days_before_the_tool_was_there_are_not_a_before(): void
    {
        $page = $this->on('2026-11-01', fn () => Page::factory()->create(['path' => '/about']));
        $this->on('2026-12-16', fn () => $page->fill(['title' => 'New'])->save());
        $this->connect('plausible', self::PLAUSIBLE);
        $this->daysRead(56);

        foreach (range(14, 23) as $day) {
            $this->counted('/about', 'page_view', "2026-12-$day", 50);
        }

        NarviServer::tool(GetResults::class)->assertOk()->assertStructuredContentPaths([
            'sources.0.from' => '2026-12-14', 'sources.0.to' => '2026-12-23', 'sources.0.compared' => false,
            'sources.0.events' => [['event' => 'page_view', 'count' => 500, 'before' => null, 'change' => null]],
        ]);
        NarviServer::tool(ListChanges::class, ['path' => '/about'])->assertStructuredContentPath('changes.0.numbers.0.events', null);
    }

    public function test_the_first_day_is_that_of_the_first_number(): void
    {
        $this->connect('plausible', self::PLAUSIBLE);
        $answer = fn (Request $request) => $request['date_range'][0] < '2026-12-21' ? Http::response(['error' => 'Slow down.'], 429) : Http::response(['results' => $request['metrics'] === ['pageviews'] ? [['dimensions' => ['/'], 'metrics' => [100]]] : []]);
        Http::fake(['*' => $answer]);
        $this->read();

        NarviServer::tool(GetResults::class)->assertOk()->assertStructuredContentPaths(['sources.0.from' => '2026-12-21', 'sources.0.to' => '2026-12-23', 'sources.0.events.0.count' => 300, 'sources.0.compared' => false]);
    }

    public function test_a_page_has_the_numbers_of_the_days_on_which_it_was_at_an_address(): void
    {
        $moved = $this->on('2026-11-01', fn () => Page::factory()->create(['path' => '/services']));
        $old = $this->on('2026-11-01', fn () => Page::factory()->create(['path' => '/about']));
        // Without a redirect.
        $this->on('2026-12-10', fn () => $moved->fill(['path' => '/work'])->save());
        $this->on('2026-12-10', fn () => $old->delete());
        $new = $this->on('2026-12-10', fn () => Page::factory()->create(['path' => '/about']));
        $this->connect('plausible', self::PLAUSIBLE);
        $this->daysRead(56);
        $this->counted('/services', 'page_view', '2026-10-29', 1);

        foreach (range(3, 17) as $day) {
            $date = sprintf('2026-12-%02d', $day);
            $this->counted($day < 10 ? '/services' : '/work', 'page_view', $date, 20);
            $this->counted('/about', 'page_view', $date, 20);
        }

        $changes = NarviServer::tool(ListChanges::class)->assertOk();
        $rows = [];
        $changes->assertStructuredContent(function ($json) use (&$rows): void {
            $rows = $json->toArray()['changes'];
            $json->etc();
        });
        $numbers = array_column(array_filter($rows, fn (array $row): bool => $row['day'] === '2026-12-10'), 'numbers', 'page_id');
        $this->assertSame(['event' => 'page_view', 'count' => 140, 'before' => 140, 'change' => 'no clear change'], $numbers[$moved->id][0]['events'][0]);
        $this->assertSame(['event' => 'page_view', 'count' => 0, 'before' => 140, 'change' => 'less'], $numbers[$old->id][0]['events'][0]);
        $this->assertSame(['event' => 'page_view', 'count' => 140, 'before' => 0, 'change' => 'more'], $numbers[$new->id][0]['events'][0]);

        // An older site had the first address, with the same tool.
        NarviServer::tool(GetResults::class, ['path' => '/work'])->assertStructuredContentPaths(['sources.0.events.0.count' => 300, 'sources.0.events.0.before' => 1]);
    }

    public function test_a_setting_of_the_panel_is_not_a_change_for_visitors(): void
    {
        Site::current()->save(['person_publishes' => true]);
        Site::current()->save(['person_publishes' => false, 'google_verification' => 'abc']);
        Site::current()->save(['dashboard' => [['columns' => [['core/setup']]]]]);
        NarviServer::tool(ListChanges::class)->assertOk()->assertStructuredContentPath('total', 0);

        Site::current()->save(['person_publishes' => true, 'name' => 'Oak']);
        NarviServer::tool(ListChanges::class)->assertStructuredContentPath('changes.0.summaries', ['who may publish, name changed']);
    }

    public function test_a_key_that_never_worked_says_so(): void
    {
        $this->connect('plausible', self::PLAUSIBLE);
        NarviServer::tool(GetResults::class)->assertHasErrors(['Plausible is connected with a key and has given no numbers yet. The first ones come']);
        Http::fake(['*' => Http::response(['error' => 'No.'], 401)]);
        $this->read();

        NarviServer::tool(GetResults::class)->assertHasErrors(['Plausible refused the key']);
        $this->actingAs(User::factory()->create())->get('/admin/measurement/results')->assertInertia(fn (Assert $inertia) => $inertia
            ->where('sources', [])->where('silent', [['title' => 'Plausible', 'error' => 'Plausible refused the key. It said: No.']]));
    }

    public function test_a_person_sees_them_in_the_panel_and_beside_the_page(): void
    {
        $page = Page::factory()->create(['path' => '/about', 'title' => 'About us']);
        $this->connect('plausible', self::PLAUSIBLE);
        $this->daysRead(56);
        $this->counted('/about', 'page_view', '2026-12-20', 12);
        $this->counted('/about', 'page_view', '2026-10-29', 3);

        $this->get('/admin/measurement/results')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/admin/measurement/results')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->component('modules/measurement/results')
            ->where('connectUrl', null)
            ->where('sources.0.events.0.count', 12)
            // One of each day that is compared, with the views of all the pages.
            ->has('sources.0.days', 56)
            ->where('sources.0.days.0', ['day' => '2026-10-29', 'count' => 3])
            ->where('sources.0.days.52', ['day' => '2026-12-20', 'count' => 12])
            ->where('sources.0.pages', [['path' => '/about', 'events' => ['page_view' => 12]]])
            ->where('changes.0.path', '/about'));
        $this->get("/admin/pages/{$page->id}/edit")->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->where('moduleParts.0.name', 'measurement/results')
            ->where('moduleParts.0.last', true)
            ->where('moduleParts.0.props.sources.0.events.0.count', 12));
        $this->assertSame([['title' => '/about', 'detail' => '12 views in Plausible']], collect(app(Modules::class)->dashboardLists['measurement']['pages']['rows']())->all());
    }

    public function test_the_test_of_the_panel_says_whether_the_key_works(): void
    {
        $connection = $this->connect('plausible', self::PLAUSIBLE);
        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => time()]);
        Http::fake([
            'https://stats.example.com/js/*' => Http::response(''),
            'https://stats.example.com/api/*' => Http::sequence()->push(['error' => 'No.'], 401)->push(['results' => [['dimensions' => ['/about'], 'metrics' => [7]]]])->push(['results' => []]),
        ]);

        $this->post('/admin/integrations/measurement/plausible/test')->assertRedirect();
        $this->assertStringContainsString('Plausible refused the key', (string) $connection->refresh()->error);
        $this->post('/admin/integrations/measurement/plausible/test')->assertRedirect();
        $this->assertStringContainsString('counted 7 page views yesterday', session('inertia.flash_data')['tested']['received']);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    private function on(string $day, Closure $change): mixed
    {
        $this->travelTo("$day 10:00:00");
        $result = $change();
        $this->travelTo('2026-12-24 05:30:00');

        return $result;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function connect(string $name, array $settings, string $key = 'secret-key'): Integration
    {
        return Integration::query()->create(['name' => "measurement/$name", 'settings' => (object) $settings, 'secrets' => ['key' => $key], 'connected_at' => now()]);
    }

    /**
     * @param  array<string, mixed>|null  $answer  of every service
     */
    private function read(?array $answer = null): void
    {
        if ($answer !== null) {
            Http::fake(['*' => Http::response($answer)]);
        }

        $event = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => $event->description === 'measurement-results');
        $this->assertSame('30 5 * * *', $event?->expression);
        $event->run($this->app);
    }

    private function daysRead(int $days): void
    {
        Setting::write('measurement.counted', (object) ['measurement/plausible' => 'https://stats.example.com/oak.example']);

        foreach (range(1, $days) as $ago) {
            $this->counted('', 'page_view', CarbonImmutable::parse('2026-12-24')->subDays($ago)->toDateString(), 0);
        }
    }

    private function counted(string $path, string $event, string $day, int $count): void
    {
        Count::query()->insert(['tool' => 'measurement/plausible', 'day' => $day, 'path' => $path, 'event' => $event, 'count' => $count]);
    }

    private function googleKey(): string
    {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]) ?: self::fail('No key.'), $private);

        return (string) json_encode(['client_email' => 'reader@example.iam.gserviceaccount.com', 'private_key' => $private]);
    }
}
