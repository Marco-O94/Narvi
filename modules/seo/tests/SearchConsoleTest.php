<?php

namespace Narvi\Seo\Tests;

use App\Mcp\Servers\NarviServer;
use App\Models\Integration;
use App\Models\Page;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Narvi\Seo\PagePerformance;
use Narvi\Seo\SearchConsole;
use Tests\TestCase;

class SearchConsoleTest extends TestCase
{
    use RefreshDatabase;

    private const string QUERY = 'https://www.googleapis.com/webmasters/v3/sites/sc-domain%3Aoak.example/searchAnalytics/query';

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadModule('seo');
        config(['app.url' => 'https://www.oak.example']);
        Http::preventStrayRequests();
        $this->travelTo('2026-12-24 05:00:00');
    }

    public function test_the_scheduler_reads_what_people_searched_for_each_page(): void
    {
        $page = Page::factory()->create(['path' => '/tables', 'title' => 'Tables']);
        $this->connect();
        $this->google(
            pages: [
                $this->row(['https://www.oak.example/tables'], 10, 100, 4),
                $this->row(['https://oak.example/tables/?utm_source=x'], 2, 300, 8),
                $this->row(['https://shop.oak.example/tables'], 99, 999, 1),
                $this->row(['https://www.oak.example/old'], 1, 5, 30),
            ],
            queries: [
                $this->row(['https://www.oak.example/tables', 'oak table'], 3, 50, 2),
                $this->row(['https://oak.example/tables/?utm_source=x', 'oak table'], 0, 50, 4),
                $this->row(['https://www.oak.example/tables', '2026'], 4, 9, 1),
                ...array_map(fn (int $number): array => $this->row(['https://www.oak.example/tables', "rare $number"], 0, 1, 50), range(1, 12)),
            ],
            ai: [['keys' => ['https://www.oak.example/tables'], 'clicks' => 1, 'impressions' => 40, 'ctr' => 0.025]],
        );

        $this->event('seo-search-console', '0 5 * * *')->run($this->app);

        NarviServer::tool(PagePerformance::class)->assertOk()->assertStructuredContentPaths([
            'from' => '2026-11-23', 'to' => '2026-12-20', 'total' => 2, 'next_page' => null,
            'pages.0.path' => '/tables', 'pages.0.page_id' => $page->id, 'pages.0.title' => 'Tables',
            'pages.0.clicks' => 12, 'pages.0.impressions' => 400, 'pages.0.position' => fn ($position): bool => $position == 7,
            'pages.0.ai_clicks' => 1, 'pages.0.ai_impressions' => 40,
            'pages.0.queries' => fn ($queries): bool => count($queries) === 10,
            'pages.0.queries.0.query' => '2026', 'pages.0.queries.1.query' => 'oak table', 'pages.0.queries.1.impressions' => 100,
            'pages.1.path' => '/old', 'pages.1.page_id' => null, 'pages.1.ai_clicks' => 0,
        ]);
        NarviServer::tool(PagePerformance::class, ['path' => '/old'])->assertOk()->assertStructuredContentPaths(['total' => 1, 'pages.0.path' => '/old']);
        $this->assertNotNull(Integration::connected(SearchConsole::NAME)?->worked_at);

        Http::assertSent(fn (Request $request): bool => $request->url() !== 'https://oauth2.googleapis.com/token'
            || ($request['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer' && substr_count($request['assertion'], '.') === 2));
        Http::assertSent(fn (Request $request): bool => $request->url() === self::QUERY && $request->hasHeader('Authorization', 'Bearer pass')
            && $request->data() === ['startDate' => '2026-11-23', 'endDate' => '2026-12-20', 'dimensions' => ['page'], 'rowLimit' => 25000, 'scope' => 'generativeAi']);
    }

    public function test_numbers_stay_when_google_does_not_answer_and_no_secret_shows(): void
    {
        $this->connect();
        $this->google([$this->row(['https://www.oak.example/tables'], 10, 100, 4)], [], null);
        $this->read();
        // Without the numbers of the AI features the rest is there.
        $this->assertSame([10, null], [DB::table('seo_search_pages')->value('clicks'), DB::table('seo_search_pages')->value('ai_clicks')]);

        $this->travel(1)->days();

        foreach ([
            'does not let this key read the property' => fn () => Http::response(['error' => ['message' => "No permission\0"]], 403),
            'did not answer' => fn () => throw new ConnectionException('secret address'),
        ] as $error => $answer) {
            Http::swap(new Factory);
            Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'pass']), '*' => $answer]);
            $this->read();
            $connection = Integration::connected(SearchConsole::NAME);

            $this->assertStringContainsString($error, (string) $connection?->error);
            $this->assertStringNotContainsString('secret address', (string) $connection?->error);
            $this->assertTrue($connection?->failed_at > $connection?->worked_at);
            $this->assertDatabaseCount('seo_search_pages', 1);
        }

        $this->get('/')->assertOk();
    }

    public function test_a_property_of_another_site_is_an_error_and_not_an_empty_list(): void
    {
        $connection = $this->connect();
        $this->google([$this->row(['https://www.oak.example/tables'], 10, 100, 4)], [], null);
        $this->read();
        $this->travel(1)->days();
        config(['app.url' => 'https://elm.example']);
        $this->read();

        $connection->refresh();
        $this->assertStringContainsString('sc-domain:oak.example, and none is for a page of https://elm.example/', (string) $connection->error);
        $this->assertTrue($connection->failed_at > $connection->worked_at);
        $this->assertDatabaseCount('seo_search_pages', 1);
        $this->assertFalse((new SearchConsole)->sendTest($connection)['ok']);
    }

    public function test_a_key_that_is_none_and_one_of_a_person(): void
    {
        $connection = $this->connect(['key' => 'not JSON']);
        $this->assertStringContainsString('not the JSON file', (new SearchConsole)->sendTest($connection)['received']);

        $connection->update(['secrets' => ['key' => json_encode(['client_email' => 'a@b.example', 'private_key' => 'broken'])]]);
        $this->assertStringContainsString('not the JSON file', (new SearchConsole)->sendTest($connection)['received']);

        $connection->update(['secrets' => ['key' => json_encode(['type' => 'authorized_user', 'client_id' => 'id', 'client_secret' => 'hidden', 'refresh_token' => 'again'])]]);
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::sequence()->push(['error' => 'invalid_grant', 'error_description' => 'Token expired'], 400)->push(['access_token' => 'pass']),
            self::QUERY => Http::response(['rows' => [$this->row(['https://oak.example/'], 4, 60, 3), $this->row(['https://oak.example/tables'], 1, 30, 3)]]),
        ]);
        $refused = (new SearchConsole)->sendTest($connection);
        $this->assertFalse($refused['ok']);
        $this->assertStringContainsString('Token expired', $refused['received']);
        $this->assertStringContainsString('90 times', (new SearchConsole)->sendTest($connection)['received']);
        Http::assertSent(fn (Request $request): bool => $request->url() !== 'https://oauth2.googleapis.com/token' || $request->data() === ['grant_type' => 'refresh_token', 'client_id' => 'id', 'client_secret' => 'hidden', 'refresh_token' => 'again']);
    }

    public function test_nothing_is_asked_before_a_person_connects_it(): void
    {
        Http::fake();
        $this->read();
        NarviServer::tool(PagePerformance::class)->assertHasErrors()->assertSee('Integrations');
        Http::assertNothingSent();
    }

    /**
     * @param  array<string, mixed>|null  $secrets
     */
    private function connect(?array $secrets = null): Integration
    {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]) ?: '', $private);

        return Integration::query()->create([
            'name' => SearchConsole::NAME,
            'settings' => (object) ['property' => 'sc-domain:oak.example'],
            'secrets' => $secrets ?? ['key' => json_encode(['type' => 'service_account', 'client_email' => 'narvi@oak.example', 'private_key' => $private])],
            'connected_at' => now(),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $pages
     * @param  list<array<string, mixed>>  $queries
     * @param  list<array<string, mixed>>|null  $ai  null when Google refuses the question
     */
    private function google(array $pages, array $queries, ?array $ai): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'pass', 'expires_in' => 3600]),
            self::QUERY => fn (Request $request) => match (true) {
                isset($request['scope']) => $ai === null ? Http::response(['error' => ['message' => 'Unknown scope']], 400) : Http::response(['rows' => $ai]),
                $request['dimensions'] === ['page', 'query'] => Http::response(['rows' => $queries]),
                default => Http::response(['rows' => $pages, 'responseAggregationType' => 'byPage']),
            },
        ]);
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function row(array $keys, int $clicks, int $impressions, float $position): array
    {
        return ['keys' => $keys, 'clicks' => $clicks, 'impressions' => $impressions, 'ctr' => $clicks / $impressions, 'position' => $position];
    }

    private function read(): void
    {
        app(SearchConsole::class)->read();
    }

    private function event(string $name, string $expression): Event
    {
        $event = array_find(app(Schedule::class)->events(), fn (Event $event): bool => $event->description === $name);
        $this->assertNotNull($event);
        $this->assertSame($expression, $event->expression);

        return $event;
    }
}
