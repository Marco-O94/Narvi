<?php

namespace Tests\Feature\Pages;

use App\Events\AddressNotFound;
use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\AddRedirect;
use App\Mcp\Tools\AddRedirects;
use App\Mcp\Tools\DeleteRedirect;
use App\Mcp\Tools\ListRedirects;
use App\Mcp\Tools\SavePage;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class RedirectsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_address_where_nothing_is_sends_an_event_and_no_other_does(): void
    {
        Event::fake([AddressNotFound::class]);
        Page::factory()->create(['path' => '/about']);
        Page::factory()->draft()->create(['path' => '/draft']);
        Redirect::add('/old', '/about');
        Redirect::add('/gone', null);

        // The site without a home page is not an address that is missing.
        foreach (['/', '/about', '/old', '/gone', '/admin/nothing', '/settings/nothing', '/robots.txt'] as $path) {
            $this->get($path);
        }

        $this->getJson('/data.json')->assertNotFound();
        Event::assertNotDispatched(AddressNotFound::class);

        $this->get('/Chi_siamo/caff%C3%A8/?utm=1')->assertNotFound();
        $this->get('/draft')->assertNotFound();
        $this->get('/a%00b')->assertNotFound();
        // It could be the secret of a file of a module that is off, also with a wrong end.
        $this->get('/feeds/some-aB3dE5gH7jK9mN1pQ3sT5vW7yZ9bC1dE3fG5hJ7k.xml')->assertNotFound();
        $this->assertSame(['/Chi_siamo/caffè', '/draft'], Event::dispatched(AddressNotFound::class)->map(fn (array $sent): string => $sent[0]->path)->all());
    }

    public function test_what_listens_to_a_missing_address_cannot_break_the_answer(): void
    {
        Exceptions::fake();
        Event::listen(AddressNotFound::class, fn () => throw new RuntimeException('No table.'));

        $this->get('/nothing')->assertNotFound()->assertInertia(fn ($page) => $page->component('site/not-found'));
        Exceptions::assertReported(RuntimeException::class);
    }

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
            'with two slashes at the start' => ['//evil.example', '/here', 'path'],
            'from a page, encoded' => ['/%68ere', '/here', 'path'],
            'from another redirect, with a slash at the end' => ['/taken/', '/here', 'path'],
            'from a route, encoded' => ['/%6Cogin', '/here', 'path'],
            'from a route behind the script' => ['/index.php/login', '/here', 'path'],
            'from a file of the site' => ['/index.php', '/here', 'path'],
            'from what a browser resolves' => ['/a/../b', '/here', 'path'],
            'from any other query' => ['/old?id=12', '/here', 'path'],
            'from an anchor' => ['/old#a', '/here', 'path'],
            'from a control character' => ['/a%00b', '/here', 'path'],
            'from what is not UTF-8' => ['/caff%E8', '/here', 'path'],
            'from a path too long' => ['/'.str_repeat('è', 255), '/here', 'path'],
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

    #[DataProvider('oldAddresses')]
    public function test_an_address_of_an_old_site_leads_to_a_page(string $path, string $stored, string $asked): void
    {
        Page::factory()->create(['path' => '/']);
        Page::factory()->create(['path' => '/new']);

        NarviServer::tool(AddRedirect::class, ['path' => $path, 'target' => '/new'])->assertOk()->assertStructuredContentPath('path', $stored);

        $this->assertSame($stored, Redirect::sole()->path);
        $this->get($asked)->assertStatus(301)->assertHeader('Location', '/new');
        $this->get($asked.(str_contains($asked, '?') ? '&' : '?').'utm=1')->assertHeader('Location', '/new?utm=1');
        $this->get('/')->assertOk();
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function oldAddresses(): array
    {
        return [
            'underscore and dot' => ['/chi_siamo.html', '/chi_siamo.html', '/chi_siamo.html'],
            'capital letters' => ['/Servizi/Trekking', '/Servizi/Trekking', '/Servizi/Trekking/'],
            'encoded' => ['/caff%C3%A8', '/caffè', '/caff%c3%a8'],
            'not encoded' => ['/caffè e tè/', '/caffè e tè', '/caff%C3%A8%20e%20t%C3%A8'],
            'behind the script of the old site' => ['/index.php/chi', '/chi', '/chi'],
            'a space after it' => ['/chi ', '/chi', '/chi'],
            'a space of its own' => ['/chi%20', '/chi ', '/chi%20'],
            'a script' => ['/pagina.php', '/pagina.php', '/pagina.php'],
            'a query' => ['/?p=12', '/?p=12', '/?p=12'],
            'another query' => ['/?page_id=7', '/?page_id=7', '/?page_id=7'],
        ];
    }

    public function test_only_the_query_of_a_redirect_comes_before_the_home_page(): void
    {
        $home = Page::factory()->create(['path' => '/']);
        Redirect::add('/?p=12', '/');

        // Without the query, or the browser would go round in circles.
        $this->get('/?p=12')->assertStatus(301)->assertHeader('Location', '/');
        $this->get('/?utm=1&p=12')->assertHeader('Location', '/?utm=1');

        foreach (['/?p=13', '/?p[]=12', '/?p=12&cat=1', '/?page=12', '/?p=%00'] as $path) {
            $this->get($path)->assertOk();
        }

        $home->update(['published_at' => null]);
        $this->get('/?p=12')->assertOk()->assertInertia(fn (Assert $page) => $page->component('site/placeholder'));
    }

    public function test_what_no_path_can_hold_is_only_not_found(): void
    {
        $this->get('/a%00b')->assertNotFound();
        $this->get('/%2F')->assertNotFound();
    }

    public function test_a_page_removed_on_purpose_is_gone(): void
    {
        $page = Page::factory()->create(['path' => '/offer']);
        NarviServer::tool(AddRedirect::class, ['path' => '/offer', 'gone' => true])->assertHasErrors();
        $page->delete();

        NarviServer::tool(AddRedirect::class, ['path' => '/offer', 'target' => '/new', 'gone' => true])->assertHasErrors()->assertStructuredContentPath('violations.0.path', '/target');
        NarviServer::tool(AddRedirect::class, ['path' => '/offer', 'gone' => false])->assertHasErrors()->assertStructuredContentPath('violations.0.path', '/target');
        NarviServer::tool(AddRedirect::class, ['path' => '/offer', 'gone' => true])->assertOk()->assertStructuredContentPath('target', null);
        // For good or not, only once.
        NarviServer::tool(AddRedirect::class, ['path' => '/offer', 'gone' => true])->assertHasErrors()->assertStructuredContentPath('violations.0.path', '/path');

        $this->get('/offer')->assertStatus(410)->assertHeader('X-Robots-Tag', 'noindex')->assertInertia(fn (Assert $page) => $page->component('site/not-found')->where('words.title', 'Page removed'));
        $this->getJson('/offer')->assertStatus(410);
        $this->get('/other')->assertNotFound();

        $this->actingAs(User::factory()->admin()->create())->postJson(route('admin.site.redirects.store'), ['path' => '/old', 'gone' => true])->assertRedirect();
        $old = Redirect::firstWhere('path', '/old');
        $this->get(route('admin.site.edit'))->assertInertia(fn (Assert $assert) => $assert->has('redirects.data', 2)->where('redirects.data.1', ['id' => $old?->id, 'path' => '/old', 'page' => null, 'published' => false]));
        NarviServer::tool(ListRedirects::class)->assertStructuredContentPaths(['total' => 2, 'redirects.0.path' => '/offer', 'redirects.0.page' => null]);
        $this->delete(route('admin.site.redirects.destroy', $old))->assertRedirect();
        $this->get('/old')->assertNotFound();

        // A page at the path wins.
        $page->restore();
        $this->get('/offer')->assertOk();
        $this->assertDatabaseEmpty('redirects');
    }

    public function test_many_are_added_together_or_none_is(): void
    {
        Page::factory()->create(['path' => '/new']);
        $rows = [['path' => '/A.html', 'target' => '/new'], ['path' => '/b', 'gone' => true]];

        NarviServer::tool(AddRedirects::class, ['redirects' => [...$rows, ['path' => '/A%2Ehtml', 'target' => '/new'], ['path' => '/c', 'target' => '/none']]])
            ->assertHasErrors()->assertStructuredContentPaths(['violations.0.path' => '/redirects/2/path', 'violations.1.path' => '/redirects/3/target', 'violations.1.found' => '/none']);

        foreach ([[], 'all', ['a' => $rows[0]], [[...$rows[0], 'url' => 'x']], ['/a'], array_fill(0, 501, $rows[0])] as $refused) {
            NarviServer::tool(AddRedirects::class, ['redirects' => $refused])->assertHasErrors();
        }

        NarviServer::tool(AddRedirects::class, ['redirects' => $rows, 'dry_run' => true])->assertOk()->assertStructuredContentPath('added', 2);
        $this->assertDatabaseEmpty('redirects');

        NarviServer::tool(AddRedirects::class, ['redirects' => [...$rows, ['path' => '/c', 'target' => ' ', 'gone' => true]]])->assertOk()->assertStructuredContentPath('added', 3);
        $this->get('/A.html')->assertRedirect('/new');
        $this->get('/b')->assertStatus(410);
        $this->get('/c')->assertStatus(410);
    }

    public function test_a_file_is_imported_whole_or_not_at_all(): void
    {
        Page::factory()->create(['path' => '/new']);

        // As Excel saves it, with an empty row and one in quotes.
        $good = "\xEF\xBB\xBFFrom;To\r\n/Chi_siamo.html;/new\r\n\r\n\"/a;b\";410\r\n";
        $this->assertSame([1, ['ok' => false, 'dry_run' => false, 'violations' => [
            ['file' => 'redirects', 'path' => '/3/to', 'rule' => 'argument', 'message' => 'No page has this path.', 'found' => '/none'],
            ['file' => 'redirects', 'path' => '/5/to', 'rule' => 'argument', 'message' => 'The target field is required, unless the old address is gone for good.', 'found' => null],
        ]]], $this->import("from,to\n/a,/new\n/b,/none\n\n/c,\n"));
        $this->assertSame([1, '/2'], [($columns = $this->import("from,to\n/a\n"))[0], $columns[1]['violations'][0]['path']]);

        foreach (["/a,/new\n", '', "to,from\n/new,/a\n"] as $withoutNames) {
            $this->assertSame([1, ['ok' => false, 'error' => 'The first row must name the two columns: from,to']], $this->import($withoutNames));
        }

        $this->assertSame([0, ['ok' => true, 'dry_run' => true, 'added' => 2]], $this->import($good, ['--dry-run' => true]));
        $this->assertDatabaseEmpty('redirects');

        $this->assertSame([0, ['ok' => true, 'dry_run' => false, 'added' => 2]], $this->import($good));
        $this->get('/Chi_siamo.html')->assertRedirect('/new');
        $this->get('/a;b')->assertStatus(410);
        $this->artisan('narvi:redirects:import', ['file' => '/no/such/file.csv'])->expectsOutputToContain('cannot be read')->assertFailed();
    }

    /**
     * @param  array<string, bool>  $options
     * @return array{int, array<string, mixed>}
     */
    private function import(string $csv, array $options = []): array
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'narvi');
        file_put_contents($file, $csv);
        $status = Artisan::call('narvi:redirects:import', ['file' => $file, '--json' => true, ...$options]);
        unlink($file);

        return [$status, json_decode(Artisan::output(), true)];
    }
}
