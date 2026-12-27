<?php

namespace Tests\Feature\Admin;

use App\Http\Requests\Settings\TokenRequest;
use App\Mcp\Tools\NarviTool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Narvi\Core\Modules\Modules;
use Tests\TestCase;

class AiTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_approved_users_open_it(): void
    {
        $this->get(route('admin.ai'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create())->get(route('admin.ai'))->assertRedirect(route('verification.notice'));
        $this->actingAs(User::factory()->unapproved()->create())->get(route('admin.ai'))->assertRedirect(route('approval.pending'));
        $this->actingAs(User::factory()->create())->get(route('admin.ai'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/ai'));
    }

    public function test_it_shows_every_tool_with_the_scope_that_the_server_asks_for(): void
    {
        $admin = User::factory()->admin()->create();
        $tools = array_column($this->tools($admin), null, 'name');
        [$read, $write] = array_map(fn (string $scope): string => $admin->createToken('Agent', TokenRequest::SCOPES[$scope])->plainTextToken, ['read', 'write']);

        $registered = $this->rpc($read, 'tools/list')->json('result.tools');
        $this->assertEqualsCanonicalizing(array_column($registered, 'name'), array_keys($tools));

        foreach ($registered as ['name' => $name, 'inputSchema' => $schema, 'annotations' => $annotations]) {
            $scope = match (true) {
                ! $this->isForbidden($read, $name) => 'read',
                ! $this->isForbidden($write, $name) => 'write',
                default => 'admin',
            };

            $this->assertSame($scope, $tools[$name]['scope'], $name);
            $this->assertSame(isset($schema['properties']['dry_run']), $tools[$name]['dryRun'], $name);
            $this->assertSame(! $annotations['readOnlyHint'], $tools[$name]['writes'], $name);
            $this->assertNotSame('', $tools[$name]['description'], $name);
        }
    }

    public function test_the_tools_of_the_core_are_grouped_by_area_and_those_of_a_module_under_its_title(): void
    {
        $this->app->instance(Modules::class, $modules = new Modules);
        $modules->include(['demo' => ['title' => 'Demo shop'], 'idle' => ['title' => 'Off']]);
        $modules->tool('demo', DemoTotal::class);
        $modules->tool('demo', DemoPage::class);

        $groups = array_column($this->areas(User::factory()->create()), 'tools', 'title');

        $this->assertSame(['Pages', 'Site and theme', 'Blocks', 'Media', 'Redirects', 'History', 'Modules', 'Dashboard', 'Updates', 'Demo shop'], array_keys($groups));
        $this->assertSame(['demo_total', 'demo_page'], array_column($groups['Demo shop'], 'name'));
        $this->assertSame(['list_page_revisions', 'restore_page_revision', 'list_site_revisions', 'restore_site_revision'], array_column($groups['History'], 'name'));
    }

    public function test_a_module_with_the_title_of_an_area_keeps_its_own_group(): void
    {
        $this->app->instance(Modules::class, $modules = new Modules);
        $modules->include(['demo' => ['title' => 'Media']]);
        $modules->tool('demo', DemoTotal::class);

        $groups = array_values(array_filter($this->areas(User::factory()->create()), fn (array $group): bool => $group['title'] === 'Media'));

        $this->assertCount(2, $groups);
        $this->assertSame(['demo_total'], array_column($groups[1]['tools'], 'name'));
    }

    public function test_the_snippets_are_for_this_site_and_hold_no_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Agent', ['read']);

        $this->assertNotNull(Mcp::getLocalServer('narvi'));

        $response = $this->actingAs($user)->get(route('admin.ai'))->assertInertia(fn (Assert $page) => $page
            ->where('connect.local.claude', 'claude mcp add narvi -- php artisan mcp:start narvi')
            ->where('connect.local.config.mcpServers.narvi', ['command' => 'php', 'args' => ['artisan', 'mcp:start', 'narvi']])
            ->where('connect.http.endpoint', url('/mcp'))
            ->where('connect.http.claude', 'claude mcp add --transport http narvi '.url('/mcp').' --header "Authorization: Bearer YOUR_TOKEN"')
            ->where('connect.http.config.mcpServers.narvi', [
                'type' => 'http',
                'url' => url('/mcp'),
                'headers' => ['Authorization' => 'Bearer YOUR_TOKEN'],
            ]));

        $props = (string) json_encode($response->inertiaProps());

        foreach ([$token->plainTextToken, explode('|', $token->plainTextToken)[1], $token->accessToken->token] as $secret) {
            $this->assertStringNotContainsString($secret, $props);
        }
    }

    /**
     * @return list<array{title: string, tools: list<array<string, mixed>>}>
     */
    private function areas(User $user): array
    {
        return $this->actingAs($user)->get(route('admin.ai'))->assertOk()->inertiaProps('groups');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function tools(User $user): array
    {
        return array_merge(...array_column($this->areas($user), 'tools'));
    }

    private function isForbidden(string $token, string $tool): bool
    {
        // An unknown argument, so a call that is let through writes nothing.
        return $this->rpc($token, 'tools/call', ['name' => $tool, 'arguments' => ['nope' => 1]])
            ->json('result.structuredContent.violations.0.rule') === 'forbidden';
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function rpc(string $token, string $method, array $params = []): TestResponse
    {
        // The guard keeps the user of the previous request of the test.
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params])->assertOk();
    }
}

#[Name('demo_total')]
#[Description('Add up the orders.')]
class DemoTotal extends NarviTool {}

#[Name('demo_page')]
#[Description('Read a page of the shop.')]
class DemoPage extends NarviTool {}
