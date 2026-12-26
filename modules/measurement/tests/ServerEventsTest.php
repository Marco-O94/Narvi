<?php

namespace Narvi\Measurement\Tests;

use App\Measurement;
use App\Models\Integration;
use App\Models\Page;
use App\Models\User;
use App\ModuleSwitch;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Narvi\Contact\Message;
use Narvi\Core\Modules\Modules;
use Narvi\Measurement\Consent;
use Narvi\Measurement\ServerEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;
use UnexpectedValueException;

class ServerEventsTest extends TestCase
{
    use RefreshDatabase;

    private const array COOKIES = ['_fbp' => 'fb.1.2.3', '_fbc' => 'fb.1.2.click', '__oppref' => 'opp', '__obref' => 'ob', '_ttp' => 'tt'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadModule('contact');
        $this->loadModule('measurement');
        Http::preventStrayRequests();
        config(['app.url' => 'https://oak.example']);
        $this->travelTo('2026-12-24 12:00:00');
        Page::factory()->create(['path' => '/contact']);
    }

    /**
     * @param  array<string, mixed>  $lead
     * @param  array<string, mixed>  $order
     */
    #[DataProvider('tools')]
    public function test_a_tool_hears_of_a_form_and_an_order_from_the_server(string $name, string $url, string $header, array $lead, array $order): void
    {
        $this->connect($name);
        Http::fake(['*' => Http::response(['code' => 0])]);

        $this->send($this->choice([$name]))->assertRedirect();
        $id = session('inertia.flash_data')['sent_id'];
        // Nobody waited for the tool.
        Http::assertNothingSent();
        $this->assertStringNotContainsString('fb.1.2.3', (string) DB::table('measurement_server_events')->value('payload'));

        $this->schedule();
        $this->schedule();
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($url, $header, $lead, $id): bool {
            $this->assertSame($url, $request->url());
            $this->assertTrue($header === '' || $request->hasHeader($header, $header === 'Authorization' ? 'Bearer secret-key' : 'secret-key'));
            $this->assertEquals($this->fill($lead, $id), json_decode($request->body(), true));
            // What the visitor wrote stays here.
            $this->assertStringNotContainsString('anna', $request->body());

            return true;
        });
        $this->assertNull(ServerEvent::query()->sole()->payload);
        $this->assertNotNull(Integration::connected("measurement/$name")?->worked_at);

