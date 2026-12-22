<?php

namespace Tests\Feature\Mcp;

use App\Http\Requests\Settings\TokenRequest;
use App\Mcp\Administration;
use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\SaveSite;
use App\Models\Page;
use App\Models\User;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use Monolog\Handler\ProcessHandler;
use Monolog\Handler\TestHandler;
use Narvi\Core\Modules\Modules;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\InstallsBlocks;
use Tests\TestCase;
use UnexpectedValueException;

class HttpServerTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    private const array READ = ['list_blocks', 'get_block', 'list_media', 'validate_page', 'list_pages', 'get_page', 'get_site', 'list_page_revisions', 'list_site_revisions', 'list_deleted_pages'];

    private const array WRITE = ['save_page', 'publish_page', 'delete_page', 'restore_page_revision', 'restore_deleted_page'];

    private const array ADMIN = ['install_block', 'remove_block', 'save_site', 'restore_site_revision', 'purge_deleted_page', 'list_redirects', 'add_redirect', 'delete_redirect'];

    protected function setUp(): void
    {
        parent::setUp();

        // The tools of the core. Each module tests its own.
        $this->app->instance(Modules::class, new Modules);
    }

    public function test_a_call_without_a_valid_token_is_refused(): void
    {
        $user = User::factory()->create();
        $revoked = $user->createToken('Agent', ['read']);
        $revoked->accessToken->delete();
        $valid = $user->createToken('Agent', ['read']);

        $this->rpc(null)
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer realm="mcp", error="invalid_token"');
        $this->rpc('wrong')->assertUnauthorized();
        $this->rpc($valid->accessToken->id.'|wrong')->assertUnauthorized();
        $this->rpc($revoked->plainTextToken)->assertUnauthorized();
        $this->rpc($user->createToken('Agent', ['read'], now()->subSecond())->plainTextToken)->assertUnauthorized();

        // Also for a client that does not ask for JSON, which must not be sent to the sign-in page.
        $this->post('/mcp')->assertUnauthorized();

        $this->rpc($valid->plainTextToken)->assertOk();
    }

    public function test_the_session_of_the_panel_is_not_a_credential(): void
    {
        $this->actingAs(User::factory()->admin()->create())->postJson('/mcp', self::message('tools/list'))->assertUnauthorized();
    }

    public function test_a_token_stops_working_with_its_user(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Agent', ['read'])->plainTextToken;

        foreach (['approved_at', 'email_verified_at'] as $column) {
            $user->forceFill([$column => null])->save();
            $this->rpc($token)->assertUnauthorized();

            $user->forceFill([$column => now()])->save();
            $this->rpc($token)->assertOk();
        }

        $user->delete();
        $this->rpc($token)->assertUnauthorized();
        $this->assertDatabaseEmpty('personal_access_tokens');
    }

    /**
     * @param  list<string>  $allowed
     */
    #[DataProvider('scopes')]
    public function test_the_scope_and_the_user_decide_which_tools_a_token_can_call(string $scope, bool $admin, array $allowed): void
    {
        $user = User::factory()->create(['is_admin' => $admin]);
        $token = $user->createToken('Agent', TokenRequest::SCOPES[$scope])->plainTextToken;

        // Every tool of the server, so a new one fails here until it has its place in the lists above.
        $tools = array_column($this->rpc($token)->json('result.tools'), 'name');
        $this->assertEqualsCanonicalizing([...self::READ, ...self::WRITE, ...self::ADMIN], $tools);

        foreach ($tools as $tool) {
            // An unknown argument, so a call that is let through writes nothing.
            $response = $this->rpc($token, 'tools/call', ['name' => $tool, 'arguments' => ['nope' => 1]])
                ->assertOk()
                ->assertJsonPath('result.isError', true)
                ->assertJsonPath('result.structuredContent.ok', false);
            $refusal = $response->json('result.structuredContent');

            $this->assertSame(! in_array($tool, $allowed, true), $refusal['violations'][0]['rule'] === 'forbidden', $tool);
            $this->assertSame($refusal, json_decode($response->json('result.content.0.text'), true));
        }
    }

    /**
     * @return array<string, array{string, bool, list<string>}>
     */
    public static function scopes(): array
    {
        return [
            'user, read' => ['read', false, self::READ],
            'user, write' => ['write', false, [...self::READ, ...self::WRITE]],
            // Such as a token made before its user stopped being an administrator.
            'user, admin' => ['admin', false, [...self::READ, ...self::WRITE]],
            'administrator, read' => ['read', true, self::READ],
            'administrator, write' => ['write', true, [...self::READ, ...self::WRITE]],
            'administrator, admin' => ['admin', true, [...self::READ, ...self::WRITE, ...self::ADMIN]],
        ];
    }

    public function test_a_forbidden_call_changes_nothing_and_says_why(): void
    {
        $page = Page::factory()->create();
        $user = User::factory()->create();

        $this->rpc($user->createToken('Agent', ['read'])->plainTextToken, 'tools/call', ['name' => 'delete_page', 'arguments' => ['id' => $page->id]])
            ->assertJsonPath('result.structuredContent.violations', [[
                'file' => 'server',
                'path' => '',
                'rule' => 'forbidden',
                'message' => 'This tool needs a token with the scope "write".',
                'found' => null,
            ]]);
        $this->assertModelExists($page);

        $this->rpc($user->createToken('Agent', TokenRequest::SCOPES['admin'])->plainTextToken, 'tools/call', ['name' => 'save_site', 'arguments' => ['name' => 'Taken']])
            ->assertJsonPath('result.structuredContent.violations.0.message', 'This tool needs a token of an administrator.');
        $this->assertNotSame('Taken', Site::current()->name);
    }

    public function test_the_calls_that_write_are_logged_with_who_made_them_and_without_content(): void
    {
        $user = User::factory()->admin()->create();
        $token = $user->createToken('Agent of Ada', TokenRequest::SCOPES['admin']);
        $call = fn (string $tool, array $arguments): TestResponse => $this->rpc($token->plainTextToken, 'tools/call', ['name' => $tool, 'arguments' => $arguments])->assertOk();

        $page = ['path' => '/about', 'title' => 'Hidden title', 'blocks' => [
            ['id' => 'a', 'type' => 'core/heading', 'version' => 1, 'props' => ['text' => 'Hidden text', 'level' => 1], 'children' => []],
        ]];

        $call('list_pages', []);
        $call('save_page', [...$page, 'dry_run' => true]);
        $id = $call('save_page', $page)->json('result.structuredContent.page.id');
        $call('delete_page', ['id' => $id, 'revision' => 1]);
        $call('save_site', ['revision' => 0, 'name' => 'Hidden name', 'language' => 'it']);
        $call('save_site', ['language' => '?', 'name' => 'Hidden name', 'Hidden argument' => 1]);
        $call('remove_block', ['type' => 'site/none']);
        $call('install_block', ['block' => ['type' => 'site/none', 'title' => 'Hidden title'], 'fixtures' => []]);
        $call('save_page', ['path' => str_repeat('x', 5000), 'title' => ['Hidden title']]);

        $handler = Log::channel('mcp')->getLogger()->getHandlers()[0];
        $this->assertInstanceOf(TestHandler::class, $handler);
        $lines = array_map(fn ($record): array => $record->context, $handler->getRecords());

        $who = ['user_id' => $user->id, 'token_id' => $token->accessToken->id, 'token_name' => 'Agent of Ada'];
        $this->assertSame([
            [...$who, 'tool' => 'save_page', 'dry_run' => true, 'ok' => true, 'target' => ['path' => '/about']],
            [...$who, 'tool' => 'save_page', 'dry_run' => false, 'ok' => true, 'target' => ['id' => $id, 'path' => '/about']],
            [...$who, 'tool' => 'delete_page', 'dry_run' => false, 'ok' => true, 'target' => ['id' => $id, 'path' => '/about']],
            [...$who, 'tool' => 'save_site', 'dry_run' => false, 'ok' => true, 'target' => ['settings' => 'name,language']],
            [...$who, 'tool' => 'save_site', 'dry_run' => false, 'ok' => false, 'target' => ['settings' => 'name,language']],
            [...$who, 'tool' => 'remove_block', 'dry_run' => false, 'ok' => false, 'target' => ['type' => 'site/none']],
            [...$who, 'tool' => 'install_block', 'dry_run' => false, 'ok' => false, 'target' => ['type' => 'site/none']],
            [...$who, 'tool' => 'save_page', 'dry_run' => false, 'ok' => false, 'target' => ['path' => str_repeat('x', 255).'...']],
        ], $lines);

        $log = json_encode($lines);
        $this->assertStringNotContainsString('Hidden', $log);
        $this->assertStringNotContainsString(explode('|', $token->plainTextToken)[1], $log);
        $this->assertStringNotContainsString($token->accessToken->token, $log);
    }

    public function test_a_call_is_one_line_of_the_log_whatever_it_holds(): void
    {
        $file = storage_path('mcp.log');
        // The channel of the site, written to one file with a name that does not change.
        config(['logging.channels.mcp' => ['driver' => 'single', 'path' => $file] + (require config_path('logging.php'))['channels']['mcp']]);

        $forged = "a\n[2026-12-22 00:00:00] production.INFO: Tool called over HTTP. {\"user_id\":1}\r\n";
        $token = User::factory()->create()->createToken($forged, ['read'])->plainTextToken;
        $this->rpc($token, 'tools/call', ['name' => 'save_page', 'arguments' => ['path' => $forged]])->assertOk();

        $log = File::get($file);
        $this->assertSame(1, preg_match_all('/\R/', $log));
        $this->assertMatchesRegularExpression('/^\[\d{4}-\d\d-\d\d \d\d:\d\d:\d\d\] testing\.INFO: Tool called over HTTP\. \{.+\}\s*$/', $log);
    }

    /**
     * @param  array<string, mixed>  $channel
     */
    #[DataProvider('brokenLogs')]
    public function test_a_write_that_cannot_be_logged_does_not_happen(array $channel, string $reported): void
    {
        Exceptions::fake();
        config(['logging.channels.mcp' => $channel]);

        $token = User::factory()->admin()->create()->createToken('Agent', TokenRequest::SCOPES['admin'])->plainTextToken;
        $page = Page::factory()->create();
        $call = fn (string $tool, array $arguments): TestResponse => $this->rpc($token, 'tools/call', ['name' => $tool, 'arguments' => $arguments])->assertOk();

        foreach ([
            ['delete_page', ['id' => $page->id, 'revision' => 1]],
            ['save_page', ['path' => '/new', 'title' => 'New', 'blocks' => []]],
            ['save_site', ['revision' => 0, 'name' => 'New']],
        ] as [$tool, $arguments]) {
            $refusal = $call($tool, $arguments)->assertJsonPath('result.isError', true)->json('result.structuredContent');
            $this->assertSame([false, 'server', 'internal'], [$refusal['ok'], $refusal['violations'][0]['file'], $refusal['violations'][0]['rule']]);
            $this->assertStringContainsString('nothing was changed', $refusal['violations'][0]['message']);

            // What writes nothing goes on.
            $call($tool, [...$arguments, 'dry_run' => true])->assertJsonPath('result.structuredContent.ok', true);
        }

        $call('get_page', ['id' => $page->id])->assertJsonPath('result.structuredContent.revision', 1);

        $this->assertTrue(Page::query()->sole()->is($page));
        $this->assertNotSame('New', Site::current()->name);
        $this->assertDatabaseEmpty('revisions');
        Exceptions::assertReported($reported);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function brokenLogs(): array
    {
        return [
            'a file that cannot be opened' => [['driver' => 'single', 'path' => '/dev/null/mcp.log'], RuntimeException::class],
            // Such as a full disk: found only once the tool has run.
            'a line that cannot be written' => [['driver' => 'monolog', 'handler' => ProcessHandler::class, 'handler_with' => ['command' => 'echo full >&2']], UnexpectedValueException::class],
        ];
    }

    public function test_a_block_is_not_installed_when_the_log_cannot_be_opened(): void
    {
        config(['logging.channels.mcp' => ['driver' => 'daily', 'path' => '/dev/null/mcp.log']]);
        $token = User::factory()->admin()->create()->createToken('Agent', TokenRequest::SCOPES['admin'])->plainTextToken;
        $files = self::composite('site/title');

        $this->rpc($token, 'tools/call', ['name' => 'install_block', 'arguments' => ['block' => json_decode($files['block.json']), 'fixtures' => json_decode($files['fixtures.json'])]])
            ->assertJsonPath('result.structuredContent.violations.0.rule', 'internal');

        $this->assertSame([], $this->installedFiles());
    }

    public function test_no_block_changes_while_the_disk_of_the_log_is_full(): void
    {
        $log = storage_path('framework/testing/mcp-full.log');
        config(['logging.channels.mcp' => ['driver' => 'single', 'path' => $log]]);
        $token = User::factory()->admin()->create()->createToken('Agent', TokenRequest::SCOPES['admin'])->plainTextToken;
        $files = self::composite('site/title');
        $install = ['name' => 'install_block', 'arguments' => ['block' => json_decode($files['block.json']), 'fixtures' => json_decode($files['fixtures.json'])]];
        $remove = ['name' => 'remove_block', 'arguments' => ['type' => 'site/title']];

        try {
            config(['testing.free_bytes' => 4096]);
            $this->rpc($token, 'tools/call', $install)->assertJsonPath('result.structuredContent.violations.0.rule', 'internal');
            $this->assertSame([], $this->installedFiles());

            config(['testing.free_bytes' => null]);
            $this->rpc($token, 'tools/call', $install)->assertJsonPath('result.structuredContent.ok', true);
            $this->assertNotSame([], $installed = $this->installedFiles());

            config(['testing.free_bytes' => 4096]);
            $this->rpc($token, 'tools/call', $remove)->assertJsonPath('result.structuredContent.violations.0.rule', 'internal');
            $this->assertSame($installed, $this->installedFiles());
        } finally {
            File::delete($log);
        }
    }

    public function test_the_calls_of_a_user_are_limited_across_tokens(): void
    {
        $user = User::factory()->create();
        $tokens = [$user->createToken('One', ['read'])->plainTextToken, $user->createToken('Two', ['read'])->plainTextToken];

        for ($i = 0; $i < 120; $i++) {
            $this->rpc($tokens[$i % 2], 'ping')->assertOk();
        }

        $this->rpc($tokens[0], 'ping')->assertTooManyRequests()->assertHeader('Retry-After');
        $this->rpc(User::factory()->create()->createToken('Other', ['read'])->plainTextToken, 'ping')->assertOk();
    }

    public function test_the_local_server_still_allows_everything(): void
    {
        $this->assertInstanceOf(Administration::class, new SaveSite);

        NarviServer::tool(SaveSite::class, ['revision' => 0, 'name' => 'Local'])->assertOk();
        $this->assertSame('Local', Site::current()->name);

        foreach ([...self::READ, ...self::WRITE, ...self::ADMIN] as $tool) {
            $transport = new class extends FakeTransporter
            {
                public string $sent = '';

                public function send(string $message): void
                {
                    $this->sent = $message;
                }
            };

            (new NarviServer($transport))->handle((string) json_encode(self::message('tools/call', ['name' => $tool, 'arguments' => ['nope' => 1]])));
            $this->assertStringContainsString('"argument"', $transport->sent, $tool);
            $this->assertStringNotContainsString('forbidden', $transport->sent, $tool);
        }
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function rpc(?string $token, string $method = 'tools/list', array $params = []): TestResponse
    {
        // The guard keeps the user of the previous request of the test.
        $this->app['auth']->forgetGuards();

        return $this->postJson('/mcp', self::message($method, $params), $token === null ? [] : ['Authorization' => "Bearer $token"]);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function message(string $method, array $params = []): array
    {
        return ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params];
    }
}
