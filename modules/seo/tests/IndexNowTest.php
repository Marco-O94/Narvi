<?php

namespace Narvi\Seo\Tests;

use App\Models\Integration;
use App\Models\Page;
use App\Models\User;
use App\Site;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Narvi\Core\Modules\Modules;
use Narvi\Seo\IndexNow;
use RuntimeException;
use Tests\TestCase;

class IndexNowTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<list<string>> what IndexNow got since the last look */
    private array $told = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadModule('seo');
        config(['app.url' => 'https://oak.example']);
        $this->answer();
        Page::factory()->create(['path' => '/']);
    }

    public function test_it_is_told_what_is_published_changed_or_removed(): void
    {
        $this->connect();
        // What was there before is in the sitemap.
        $this->assertSame([], $this->tell());

        $page = Page::factory()->create(['path' => '/tables']);
        Page::factory()->draft()->create(['path' => '/draft']);
        Page::factory()->create(['path' => '/thanks', 'noindex' => true]);
        $this->assertSame([['https://oak.example/tables']], $this->tell());
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.indexnow.org/indexnow' && $request->hasHeader('Content-Type', 'application/json; charset=utf-8')
            && $request['host'] === 'oak.example' && $request['keyLocation'] === "https://oak.example/{$request['key']}.txt");
        $this->assertSame([], $this->tell());

        $this->travel(1)->minutes();
        $page->update(['title' => 'Oak tables']);
        $this->assertSame([['https://oak.example/tables']], $this->tell());

        $this->travel(1)->minutes();
        $page->update(['path' => '/oak-tables']);
        $this->assertSame([['https://oak.example/oak-tables', 'https://oak.example/tables']], $this->tell());

        // So that an engine reads the "noindex".
        $page->update(['noindex' => true]);
        $this->assertSame([['https://oak.example/oak-tables']], $this->tell());

        Page::query()->where('path', '/')->sole()->delete();
        $this->assertSame([['https://oak.example/']], $this->tell());
        $this->assertSame([], $this->tell());
    }

    public function test_the_first_run_tells_what_changed_since_it_was_connected_and_nothing_older(): void
    {
        Page::factory()->create(['path' => '/before']);
        $this->travel(1)->minutes();
        $this->connect();
        $this->travel(1)->minutes();
        Page::factory()->create(['path' => '/fresh']);
        $this->assertSame([['https://oak.example/fresh']], $this->tell());

        // Off for a while, and connected again.
        Integration::query()->update(['connected_at' => null]);
        Page::factory()->create(['path' => '/written-while-off']);
        Page::query()->where('path', '/before')->sole()->delete();
        $this->travel(300)->days();
        Integration::query()->update(['connected_at' => now()]);
        $this->assertSame([], $this->tell());

        $this->travel(1)->minutes();
        Page::query()->where('path', '/written-while-off')->sole()->delete();
        $this->assertSame([['https://oak.example/written-while-off']], $this->tell());
    }

    public function test_a_hidden_site_says_nothing_until_it_opens(): void
    {
        Site::current()->save(['discourage_search' => true]);
        $this->connect();
        $this->tell();
        Page::factory()->create(['path' => '/tables']);
        $this->assertSame([], $this->tell());

        Site::current()->save(['discourage_search' => false]);
        $told = $this->tell();
        $this->assertCount(1, $told);
        $this->assertEqualsCanonicalizing(['https://oak.example/', 'https://oak.example/tables'], array_merge(...$told));

        // Hidden again: its pages did not go away.
        Site::current()->save(['discourage_search' => true]);
        $this->assertSame([], $this->tell());
    }

    public function test_an_error_stops_no_page_and_is_tried_again_later(): void
    {
        $this->connect();
        $this->tell();

        foreach (['wants to wait' => fn () => Http::response('', 429), 'did not answer' => fn () => throw new ConnectionException('secret address')] as $error => $answer) {
            $this->answer($answer);
            $this->travel(2)->hours();
            $page = Page::factory()->create();
            $this->get($page->path)->assertOk();
            $this->tell();
            $this->assertStringContainsString($error, (string) Integration::connected(IndexNow::NAME)?->error);

            $this->answer();
            $this->travel(10)->minutes();
            $this->assertSame([], $this->tell());
            $this->travel(1)->hours();
            $this->assertSame([["https://oak.example$page->path"]], $this->tell());
        }
    }

    public function test_addresses_of_a_module_that_fails_are_not_said_to_be_gone(): void
    {
        app(Modules::class)->sitemap('seo', fn (): array => Page::query()->where('path', '/broken')->exists() ? throw new RuntimeException('Broken') : [['path' => '/articles/oak']]);
        $this->connect();
        $this->tell();

        Page::factory()->draft()->create(['path' => '/broken']);
        $this->assertSame([], $this->tell());
    }

    public function test_the_site_serves_its_key_only_while_it_is_connected(): void
    {
        $file = '/'.IndexNow::key().'.txt';
        $this->get($file)->assertNotFound();
        $this->connect();

        $this->get($file)->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->assertContent(IndexNow::key());
        $this->get('/'.str_repeat('a', 32).'.txt')->assertNotFound();
    }

    public function test_an_administrator_connects_it_with_nothing_to_type_and_tries_it(): void
    {
        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => time()]);
        $this->putJson('/admin/integrations/seo/indexnow', ['settings' => (object) [], 'secrets' => (object) []])->assertRedirect();
        $connection = Integration::connected(IndexNow::NAME);
        $this->assertNotNull($connection);

        $this->assertSame(['ok' => true, 'sent' => 'The address https://oak.example/', 'received' => 'IndexNow took it.'], (new IndexNow)->sendTest($connection));
        $this->answer(fn () => Http::response('', 403));
        $this->assertStringContainsString('/'.IndexNow::key().'.txt', (new IndexNow)->sendTest($connection)['received']);

        Site::current()->save(['discourage_search' => true]);
        $this->told = [];
        $this->assertSame('Nothing', (new IndexNow)->sendTest($connection)['sent']);
        $this->assertSame([], $this->told);
    }

    private function connect(): void
    {
        Integration::query()->create(['name' => IndexNow::NAME, 'settings' => (object) [], 'secrets' => [], 'connected_at' => now()]);
    }

    private function answer(?callable $answer = null): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['https://api.indexnow.org/indexnow' => function (Request $request) use ($answer) {
            $this->told[] = $request['urlList'];

            return $answer === null ? Http::response('') : $answer();
        }]);
    }

    /**
     * What one run of the scheduler says.
     *
     * @return list<list<string>>
     */
    private function tell(): array
    {
        $this->told = [];
        $event = array_find(app(Schedule::class)->events(), fn (Event $event): bool => $event->description === 'seo-indexnow');
        $this->assertNotNull($event);
        $this->assertSame('*/10 * * * *', $event->expression);
        $event->run($this->app);

        return $this->told;
    }
}
