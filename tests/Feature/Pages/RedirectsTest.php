<?php

namespace Tests\Feature\Pages;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\AddRedirect;
use App\Mcp\Tools\DeleteRedirect;
use App\Mcp\Tools\ListRedirects;
use App\Mcp\Tools\SavePage;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RedirectsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_panel_keeps_a_redirect_only_when_asked_and_only_for_a_public_page(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->create(['path' => '/old']);
        $draft = Page::factory()->draft()->create(['path' => '/draft']);

        $this->move($page, '/silent', false);
        $this->move($page, '/silent', true);
        $this->move($draft, '/other-draft', true);
        $this->assertDatabaseEmpty('redirects');

        $this->move($page, '/new', true);

        $this->get('/silent')->assertStatus(301)->assertRedirect('/new');
        $this->get('/old')->assertNotFound();
        $this->get('/draft')->assertNotFound();
    }

    public function test_the_tool_says_which_redirect_it_makes(): void
    {
        $page = Page::factory()->create(['path' => '/old']);
        $move = fn (string $path, mixed $keep, bool $dryRun = false) => NarviServer::tool(SavePage::class, [
            'id' => $page->id, 'revision' => $page->refresh()->revision, 'path' => $path, 'title' => 'A', 'blocks' => [], 'keep_redirect' => $keep, 'dry_run' => $dryRun,
        ]);

        $move('/new', true, dryRun: true)->assertOk()->assertStructuredContentPath('redirect', '/old');
        $this->assertDatabaseEmpty('redirects');

        // It takes no address, so it cannot send visitors to another site.
        $move('/new', 'https://evil.example')->assertHasErrors()->assertStructuredContentPath('violations.0.path', '/keep_redirect');
        $move('//evil.example', true)->assertHasErrors()->assertStructuredContentPath('violations.0.path', '/path');

        $move('/new', true)->assertOk()->assertStructuredContentPath('redirect', '/old');
        $move('/new', true)->assertOk()->assertStructuredContentPath('redirect', null);
        $this->get('/old')->assertStatus(301)->assertRedirect('/new');
    }

    public function test_redirects_never_form_a_chain_or_a_loop(): void
    {
        $page = Page::factory()->create(['path' => '/a']);
        $this->actingAs(User::factory()->create());

        $this->move($page, '/b', true);
        $this->move($page, '/c', true);

        // Each one goes straight to where the page is.
        $this->get('/a')->assertRedirect('/c');
        $this->get('/b')->assertRedirect('/c');

        $this->move($page, '/a', true);

        $this->get('/a')->assertOk();
        $this->get('/b')->assertRedirect('/a');
        $this->get('/c')->assertRedirect('/a');
        $this->assertSame(['/b', '/c'], Redirect::query()->orderBy('path')->pluck('path')->all());
    }

    public function test_a_redirect_keeps_the_query_string_and_is_not_remembered(): void
    {
        $page = Page::factory()->create(['path' => '/new']);
        Redirect::query()->create(['path' => '/old', 'page_id' => $page->id]);

        foreach (['/old' => '/new', '/old?utm=1&b=2' => '/new?utm=1&b=2'] as $from => $to) {
            $response = $this->get($from, ['Host' => 'evil.example'])->assertStatus(301)->assertHeader('Location', $to);

            // Moving the page back would otherwise send the browsers that remember it round in circles.
            $this->assertTrue($response->headers->hasCacheControlDirective('no-cache'));
            $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        }
    }

    public function test_a_public_page_or_a_route_wins_over_a_redirect(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->create(['path' => '/old']);
        $this->move($page, '/new', true);

        // A draft is not public, so the redirect still helps.
        $other = Page::factory()->draft()->create(['path' => '/old']);
        $this->get('/old')->assertRedirect('/new');

        $other->update(['published_at' => now()]);
        $this->get('/old')->assertOk();
        $this->assertDatabaseEmpty('redirects');

        // Even a row that should not be there.
        Redirect::query()->create(['path' => '/old', 'page_id' => $page->id]);
        Redirect::query()->create(['path' => '/settings/profile', 'page_id' => $page->id]);
        $this->get('/old')->assertOk();
        $this->get('/settings/profile')->assertOk();
    }

    public function test_a_redirect_leads_nowhere_while_its_page_is_a_draft_and_goes_with_it(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->create(['path' => '/']);
        $this->move($page, '/new', true);
        $this->get('/')->assertStatus(301)->assertRedirect('/new');

        $page->refresh()->update(['published_at' => null]);
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('site/placeholder'));

        $page->forceDelete();
        $this->assertDatabaseEmpty('redirects');
    }

    public function test_only_an_administrator_lists_and_deletes_redirects(): void
    {
        $page = Page::factory()->create(['path' => '/new', 'title' => 'New']);
        $redirect = Redirect::query()->create(['path' => '/old', 'page_id' => $page->id]);

        $this->delete(route('admin.site.redirects.destroy', $redirect))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->delete(route('admin.site.redirects.destroy', $redirect))->assertForbidden();
        $this->assertModelExists($redirect);

        $this->actingAs(User::factory()->admin()->create())->get(route('admin.site.edit'))->assertInertia(fn (Assert $assert) => $assert
            ->where('redirects.data', [['id' => $redirect->id, 'path' => '/old', 'page' => ['id' => $page->id, 'path' => '/new', 'title' => 'New'], 'published' => true]]));

        // It is not in the list while its page is in the trash, and comes back with it.
        $page->delete();
        $this->delete(route('admin.site.redirects.destroy', $redirect))->assertNotFound();
        $this->assertModelExists($redirect);
        $page->restore();

        $this->delete(route('admin.site.redirects.destroy', $redirect))->assertRedirect();
        $this->assertModelMissing($redirect);
        $this->get('/old')->assertNotFound();
    }

    #[DataProvider('refused')]
    public function test_a_redirect_written_by_hand_obeys_the_rules_of_the_others(mixed $path, mixed $to, string $field): void
    {
        Page::factory()->create(['path' => '/here']);
        Page::factory()->draft()->create(['path' => '/draft']);
        Page::factory()->create(['path' => '/deleted'])->delete();
        Redirect::query()->create(['path' => '/taken', 'page_id' => Page::firstWhere('path', '/here')?->id]);

        NarviServer::tool(AddRedirect::class, ['path' => $path, 'target' => $to])
            ->assertHasErrors()
            ->assertStructuredContentPaths(['violations.0.file' => 'arguments', 'violations.0.path' => "/$field"]);
        $this->actingAs(User::factory()->admin()->create())->postJson(route('admin.site.redirects.store'), ['path' => $path, 'target' => $to])
            ->assertJsonValidationErrors($field);

        $this->assertSame(['/taken'], Redirect::query()->pluck('path')->all());
    }

    /**
     * @return array<string, array{mixed, mixed, string}>
     */
    public static function refused(): array
    {
        return [
            'from a page' => ['/here', '/here', 'path'],
            'from a draft' => ['/draft', '/here', 'path'],
            'from a route' => ['/login', '/here', 'path'],
            'from the storage' => ['/storage/x', '/here', 'path'],
            'from another redirect' => ['/taken', '/here', 'path'],
            'from what is not a path' => ['https://evil.example/a', '/here', 'path'],
            'from nothing' => [null, '/here', 'path'],
            'off the site' => ['/old', 'https://evil.example', 'target'],
            'off the site, without a scheme' => ['/old', '//evil.example', 'target'],
            'to a script' => ['/old', 'javascript:alert(1)', 'target'],
            'to nothing' => ['/old', '/nowhere', 'target'],
            'to a page of the trash' => ['/old', '/deleted', 'target'],
            'to another redirect' => ['/old', '/taken', 'target'],
            'to itself' => ['/old', '/old', 'target'],
            'to a route' => ['/old', '/login', 'target'],
            'to a list' => ['/old', ['/here'], 'target'],
        ];
    }

    public function test_an_administrator_and_an_agent_add_and_delete_a_redirect(): void
    {
        $page = Page::factory()->create(['path' => '/new', 'title' => 'New']);

        $this->actingAs(User::factory()->create())->post(route('admin.site.redirects.store'), ['path' => '/a', 'target' => '/new'])->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->post(route('admin.site.redirects.store'), ['path' => '/a', 'target' => '/new'])->assertSessionHasNoErrors();
        NarviServer::tool(AddRedirect::class, ['path' => '/b', 'target' => '/new', 'dry_run' => true])->assertOk();
        $this->get('/a')->assertStatus(301)->assertRedirect('/new');
        $this->get('/b')->assertNotFound();

        NarviServer::tool(AddRedirect::class, ['path' => '/b', 'target' => '/new'])->assertOk()->assertStructuredContentPaths(['action' => 'create', 'path' => '/b', 'target' => '/new']);

        // They lead to the page, so there is no chain when it moves, and no loop when it comes back.
        $page->update(['path' => '/a']);
        $this->get('/a')->assertOk();
        $this->get('/b')->assertRedirect('/a');

        NarviServer::tool(ListRedirects::class)->assertOk()->assertStructuredContentPaths(['total' => 1, 'redirects.0.path' => '/b', 'redirects.0.page.path' => '/a']);
        NarviServer::tool(DeleteRedirect::class, ['path' => '/b', 'dry_run' => true])->assertOk();
        $this->get('/b')->assertRedirect('/a');
        NarviServer::tool(DeleteRedirect::class, ['path' => '/b'])->assertOk()->assertStructuredContentPath('target', '/a');
        NarviServer::tool(DeleteRedirect::class, ['path' => '/b'])->assertHasErrors()->assertStructuredContentPath('violations.0.rule', 'exists');
        $this->get('/b')->assertNotFound();
    }

    public function test_the_redirect_of_a_page_in_the_trash_is_not_shown_and_does_not_hold_its_path(): void
    {
        $page = Page::factory()->create(['path' => '/gone']);
        Page::factory()->create(['path' => '/new']);
        Redirect::query()->create(['path' => '/old', 'page_id' => $page->id]);
        $page->delete();

        $this->actingAs(User::factory()->admin()->create())->get(route('admin.site.edit'))->assertOk()->assertInertia(fn (Assert $assert) => $assert->where('redirects.data', []));
        NarviServer::tool(ListRedirects::class)->assertStructuredContentPath('total', 0);
        NarviServer::tool(DeleteRedirect::class, ['path' => '/old'])->assertHasErrors();

        NarviServer::tool(AddRedirect::class, ['path' => '/old', 'target' => '/new'])->assertOk();
        $page->restore();
        $this->get('/old')->assertRedirect('/new');
    }

    private function move(Page $page, string $path, bool $keep): void
    {
        $this->putJson(route('admin.pages.update', $page), [
            'title' => 'A', 'path' => $path, 'description' => null, 'blocks' => [], 'revision' => $page->refresh()->revision, 'keep_redirect' => $keep,
        ])->assertRedirect()->assertSessionHasNoErrors();
    }
}
