<?php

namespace Narvi\Measurement\Tests;

use App\Integrations;
use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\ProposeIntegration;
use App\Measurement;
use App\Models\Integration;
use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Modules\IntegrationGroup;
use Narvi\Core\Modules\Modules;
use Narvi\Measurement\ListEvents;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ToolsTest extends TestCase
{
    use RefreshDatabase;

    /** Settings that a person could type, by tool. */
    private const array SETTINGS = [
        'matomo' => ['address' => 'https://stats.example.com/matomo/', 'site' => 3],
        'google-analytics' => ['measurementId' => 'G-ABC123DEF4'],
        'plausible' => ['address' => 'https://plausible.io', 'script' => 'pa-AbC12_x'],
        'posthog' => ['region' => 'eu', 'projectKey' => 'phc_abc123'],
        'umami' => ['address' => 'https://cloud.umami.is', 'website' => '94db1cb1-74f4-4a40-ad6c-962362670409'],
        'google-ads' => ['conversionId' => 'AW-123456789', 'formLabel' => 'AbC-dEf'],
        'meta' => ['pixelId' => '1234567890'],
        'openai' => ['pixelId' => 'pixel_123'],
        'tiktok' => ['pixelId' => 'C4ABCDEFGH1234567890'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadModule('measurement');
        Http::preventStrayRequests();
        Page::factory()->create(['path' => '/']);
        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_a_page_without_a_connected_tool_knows_none_of_them(): void
    {
        DB::enableQueryLog();
        $response = $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->missing('measurement'));
        $this->assertCount(1, array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], '"integrations"')));

        foreach (app(Modules::class)->measurement['measurement'] as ['adapter' => $tool]) {
            foreach (app($tool)->hosts() as $host) {
                $this->assertStringNotContainsString($host, (string) $response->getContent());
            }
        }
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    #[DataProvider('tools')]
    public function test_a_person_connects_it_and_the_page_waits_for_the_yes(string $name, array $settings): void
    {
        $address = "/admin/integrations/measurement/$name";
        $isAdvertising = in_array($name, ['google-ads', 'meta', 'openai', 'tiktok'], true);

        // Data of visitors leaves, so nothing is saved before a person says yes to that.
        $this->putJson($address, ['settings' => $settings, 'secrets' => []])->assertUnprocessable();
        $this->putJson($address, ['settings' => [...$settings, 'script' => '<script>'], 'secrets' => [], 'confirmed' => true])->assertUnprocessable();
        $this->assertNull(Integration::connected("measurement/$name"));
        $this->putJson($address, ['settings' => $settings, 'secrets' => [], 'confirmed' => true])->assertRedirect('/admin/integrations');

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('measurement.tools', 1)
            ->where('measurement.tools.0.name', "measurement/$name")
            ->where('measurement.tools.0.purpose', $isAdvertising ? 'marketing' : 'statistics')
            ->where('measurement.tools.0.settings', $settings)
            ->missing('measurement.tools.0.hosts'));

        $about = array_column(app(Integrations::class)->all(), null, 'name')["measurement/$name"];
        $this->assertSame($isAdvertising ? IntegrationGroup::Advertising : IntegrationGroup::Statistics, $about['group']);

        // What the panel and an agent read about it.
        $tool = app(Measurement::class)->tools()[0];
        $this->assertNotEmpty($tool['hosts']);
        $this->assertSame([], array_diff_key($tool['names'], get_object_vars(Measurement::events())));
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    #[DataProvider('tools')]
    public function test_an_agent_can_propose_it(string $name, array $settings): void
    {
        NarviServer::tool(ProposeIntegration::class, ['integration' => "measurement/$name", 'settings' => $settings])->assertOk();
        $this->assertEquals((object) $settings, Integration::query()->sole()->proposal);
    }

    public function test_the_key_of_one_server_never_reaches_another(): void
    {
        foreach (['matomo', 'plausible', 'umami'] as $name) {
            $save = fn (string $address, array $secrets) => $this->putJson("/admin/integrations/measurement/$name", ['settings' => [...self::SETTINGS[$name], 'address' => $address], 'secrets' => $secrets, 'confirmed' => true])->assertRedirect();
            $save('https://stats.example.com', ['key' => 'secret-key']);
            $save('https://stats.example.com', []);
            $this->assertSame(['key' => 'secret-key'], Integration::query()->where('name', "measurement/$name")->sole()->secrets);
            $save('https://evil.example', []);
            $this->assertSame([], Integration::query()->where('name', "measurement/$name")->sole()->secrets);
        }
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    #[DataProvider('tools')]
    public function test_a_test_asks_the_service_and_says_what_came_back(string $name, array $settings): void
    {
        $connection = Integration::query()->create(['name' => "measurement/$name", 'settings' => (object) $settings, 'secrets' => [], 'connected_at' => now()]);
        Http::fakeSequence()->push('', 200)->push('', 404);

        $this->post("/admin/integrations/measurement/$name/test")->assertRedirect();
        $this->assertNotNull($connection->refresh()->worked_at);
        $this->assertNull($connection->error);

        $this->post("/admin/integrations/measurement/$name/test")->assertRedirect();
        $this->assertStringContainsString('error 404', (string) $connection->refresh()->error);
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function tools(): array
    {
        $tools = [];

        foreach (self::SETTINGS as $name => $settings) {
            $tools[$name] = [$name, $settings];
        }

        return $tools;
    }

    #[DataProvider('wrongAddresses')]
    public function test_the_script_comes_only_from_an_address_with_https(string $address): void
    {
        foreach (['matomo', 'plausible', 'umami'] as $name) {
            $this->putJson("/admin/integrations/measurement/$name", ['settings' => [...self::SETTINGS[$name], 'address' => $address], 'secrets' => [], 'confirmed' => true])->assertUnprocessable();
        }

        $this->assertSame(0, Integration::query()->count());
    }

    /**
     * @return list<array{string}>
     */
    public static function wrongAddresses(): array
    {
        return [['http://stats.example.com'], ['javascript:alert(1)'], ['https://a@stats.example.com'], ['https://stats.example.com/x?y'], ['https://stats.example.com/"><script>'], ["https://stats.example.com\n"], ['https://stats.example.com/../x'], ['//stats.example.com'], ['']];
    }

    public function test_matomo_gets_a_test_event_for_the_site(): void
    {
        Integration::query()->create(['name' => 'measurement/matomo', 'settings' => (object) self::SETTINGS['matomo'], 'secrets' => [], 'connected_at' => now()]);
        Http::fake(['https://stats.example.com/matomo/matomo.php' => Http::response('', 204)]);

        // What the owner reads before signing that it needs no consent. A refusal still deletes what it left while it had cookies.
        $this->get('/admin/measurement/consent')->assertInertia(fn (Assert $page) => $page->where('tools.0.leaves', []));
        $this->assertSame(['_pk_', 'mtm_'], app(Measurement::class)->tools()[0]['leaves']);

        $this->post('/admin/integrations/measurement/matomo/test')->assertRedirect();
        Http::assertSent(fn ($request): bool => $request['idsite'] === 3 && $request['rec'] === 1 && $request['e_a'] === 'test');
    }

    public function test_an_agent_proposes_a_tool_and_reads_how_it_calls_the_events(): void
    {
        NarviServer::tool(ProposeIntegration::class, ['integration' => 'measurement/google-ads', 'settings' => self::SETTINGS['google-ads']])->assertOk();
        $this->assertSame([], app(Measurement::class)->tools());

        $this->putJson('/admin/integrations/measurement/google-ads', ['settings' => self::SETTINGS['google-ads'], 'secrets' => [], 'confirmed' => true])->assertRedirect();
        request()->attributes->replace();
        // Without the other labels and without audiences, Google hears only of the forms.
        NarviServer::tool(ListEvents::class)->assertOk()->assertStructuredContent(function ($json): void {
            $json->where('tools.0.names', ['form_sent' => 'conversion'])->etc();
        });
    }

    public function test_the_audiences_of_google_ads_hear_of_an_order_without_a_label(): void
    {
        $this->putJson('/admin/integrations/measurement/google-ads', ['settings' => ['conversionId' => 'AW-123456789', 'personalised' => true], 'secrets' => [], 'confirmed' => true])->assertRedirect();
        $this->assertSame(['page_view' => 'page_view', 'product_view' => 'view_item', 'cart_add' => 'add_to_cart', 'checkout_start' => 'begin_checkout', 'purchase' => 'purchase'], app(Measurement::class)->tools()[0]['names']);
    }
}