        // A shop: the payment is confirmed later, twice, by a service that is not the visitor.
        $visit = ['tools' => ["measurement/$name"], 'address' => 'https://oak.example/checkout', 'ip' => '203.0.113.7', 'agent' => 'Browser/1', 'cookies' => self::COOKIES];
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['code' => 0])]);

        foreach ([1, 2] as $ignored) {
            app(Measurement::class)->confirm('purchase', ['order' => 'N-12', 'items' => [['sku' => 'CHAIR-1', 'quantity' => 2, 'value' => 12900]], 'value' => 25800, 'currency' => 'EUR'], $visit, 'N-12');
            $this->runDeferred();
            $this->schedule();
        }

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($order): bool {
            $this->assertEquals($this->fill($order, 'N-12'), json_decode($request->body(), true));

            return true;
        });
    }

    /**
     * @return array<string, array{string, string, string, array<string, mixed>, array<string, mixed>}>
     */
    public static function tools(): array
    {
        $at = 1798113600;
        $meta = fn (string $name, string $page, array $rest = []): array => ['access_token' => 'secret-key', 'data' => [[
            'event_name' => $name, 'event_time' => $at, 'event_id' => 'ID', 'action_source' => 'website', 'event_source_url' => "https://oak.example/$page",
            'user_data' => ['client_ip_address' => '203.0.113.7', 'client_user_agent' => 'Browser/1', 'fbp' => 'fb.1.2.3', 'fbc' => 'fb.1.2.click'], ...$rest,
        ]]];
        $openai = fn (string $type, string $page, array $data): array => ['events' => [[
            'id' => 'ID', 'type' => $type, 'timestamp_ms' => $at * 1000, 'action_source' => 'web', 'source_url' => "https://oak.example/$page", 'oppref' => 'opp',
            'user' => ['ip_address' => '203.0.113.7', 'user_agent' => 'Browser/1', 'obref' => 'ob'], 'data' => $data,
        ]]];
        $tiktok = fn (string $name, string $page, array $rest = []): array => ['event_source' => 'web', 'event_source_id' => '1234567890', 'data' => [[
            'event' => $name, 'event_time' => $at, 'event_id' => 'ID', 'user' => ['ip' => '203.0.113.7', 'user_agent' => 'Browser/1', 'ttp' => 'tt'], 'page' => ['url' => "https://oak.example/$page"], ...$rest,
        ]]];

        return [
            'meta' => ['meta', 'https://graph.facebook.com/v27.0/1234567890/events', '', $meta('Lead', 'contact'), $meta('Purchase', 'checkout', ['custom_data' => [
                'content_type' => 'product', 'contents' => [['id' => 'CHAIR-1', 'quantity' => 2]], 'value' => 258.0, 'currency' => 'EUR',
            ]])],
            'openai' => ['openai', 'https://bzr.openai.com/v1/events?pid=1234567890', 'Authorization', $openai('lead_created', 'contact', ['type' => 'customer_action']), $openai('order_created', 'checkout', [
                'type' => 'contents', 'amount' => 25800, 'currency' => 'EUR', 'contents' => [['id' => 'CHAIR-1', 'content_type' => 'product', 'quantity' => 2, 'amount' => 12900, 'currency' => 'EUR']],
            ])],
            'tiktok' => ['tiktok', 'https://business-api.tiktok.com/open_api/v1.3/event/track/', 'Access-Token', $tiktok('SubmitForm', 'contact'), $tiktok('Purchase', 'checkout', ['properties' => [
                'contents' => [['content_id' => 'CHAIR-1', 'content_type' => 'product', 'quantity' => 2, 'price' => 129.0]], 'value' => 258.0, 'currency' => 'EUR',
            ]])],
        ];
    }

    /**
     * @param  array<string, mixed>|string|null  $choice
     */
    #[DataProvider('refusals')]
    public function test_nothing_is_kept_or_sent_without_the_yes(array|string|null $choice): void
    {
        $this->connect('meta');

        $this->send($choice)->assertRedirect()->assertSessionHas('inertia.flash_data');
        $this->assertSame(1, Message::query()->count());
        $this->assertDatabaseCount('measurement_server_events', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>|string|null}>
     */
    public static function refusals(): array
    {
        $yes = ['version' => '1', 'date' => '2026-12-24', 'purposes' => ['marketing'], 'tools' => [self::named('meta')], 'signal' => false];

        return [
            'no choice' => [null],
            'a no' => [[...$yes, 'purposes' => [], 'tools' => []]],
            'another purpose' => [[...$yes, 'purposes' => ['statistics']]],
            'an earlier question' => [[...$yes, 'version' => '0']],
            'before the tool was there' => [[...$yes, 'tools' => []]],
            'before its settings changed' => [[...$yes, 'tools' => ['measurement/meta@'.Measurement::fingerprint((object) ['pixelId' => '999999'])]]],
            'not what the site wrote' => ['"purposes"'],
            'broken' => [['version' => '1', 'purposes' => 'marketing', 'tools' => 'measurement/meta']],
        ];
    }

    public function test_the_signal_of_a_browser_takes_back_a_yes_from_before_it(): void
    {
        $this->connect('meta');

        foreach (['Sec-GPC', 'DNT'] as $signal) {
            $this->withHeader($signal, '1')->send($this->choice(['meta']));
            $this->assertDatabaseCount('measurement_server_events', 0);
            $this->flushHeaders();
        }

        $this->withHeader('Sec-GPC', '1')->send([...$this->choice(['meta']), 'signal' => true]);
        $this->assertDatabaseCount('measurement_server_events', 1);
    }

    public function test_the_data_of_a_visitor_is_kept_only_for_a_tool_that_takes_events_from_the_server(): void
    {
        $plausible = ['address' => 'https://stats.example.com', 'script' => 'pa-AbC12_x'];
        Integration::query()->create(['name' => 'measurement/plausible', 'settings' => (object) $plausible, 'secrets' => ['key' => 'secret-key'], 'connected_at' => now()]);
        Consent::sign('measurement/plausible', (object) $plausible, User::factory()->create());
        $meta = $this->connect('meta', []);

        foreach ([[[], null], [['key' => 'secret-key'], ['measurement/meta']]] as [$secrets, $tools]) {
            $meta->update(['secrets' => $secrets]);
            $visit = app(Measurement::class)->visit(HttpRequest::create('/', cookies: [Measurement::CHOICE => (string) json_encode($this->choice(['meta']))]));
            $this->assertSame($tools, $visit['tools'] ?? null);
        }

        // The address of an order opens it: a tool never hears it.
        foreach (['/contact' => '/contact', '/shop/orders/'.str_repeat('aB3x', 12) => '/'] as $path => $told) {
            request()->headers->set('referer', "https://oak.example$path");
            $visit = app(Measurement::class)->visit(HttpRequest::create('/', cookies: [Measurement::CHOICE => (string) json_encode($this->choice(['meta']))]));
            $this->assertSame("https://oak.example$told", $visit['address'] ?? null);
        }
    }

    public function test_a_module_that_is_off_keeps_no_data_of_visitors(): void
    {
        $this->connect('meta');
        $this->send($this->choice(['meta']));
        $this->assertDatabaseCount('measurement_server_events', 1);

        // The question before it says so, and not that its data stays.
        $this->assertContains('The orders and the forms that the server still had to tell a tool', app(Modules::class)->turningOff['measurement']['says']['deleted'] ?? []);

        app(ModuleSwitch::class)->turn('measurement', false);
        $this->assertDatabaseCount('measurement_server_events', 0);
    }

    public function test_what_waits_for_a_tool_that_refuses_does_not_hold_up_another(): void
    {
        $this->connect('meta');
        $this->connect('tiktok');
        $waiting = fn (string $tool, int $number): array => ['tool' => "measurement/$tool", 'name' => 'form_sent', 'event_id' => "$tool-$number", 'happened_at' => now(), 'try_at' => now(),
            'payload' => ['fields' => ['form' => '/contact/messages'], 'visit' => ['address' => 'https://oak.example/', 'ip' => null, 'agent' => '', 'cookies' => []]]];

        foreach (range(1, 201) as $number) {
            ServerEvent::query()->create($waiting('meta', $number));
        }

        $last = ServerEvent::query()->create($waiting('tiktok', 1));
        Http::fake(['https://graph.facebook.com/*' => Http::response('', 401), 'https://business-api.tiktok.com/*' => Http::response(['code' => 0])]);
        $this->schedule();
        $this->assertNull($last->refresh()->payload);
    }

    public function test_an_amount_has_the_digits_of_its_currency(): void
    {
        // tools.test.ts has the same.
        foreach (['EUR' => 1299.0, 'HUF' => 1299.0, 'IQD' => 129.9, 'JPY' => 129900.0] as $currency => $amount) {
            $this->assertSame($amount, ServerEvent::decimal(129900, $currency));
        }
    }

    public function test_spam_is_not_an_event_and_gets_the_same_answer(): void
    {
        $this->connect('meta');
        $this->send($this->choice(['meta']), ['website' => 'https://spam.example'])->assertRedirect();
        $flash = session('inertia.flash_data');

        $this->assertSame(['sent', 'sent_id'], array_keys($flash));
        $this->assertTrue(Message::query()->sole()->is_spam);
        $this->assertDatabaseCount('measurement_server_events', 0);
    }

    public function test_without_a_key_only_the_browser_says_it(): void
    {
        $this->connect('meta', []);
        $this->send($this->choice(['meta']))->assertRedirect();
        $this->assertDatabaseCount('measurement_server_events', 0);
    }

    public function test_a_tool_that_does_not_answer_is_asked_again_and_then_given_up(): void
    {
        Exceptions::fake();
        $this->connect('meta');
        $this->send($this->choice(['meta']));
        $this->send($this->choice(['meta']));
        Http::fake(['*' => fn () => throw new ConnectionException('secret-key')]);

        $this->schedule();
        // Not once for each event that waits.
        $this->assertSame([1, 0], ServerEvent::query()->orderBy('id')->pluck('tries')->all());
        $this->assertStringNotContainsString('secret-key', (string) Integration::connected('measurement/meta')?->error);

        foreach (range(1, 20) as $ignored) {
            $this->travel(11)->hours();
            $this->schedule();
        }

        $this->assertSame([5, 5], ServerEvent::query()->orderBy('id')->pluck('tries')->all());
        $this->assertSame(0, ServerEvent::query()->whereNotNull('payload')->count());

        $this->travel(31)->days();
        $this->artisan('model:prune', ['--model' => [ServerEvent::class]]);
        $this->assertDatabaseCount('measurement_server_events', 0);
    }

    public function test_a_refusal_shows_in_the_panel_and_a_disconnected_tool_gets_nothing(): void
    {
        $connection = $this->connect('tiktok');
        $this->send($this->choice(['tiktok']));
        // TikTok says no with the status of a yes.
        Http::fake(['*' => Http::response(['code' => 40105, 'message' => 'The token secret-key is wrong'])]);
        $this->schedule();
        $this->assertStringContainsString('The token ••• is wrong', (string) $connection->refresh()->error);

        $connection->update(['connected_at' => null, 'secrets' => null]);
        $this->travel(1)->hours();
        $this->schedule();
        Http::assertSentCount(1);
        $this->assertNull(ServerEvent::query()->sole()->payload);
    }

    public function test_the_server_confirms_only_an_event_of_the_list(): void
    {
        Exceptions::fake();
        $visit = ['tools' => ['measurement/meta'], 'address' => 'https://oak.example/', 'ip' => null, 'agent' => '', 'cookies' => []];
        $this->connect('meta');
        app(Measurement::class)->confirm('form_sent', ['form' => '/contact/messages', 'email' => 'anna@example.com'], $visit, 'a');
        app(Measurement::class)->confirm('page_view', ['path' => '/'], $visit, 'b');
        $this->runDeferred();

        Exceptions::assertReportedCount(2);
        Exceptions::assertReported(fn (UnexpectedValueException $exception): bool => ! str_contains($exception->getMessage(), 'anna'));
        $this->assertDatabaseCount('measurement_server_events', 0);
    }

    /**
     * @param  array<string, string>  $secrets
     */
    private function connect(string $name, array $secrets = ['key' => 'secret-key']): Integration
    {
        return Integration::query()->create(['name' => "measurement/$name", 'settings' => (object) ['pixelId' => '1234567890'], 'secrets' => $secrets, 'connected_at' => now()]);
    }

    /**
     * @param  list<string>  $tools
     * @return array<string, mixed>
     */
    private function choice(array $tools): array
    {
        return ['version' => '1', 'date' => '2026-12-24', 'purposes' => ['marketing'], 'tools' => array_map($this->named(...), $tools), 'signal' => false];
    }

    private static function named(string $tool): string
    {
        return "measurement/$tool@".Measurement::fingerprint((object) ['pixelId' => '1234567890']);
    }

    /**
     * @param  array<string, mixed>|string|null  $choice
     * @param  array<string, mixed>  $changed
     * @return TestResponse<Response>
     */
    private function send(array|string|null $choice, array $changed = []): TestResponse
    {
        return $this->withUnencryptedCookies([...self::COOKIES, ...$choice === null ? [] : [Measurement::CHOICE => is_string($choice) ? $choice : (string) json_encode($choice)]])
            ->from('https://oak.example/contact?email=anna@example.com')
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7', 'HTTP_USER_AGENT' => 'Browser/1'])
            ->post('/contact/messages', ['name' => 'anna', 'email' => 'anna@example.com', 'message' => 'Hello from anna', ...$changed]);
    }

    private function schedule(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => $event->description === 'measurement-server-events');
        $this->assertSame('* * * * *', $event?->expression);
        $event->run($this->app);
    }

    private function runDeferred(): void
    {
        app(DeferredCallbackCollection::class)->invoke();
    }

    /**
     * @param  array<string, mixed>  $expected
     * @return array<string, mixed>
     */
    private function fill(array $expected, string $id): array
    {
        return json_decode(str_replace('"ID"', (string) json_encode($id), (string) json_encode($expected)), true);
    }
}
