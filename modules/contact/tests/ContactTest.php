<?php

namespace Narvi\Contact\Tests;

use App\Http\Requests\Settings\TokenRequest;
use App\Mcp\Servers\NarviServer;
use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Contact\ContactServiceProvider;
use Narvi\Contact\ListContactMessages;
use Narvi\Contact\Message;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContactTest extends TestCase
{
    use RefreshDatabase;

    private const array MESSAGE = ['name' => 'Ada', 'email' => 'ada@example.com', 'message' => "Hello.\nAre you open?"];

    protected function setUp(): void
    {
        parent::setUp();

        if ($this->app->getProvider(ContactServiceProvider::class) === null) {
            $this->markTestSkipped('The module is not installed.');
        }
    }

    public function test_a_page_shows_the_form_and_a_visitor_sends_a_message(): void
    {
        Page::factory()->create(['path' => '/contact', 'blocks' => [
            (object) ['id' => 'a', 'type' => 'contact/form', 'version' => 1, 'props' => (object) ['submitLabel' => 'Invia'], 'children' => []],
        ]]);

        $this->get('/contact')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('blocks.0.type', 'contact/form')
            ->where('blocks.0.props.submitLabel', 'Invia')
            ->where('moduleNavigation', []));

        $this->from('/contact')->post('/contact/messages', [...self::MESSAGE, 'website' => '', 'read_at' => '2020-01-01'])
            ->assertRedirect('/contact')
            ->assertSessionHasNoErrors();

        $this->assertSame([[...self::MESSAGE, 'read_at' => null]], Message::query()->get(['name', 'email', 'message', 'read_at'])->toArray());
    }

    public function test_the_contact_page_of_the_starter_site_has_the_form(): void
    {
        $this->assertSame(0, Artisan::call('narvi:starter'));

        $page = Page::query()->where('path', '/contact')->sole();
        $this->assertStringContainsString('"contact/form"', (string) json_encode($page->blocks, JSON_UNESCAPED_SLASHES));
    }

    public function test_a_forged_address_does_not_escape_the_limit(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $response = $this->postJson('/contact/messages', self::MESSAGE, ['X-Forwarded-For' => "203.0.113.$i"]);
        }

        $response->assertTooManyRequests();
        $this->assertSame(5, Message::query()->count());
    }

    /**
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('invalidMessages')]
    public function test_a_message_that_is_not_valid_is_refused(array $change): void
    {
        $this->from('/contact')->post('/contact/messages', [...self::MESSAGE, ...$change])
            ->assertRedirect('/contact')
            ->assertSessionHasErrors(array_keys($change));

        $this->assertDatabaseEmpty('contact_messages');
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidMessages(): iterable
    {
        yield 'empty' => [['name' => '', 'email' => '', 'message' => " \n "]];
        yield 'not text' => [['name' => ['a'], 'email' => ['a'], 'message' => ['a']]];
        yield 'too long' => [['name' => str_repeat('a', 256), 'email' => str_repeat('a', 250).'@example.com', 'message' => str_repeat('a', 5001)]];
        yield 'not an address' => [['email' => 'ada']];
        yield 'NUL' => [['name' => "A\0a", 'message' => "A\0a"]];
        yield 'not UTF-8' => [['name' => "\xC3\x28", 'message' => "\xC3\x28"]];
    }

    public function test_a_bot_that_fills_in_the_hidden_field_is_answered_and_ignored(): void
    {
        $this->from('/contact')->post('/contact/messages', [...self::MESSAGE, 'website' => 'https://spam.example'])
            ->assertRedirect('/contact')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseEmpty('contact_messages');
    }

    public function test_one_address_sends_five_messages_a_minute(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/contact/messages', self::MESSAGE)->assertSessionHasNoErrors();
        }

        $this->from('/contact')->post('/contact/messages', self::MESSAGE)->assertRedirect('/contact')->assertSessionHasErrors('message');
        $this->postJson('/contact/messages', self::MESSAGE)->assertTooManyRequests();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->post('/contact/messages', self::MESSAGE)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('contact_messages', 6);

        $this->travel(61)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->post('/contact/messages', self::MESSAGE)->assertSessionHasNoErrors();
    }

    public function test_only_approved_users_manage_the_messages(): void
    {
        $message = Message::query()->create(self::MESSAGE);
        $requests = [['get', '/admin/contact/messages'], ['put', "/admin/contact/messages/$message->id/read"], ['delete', "/admin/contact/messages/$message->id"]];

        foreach ($requests as [$method, $path]) {
            $this->app['auth']->forgetGuards();
            $this->{$method}($path)->assertRedirect(route('login'));
            $this->actingAs(User::factory()->unverified()->create())->{$method}($path)->assertRedirect(route('verification.notice'));
            $this->actingAs(User::factory()->unapproved()->create())->{$method}($path)->assertRedirect(route('approval.pending'));
        }

        $this->assertNull($message->refresh()->read_at);

        // An ordinary user, not an administrator.
        $this->actingAs(User::factory()->create())->get('/admin/contact/messages')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('modules/contact/messages')
            ->where('moduleNavigation', [['title' => 'Messages', 'href' => '/admin/contact/messages']])
            ->has('messages.data', 1)
            ->where('messages.data.0.message', self::MESSAGE['message'])
            ->where('messages.data.0.read', false)
            ->where('messages.data.0.deleteUrl', "/admin/contact/messages/$message->id"));

        $this->put("/admin/contact/messages/$message->id/read")->assertRedirect('/admin/contact/messages');
        $this->assertNotNull($message->refresh()->read_at);

        $this->delete("/admin/contact/messages/$message->id")->assertRedirect('/admin/contact/messages');
        $this->assertDatabaseEmpty('contact_messages');
        $this->delete("/admin/contact/messages/$message->id")->assertNotFound();
        $this->delete('/admin/contact/messages/9999999999999999999')->assertMethodNotAllowed();
    }

    public function test_the_dashboard_counts_the_unread_messages(): void
    {
        Message::query()->create(self::MESSAGE);
        Message::query()->create(self::MESSAGE)->forceFill(['read_at' => now()])->save();

        $this->actingAs(User::factory()->create())->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('moduleSummaries', [['title' => 'Messages', 'href' => '/admin/contact/messages', 'total' => 1, 'detail' => 'unread']]));
    }

    public function test_an_agent_reads_the_messages_with_any_scope(): void
    {
        $message = Message::query()->create(self::MESSAGE);
        $user = User::factory()->create();
        $call = function (?string $token, array $arguments = []) {
            $this->app['auth']->forgetGuards();

            return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'list_contact_messages', 'arguments' => (object) $arguments]], ['Authorization' => "Bearer $token"]);
        };

        foreach (TokenRequest::SCOPES as $scope => $abilities) {
            $call($user->createToken('Agent', $abilities)->plainTextToken)
                ->assertOk()
                ->assertJsonPath('result.structuredContent', ['messages' => [[
                    'id' => $message->id, ...self::MESSAGE, 'read' => false, 'received_at' => $message->created_at->toIso8601String(),
                ]], 'total' => 1, 'page' => 1, 'next_page' => null]);
        }

        $call($user->createToken('Agent', [])->plainTextToken)->assertJsonPath('result.structuredContent.violations.0.rule', 'forbidden');
        $call($user->createToken('Agent', ['read'])->plainTextToken, ['nope' => 1])->assertJsonPath('result.structuredContent.violations.0.rule', 'argument');
        $call(null)->assertUnauthorized();
        $this->assertNull($message->refresh()->read_at);
    }

    public function test_the_messages_come_in_pages_and_are_searched(): void
    {
        foreach (range(1, 51) as $number) {
            Message::query()->create([...self::MESSAGE, 'message' => "Order $number."]);
        }

        $this->actingAs(User::factory()->create());

        $this->get('/admin/contact/messages')->assertInertia(fn (Assert $page) => $page->has('messages.data', 50)->where('messages.total', 51));
        $this->get('/admin/contact/messages?page=2')->assertInertia(fn (Assert $page) => $page->where('messages.data.0.message', 'Order 1.'));
        $this->get('/admin/contact/messages?search=order+51')->assertInertia(fn (Assert $page) => $page->where('messages.total', 1));

        NarviServer::tool(ListContactMessages::class)->assertOk()
            ->assertStructuredContentCount(50, 'messages')
            ->assertStructuredContentPaths(['messages.0.message' => 'Order 51.', 'total' => 51, 'next_page' => 2]);
        NarviServer::tool(ListContactMessages::class, ['page' => 2])->assertOk()
            ->assertStructuredContentPaths(['messages.0.message' => 'Order 1.', 'next_page' => null]);
        NarviServer::tool(ListContactMessages::class, ['per_page' => 101])->assertHasErrors();
    }
}
