<?php

namespace Tests\Feature\Modules;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\ListIntegrations;
use App\Mcp\Tools\ProposeIntegration;
use App\Models\Integration;
use App\Models\Page;
use App\Models\User;
use App\Site;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use Narvi\Core\Modules\ChecksSecrets;
use Narvi\Core\Modules\IntegrationAdapter;
use Narvi\Core\Modules\IntegrationGroup;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Modules\ReceivesMessages;
use Tests\fixtures\modules\demo\src\DemoStatistics;
use Tests\TestCase;

/**
 * The services that a module can talk to, proved with the demo in tests/fixtures/modules.
 */
class IntegrationsTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/admin/integrations/demo/statistics';

    private const string KEY = 'the-very-secret-key';

    private Modules $modules;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->app->instance(Modules::class, $this->modules = new Modules);
        $this->modules->integration('demo', 'statistics', DemoStatistics::class);
        $this->modules->measurement('demo', DemoStatistics::class, __DIR__.'/../../fixtures/modules/demo/measurement/counter.ts');
        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_only_administrators_who_typed_the_password_open_them(): void
    {
        $sent = ['settings' => ['property' => 'A-1'], 'secrets' => ['key' => self::KEY], 'confirmed' => true];

        $this->withSession(['auth.password_confirmed_at' => 0]);
        $this->get('/admin/integrations')->assertRedirect(route('password.confirm'));
        $this->putJson(self::URL, $sent)->assertStatus(423);

        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('hasIntegrations', true));
        $this->get('/admin/integrations')->assertForbidden();
        $this->putJson(self::URL, $sent)->assertForbidden();
        $this->delete(self::URL)->assertForbidden();
        $this->delete(self::URL.'/proposal')->assertForbidden();
        $this->post(self::URL.'/test')->assertForbidden();
        $this->assertSame(0, Integration::query()->count());
    }

    public function test_a_person_connects_a_service_and_its_secret_never_comes_back(): void
    {
        Page::factory()->create(['path' => '/']);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->missing('measurement'));

        $this->connect(['secrets' => ['key' => self::KEY, 'other' => 'dropped']])->assertRedirect('/admin/integrations')->assertSessionHasNoErrors();

        $connection = Integration::connected('demo/statistics');
        $this->assertSame(['key' => self::KEY], $connection->secrets);
        $this->assertStringNotContainsString(self::KEY, (string) DB::table('integrations')->value('secrets'));
        $this->assertStringNotContainsString(self::KEY, $connection->toJson());

        $this->get('/admin/integrations')->assertDontSee(self::KEY)->assertInertia(fn (Assert $page) => $page
            ->component('admin/integrations')
            ->where('integrations.0.group', 'Statistics')
            ->where('integrations.0.settings', ['property' => 'A-1'])
            ->where('integrations.0.secrets', [
                ['name' => 'key', 'label' => 'Key', 'hint' => null, 'required' => true, 'saved' => true, 'for' => null],
                ['name' => 'backupKey', 'label' => 'Second key', 'hint' => null, 'required' => false, 'saved' => false, 'for' => 'property'],
            ]));
        NarviServer::tool(ListIntegrations::class)->assertOk()->assertDontSee(self::KEY)
            ->assertStructuredContentPath('integrations.0.group', 'statistics')
            ->assertStructuredContentPath('integrations.0.secrets.0.saved', true);

        // The same class measures the visits.
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('measurement.tools.0.settings', ['property' => 'A-1']));

        // Left empty, the secret is kept.
        $this->connect(['settings' => ['property' => 'A-2'], 'secrets' => ['key' => '']])->assertSessionHasNoErrors();
        $this->assertSame(self::KEY, $connection->refresh()->secrets['key']);
        $this->assertSame('A-2', $connection->settings->property);

        $this->delete(self::URL)->assertRedirect('/admin/integrations');
        $this->assertNull(Integration::connected('demo/statistics'));
        $this->assertNull(DB::table('integrations')->value('secrets'));
        $this->assertSame('A-2', $connection->refresh()->settings->property);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->missing('measurement'));
    }

    public function test_a_secret_for_one_host_does_not_go_to_another(): void
    {
        $this->connect(['secrets' => ['key' => self::KEY, 'backupKey' => 'for-a-1']]);
        $this->connect(['settings' => ['property' => 'A-1', 'anonymous' => false], 'secrets' => []])->assertSessionHasNoErrors();
        $this->assertSame(['key' => self::KEY, 'backupKey' => 'for-a-1'], Integration::connected('demo/statistics')?->secrets);

        // What an agent could propose.
        $this->connect(['settings' => ['property' => 'A-2'], 'secrets' => []])->assertSessionHasNoErrors();
        $this->assertSame(['key' => self::KEY], Integration::connected('demo/statistics')?->secrets);
        $this->connect(['settings' => ['property' => 'A-3'], 'secrets' => ['backupKey' => 'for-a-3']]);
        $this->assertSame('for-a-3', Integration::connected('demo/statistics')?->secrets['backupKey'] ?? null);
    }

    public function test_what_is_not_valid_or_not_confirmed_connects_nothing(): void
    {
        $this->connect(['settings' => ['property' => '<script>']])->assertSessionHasErrors('settings/property');
        $this->connect(['settings' => []])->assertSessionHasErrors('settings');
        $this->connect(['settings' => ['property' => 'A-1', 'script' => 'alert()']])->assertSessionHasErrors('settings');
        $this->connect(['secrets' => []])->assertSessionHasErrors('secrets.key');
        $this->connect(['confirmed' => false])->assertSessionHasErrors('confirmed');
        // What was typed is not kept in the session either.
        $this->assertStringNotContainsString(self::KEY, (string) json_encode(session()->all()));
        $this->putJson('/admin/integrations/demo/nothing', [])->assertNotFound();

        $this->assertSame(0, Integration::query()->count());
    }

    public function test_a_service_that_sends_messages_and_knows_its_keys_by_their_look(): void
    {
        $this->modules->integration('demo', 'messenger', DemoMessenger::class);
        $url = '/admin/integrations/demo/messenger';
        // Before it is connected, because the service may want the address first.
        $this->get('/admin/integrations')->assertInertia(fn (Assert $page) => $page
            ->where('integrations', fn ($all): bool => collect($all)->pluck('messages', 'name')->all() === ['demo/statistics' => null, 'demo/messenger' => ['address' => 'https://example.com/messages', 'hint' => 'Add it there.']]));

        $this->putJson($url, ['settings' => (object) [], 'secrets' => ['key' => 'public-1']])->assertInvalid(['secrets.key' => 'It starts with secret-.'])->assertDontSee('public-1');
        $this->assertNull(Integration::connected('demo/messenger'));
        $this->putJson($url, ['settings' => (object) [], 'secrets' => ['key' => 'secret-1']])->assertRedirect();
        // Left empty, there is nothing to look at.
        $this->putJson($url, ['settings' => (object) [], 'secrets' => ['key' => '']])->assertRedirect();
        $this->assertSame('secret-1', Integration::connected('demo/messenger')->secrets['key']);
    }

    public function test_the_order_recommends_none_and_an_unreadable_secret_is_typed_again(): void
    {
        $this->modules->integration('demo', 'search', DemoSearch::class);
        $this->modules->integration('demo', 'another', AnotherStatistics::class);
        $this->connect();
        Integration::encryptUsing(new Encrypter(random_bytes(32), 'AES-256-CBC'));

        try {
            $this->get('/admin/integrations')->assertInertia(fn (Assert $page) => $page
                ->where('integrations', fn ($all): bool => collect($all)->pluck('title')->all() === ['Another', 'Demo statistics', 'Demo search'])
                ->where('integrations.1.secrets.0.saved', false));
            $this->connect(['secrets' => []])->assertSessionHasErrors('secrets.key');
            $this->connect()->assertSessionHasNoErrors();
            $this->assertSame(self::KEY, Integration::connected('demo/statistics')->secrets['key']);
        } finally {
            Integration::encryptUsing(null);
        }
    }

    public function test_a_test_says_what_was_sent_and_what_came_back(): void
    {
        $this->post(self::URL.'/test')->assertNotFound();
        $this->connect();

        Http::fake(['demo.example/*' => Http::sequence()->push('')->push('No account for '.self::KEY, 403)->pushFailedConnection('at '.self::KEY)]);
        $tested = fn (): array => $this->post(self::URL.'/test')->assertRedirect('/admin/integrations')->getSession()->get('inertia.flash_data')['tested'];

        $this->assertSame(['name' => 'demo/statistics', 'ok' => true, 'sent' => 'A test event for A-1', 'received' => 'Demo took it.'], $tested());
        Http::assertSent(fn ($request): bool => $request->hasHeader('Authorization', 'Bearer '.self::KEY) && $request['property'] === 'A-1');
        $connection = Integration::connected('demo/statistics');
        $this->assertNotNull($connection->worked_at);
        $this->assertNull($connection->error);

        $this->assertSame('Demo refused it: No account for •••', $tested()['received']);
        $this->assertSame('Demo refused it: No account for •••', $connection->refresh()->error);

        Exceptions::fake();
        $this->assertStringContainsString('did not answer', $tested()['received']);
        Exceptions::assertReported(ConnectionException::class);
        $this->assertStringNotContainsString(self::KEY, (string) $connection->refresh()->error);

        // New settings, new start.
        $this->connect();
        $this->assertNull($connection->refresh()->error);
    }

    public function test_an_agent_proposes_public_settings_and_a_person_decides(): void
    {
        // Also where only a person changes what visitors see: a proposal changes nothing.
        Site::current()->save(['person_publishes' => true]);
        $propose = fn (array $settings, array $more = []) => NarviServer::tool(ProposeIntegration::class, ['integration' => 'demo/statistics', 'settings' => $settings, ...$more]);

        $propose(['property' => 'A-1', 'key' => self::KEY])->assertHasErrors()->assertStructuredContentPath('violations.0.rule', 'secret')->assertDontSee(self::KEY);
        $propose(['property' => 'wrong'])->assertHasErrors()->assertStructuredContentPath('violations.0.path', '/settings/property');
        $propose([])->assertHasErrors();
        NarviServer::tool(ProposeIntegration::class, ['integration' => 'demo/nothing', 'settings' => []])->assertHasErrors();
        $propose(['property' => 'A-7'], ['dry_run' => true])->assertOk();
        $this->assertSame(0, Integration::query()->count());

        $propose(['property' => 'A-7'])->assertOk();
        $this->assertNull(Integration::connected('demo/statistics'));
        $this->get('/admin/integrations')->assertInertia(fn (Assert $page) => $page
            ->where('integrations.0.connected_at', null)
            ->where('integrations.0.proposal', ['property' => 'A-7']));

        $this->delete(self::URL.'/proposal')->assertRedirect('/admin/integrations');
        $this->assertNull(Integration::query()->sole()->proposal);

        $propose(['property' => 'A-8'])->assertOk();
        $this->connect(['settings' => ['property' => 'A-8']]);
        $connection = Integration::connected('demo/statistics');
        $this->assertSame('A-8', $connection->settings->property);
        $this->assertNull($connection->proposal);
    }

    public function test_a_setting_that_the_database_cannot_hold_is_refused(): void
    {
        $this->modules->integration('demo', 'search', DemoSearch::class);
        $settings = ['address' => "https://a\0b/"];

        NarviServer::tool(ProposeIntegration::class, ['integration' => 'demo/search', 'settings' => $settings])->assertHasErrors()
            ->assertStructuredContentPath('violations.0.path', '/settings/address')->assertStructuredContentPath('violations.0.rule', 'storage');
        $this->putJson('/admin/integrations/demo/search', ['settings' => $settings])->assertJsonValidationErrors('settings/address');
    }

    public function test_over_http_both_tools_need_an_administrator_and_are_there_only_with_an_integration(): void
    {
        $call = function (string $method, array $params = [], string $scope = 'admin'): TestResponse {
            $this->app['auth']->forgetGuards();
            $token = User::factory()->admin()->create()->createToken('Agent', [$scope])->plainTextToken;

            return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params], ['Authorization' => "Bearer $token"])->assertOk();
        };
        $propose = ['name' => 'propose_integration', 'arguments' => ['integration' => 'demo/statistics', 'settings' => ['property' => 'A-1']]];

        $call('tools/call', $propose, 'write')->assertJsonPath('result.structuredContent.violations.0.rule', 'forbidden');
        $call('tools/call', ['name' => 'list_integrations', 'arguments' => (object) []], 'read')->assertJsonPath('result.structuredContent.violations.0.rule', 'forbidden');
        $call('tools/call', $propose)->assertJsonPath('result.structuredContent.ok', true);
        $this->assertSame('A-1', Integration::query()->sole()->proposal->property);

        $names = fn (): array => array_column($call('tools/list')->json('result.tools'), 'name');
        $this->assertContains('list_integrations', $names());
        $this->app->instance(Modules::class, new Modules);
        $this->assertNotContains('list_integrations', $names());
    }

    public function test_the_name_is_part_of_an_address(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->modules->integration('demo', '../x', DemoStatistics::class);
    }

    /**
     * @param  array<string, mixed>  $changed
     */
    private function connect(array $changed = []): TestResponse
    {
        $sent = [...['settings' => ['property' => 'A-1'], 'secrets' => ['key' => self::KEY], 'confirmed' => true], ...$changed];

        // As the browser sends it.
        return $this->call('PUT', self::URL, server: ['CONTENT_TYPE' => 'application/json'], content: (string) json_encode([...$sent, 'settings' => (object) $sent['settings']]));
    }
}

class DemoSearch implements IntegrationAdapter
{
    public function title(): string
    {
        return 'Demo search';
    }

    public function description(): string
    {
        return '';
    }

    public function group(): IntegrationGroup
    {
        return IntegrationGroup::SearchEngines;
    }

    public function visitorData(): ?string
    {
        return null;
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'properties' => ['address' => ['type' => 'string']]];
    }

    public function secrets(): array
    {
        return [];
    }
}

class AnotherStatistics extends DemoStatistics
{
    public function title(): string
    {
        return 'Another';
    }
}

class DemoMessenger extends DemoSearch implements ChecksSecrets, ReceivesMessages
{
    public function secrets(): array
    {
        return ['key' => ['label' => 'Key']];
    }

    public function secretErrors(array $secrets, array $saved): array
    {
        return isset($secrets['key']) && ! str_starts_with($secrets['key'], 'secret-') ? ['key' => 'It starts with secret-.'] : [];
    }

    public function messagesAt(): string
    {
        return 'https://example.com/messages';
    }

    public function messagesHint(): string
    {
        return 'Add it there.';
    }
}
