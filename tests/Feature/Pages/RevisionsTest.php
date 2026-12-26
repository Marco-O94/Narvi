<?php

namespace Tests\Feature\Pages;

use App\Http\Requests\Settings\TokenRequest;
use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\DeletePage;
use App\Mcp\Tools\GetPage;
use App\Mcp\Tools\GetSite;
use App\Mcp\Tools\ListPageRevisions;
use App\Mcp\Tools\ListPages;
use App\Mcp\Tools\ListSiteRevisions;
use App\Mcp\Tools\PublishPage;
use App\Mcp\Tools\RestorePageRevision;
use App\Mcp\Tools\RestoreSiteRevision;
use App\Mcp\Tools\SavePage;
use App\Mcp\Tools\SaveSite;
use App\Models\Page;
use App\Models\Revision;
use App\Models\User;
use App\RevisionConflict;
use App\Site;
use App\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Mcp\Server\Tool;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Tests\TestCase;

class RevisionsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('panelPageWrites')]
    public function test_the_panel_refuses_a_change_of_a_page_based_on_an_old_revision(string $method, string $route, array $body): void
    {
        $this->actingAs(User::factory()->create());
        $page = $this->changedPage();
        $before = $this->state();
        $url = route($route, $route === 'admin.pages.restore' ? [$page, 1] : $page);

        $this->json($method, $url, [...$body, 'revision' => 1])->assertUnprocessable()->assertOnlyJsonValidationErrors(['revision' => 'This page was changed after you opened it.']);
        $this->json($method, $url, $body)->assertUnprocessable()->assertOnlyJsonValidationErrors(['revision' => 'required']);

        // As the browser sends it: back to where it was, with the error to show.
        $this->from('/admin/pages')->withHeader('X-Inertia', 'true')
            ->call($method, $url, server: ['CONTENT_TYPE' => 'application/json'], content: (string) json_encode([...$body, 'revision' => 1]))
            ->assertRedirect('/admin/pages')->assertSessionHasErrors('revision');

        $this->flushHeaders();
        $this->assertSame($before, $this->state());

        $this->json($method, $url, [...$body, 'revision' => 2])->assertRedirect();
        $this->assertNotSame($before, $this->state());
    }

    /**
     * @return array<string, array{string, string, array<string, mixed>}>
     */
    public static function panelPageWrites(): array
    {
        return [
            'save' => ['PUT', 'admin.pages.update', ['title' => 'Stale', 'path' => '/about', 'description' => null, 'blocks' => []]],
            'unpublish' => ['DELETE', 'admin.pages.unpublish', []],
            'delete' => ['DELETE', 'admin.pages.destroy', []],
            'restore' => ['POST', 'admin.pages.restore', []],
        ];
    }

    public function test_the_panel_refuses_to_publish_a_revision_nobody_read(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->draft()->create();
        $page->update(['title' => 'Theirs']);

        $this->putJson(route('admin.pages.publish', $page), ['revision' => 1])->assertUnprocessable()->assertOnlyJsonValidationErrors(['revision']);
        $this->assertNull($page->refresh()->published_at);

        $this->putJson(route('admin.pages.publish', $page), ['revision' => 2])->assertRedirect();
        $this->assertNotNull($page->refresh()->published_at);
    }

    public function test_the_panel_refuses_a_change_of_the_site_based_on_an_old_revision(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Site::current()->save(['name' => 'Theirs']);
        $before = $this->state();
        $site = ['name' => 'Stale', 'description' => null, 'language' => 'en', 'header' => [], 'footer' => []];

        $this->putJson(route('admin.site.update'), [...$site, 'revision' => 0])->assertUnprocessable()->assertOnlyJsonValidationErrors(['revision' => 'This site was changed']);
        $this->putJson(route('admin.site.update'), $site)->assertUnprocessable()->assertOnlyJsonValidationErrors(['revision']);
        $this->postJson(route('admin.site.restore', 0), ['revision' => 0])->assertUnprocessable()->assertOnlyJsonValidationErrors(['revision']);
        $this->assertSame($before, $this->state());

        $this->putJson(route('admin.site.update'), [...$site, 'revision' => 1])->assertRedirect()->assertInertiaFlash('revision', 2);
        $this->assertSame(['Stale', 2], [Site::current()->name, Site::current()->revision]);
    }

    /**
     * @param  class-string<Tool>  $tool
     * @param  array<string, mixed>  $arguments
     */
    #[DataProvider('toolWrites')]
    public function test_the_tools_refuse_a_change_based_on_an_old_revision(string $tool, string $subject, array $arguments): void
    {
        $page = $this->changedPage();
        Site::current()->save(['name' => 'One']);
        Site::current()->save(['name' => 'Two']);
        $before = $this->state();

        if ($subject === 'page') {
            $arguments['id'] = $page->id;
        }

        foreach ([true, false] as $dryRun) {
            NarviServer::tool($tool, [...$arguments, 'revision' => 1, 'dry_run' => $dryRun])
                ->assertHasErrors()
                ->assertStructuredContentCount(1, 'violations')
                ->assertStructuredContentPaths(['ok' => false, 'violations.0.file' => $subject, 'violations.0.path' => '', 'violations.0.rule' => 'conflict', 'violations.0.found' => 2])
                ->assertSee(["get_$subject", 'revision 2']);
        }

        NarviServer::tool($tool, $arguments)->assertHasErrors()->assertStructuredContentPaths(['violations.0.path' => '/revision', 'violations.0.rule' => 'argument']);
        NarviServer::tool($tool, [...$arguments, 'revision' => 2, 'dry_run' => true])->assertOk()->assertStructuredContentPath('dry_run', true);
        $this->assertSame($before, $this->state());

        NarviServer::tool($tool, [...$arguments, 'revision' => 2])->assertOk();
        $this->assertNotSame($before, $this->state());
    }

    /**
     * @return array<string, array{class-string<Tool>, string, array<string, mixed>}>
     */
    public static function toolWrites(): array
    {
        return [
            'save_page' => [SavePage::class, 'page', ['path' => '/about', 'title' => 'Stale', 'blocks' => []]],
            'publish_page' => [PublishPage::class, 'page', ['published' => false]],
            'delete_page' => [DeletePage::class, 'page', []],
            'restore_page_revision' => [RestorePageRevision::class, 'page', ['restore' => 1]],
            'save_site' => [SaveSite::class, 'site', ['name' => 'Stale']],
            'restore_site_revision' => [RestoreSiteRevision::class, 'site', ['restore' => 1]],
        ];
    }

    public function test_the_tools_that_read_give_the_revision(): void
    {
        $page = $this->changedPage();
        Site::current()->save(['name' => 'One']);

        NarviServer::tool(GetPage::class, ['id' => $page->id])->assertOk()->assertStructuredContentPath('revision', 2);
        NarviServer::tool(ListPages::class)->assertOk()->assertStructuredContentPath('pages.0.revision', 2);
        NarviServer::tool(GetSite::class)->assertOk()->assertStructuredContentPath('revision', 1);
    }

    public function test_of_two_writers_that_read_the_same_page_only_the_first_one_writes(): void
    {
        $id = Page::factory()->create(['title' => 'Before'])->id;

        foreach (['save' => fn (Page $page) => $page->update(['title' => 'Second']), 'delete' => fn (Page $page) => $page->delete()] as $write) {
            [$first, $second] = [Page::findOrFail($id), Page::findOrFail($id)];
            $first->update(['title' => "First $first->revision"]);

            try {
                $write($second);
                $this->fail('The second write went through.');
            } catch (RevisionConflict $conflict) {
                $this->assertSame($first->revision, $conflict->violation->found);
            }

            $this->assertSame($first->title, Page::findOrFail($id)->title);
            $this->assertSame($first->revision - 1, Revision::query()->count());
        }

        $gone = Page::findOrFail($id);
        Page::findOrFail($id)->delete();
        $this->expectException(RevisionConflict::class);
        $gone->update(['title' => 'Back from the dead']);
    }

    public function test_of_two_writers_that_read_the_same_site_only_the_first_one_writes(): void
    {
        // Also before the first change, when nothing is stored yet.
        foreach (['One', 'Two'] as $name) {
            [$first, $second] = [Site::current(), Site::current()];
            $first->save(['name' => $name]);

            try {
                $second->save(['name' => 'Second', 'language' => 'it']);
                $this->fail('The second write went through.');
            } catch (RevisionConflict) {
                $this->assertSame([$name, 'en'], [Site::current()->name, Site::current()->language]);
            }
        }

        $this->assertSame(2, Revision::query()->count());
    }

    public function test_a_page_created_twice_at_once_is_a_validation_error(): void
    {
        $this->actingAs(User::factory()->create());
        // Another request takes the path after the checks of this one.
        $race = fn (Page $page) => DB::table('pages')->insertOrIgnore(['path' => '/about', 'title' => 'Theirs', 'blocks' => '[]']);
        Page::creating($race);

        $body = ['title' => 'Mine', 'path' => '/about', 'description' => null, 'blocks' => []];
        $this->postJson(route('admin.pages.store'), $body)->assertUnprocessable()->assertOnlyJsonValidationErrors(['path' => 'taken']);

        DB::table('pages')->delete();
        NarviServer::tool(SavePage::class, ['title' => 'Mine', 'path' => '/about', 'blocks' => []])
            ->assertHasErrors()
            ->assertStructuredContentPaths(['violations.0.file' => 'arguments', 'violations.0.path' => '/path', 'violations.0.rule' => 'argument']);

        DB::table('pages')->delete();
        $page = Page::withoutEvents(fn (): Page => Page::factory()->create(['path' => '/old']));
        Page::updating($race);
        $this->putJson(route('admin.pages.update', $page), [...$body, 'revision' => 1])->assertUnprocessable()->assertOnlyJsonValidationErrors(['path']);
        $this->assertSame(['/old', 1], [$page->refresh()->path, $page->revision]);
        $this->assertDatabaseEmpty('revisions');
    }

    public function test_each_change_of_a_page_keeps_the_state_before_it_and_who_made_it(): void
    {
        $ada = User::factory()->create(['name' => 'Ada']);
        $page = Page::factory()->draft()->create(['path' => '/about', 'title' => 'First', 'blocks' => [self::node('core/section')]]);
        $edit = ['path' => '/about', 'title' => 'Second', 'description' => $page->description, 'blocks' => []];

        $this->actingAs($ada)->putJson(route('admin.pages.update', $page), [...$edit, 'revision' => 1])->assertRedirect()->assertInertiaFlash('revision', 2);
        $this->putJson(route('admin.pages.publish', $page), ['revision' => 2])->assertRedirect();
        // Nothing to change: no entry.
        $this->putJson(route('admin.pages.publish', $page), ['revision' => 3])->assertRedirect();
        $this->app['auth']->forgetGuards();

        $token = $ada->createToken('Laptop', TokenRequest::SCOPES['write'])->plainTextToken;
        $this->callTool($token, 'publish_page', ['id' => $page->id, 'published' => false, 'revision' => 3]);

        NarviServer::tool(SavePage::class, [...$edit, 'id' => $page->id, 'path' => '/team', 'revision' => 4])->assertOk();

        $this->assertEquals([self::node('core/section')], Revision::content($page->id, 1)['blocks']);

        $who = ['id' => $ada->id, 'name' => 'Ada'];
        $expected = [
            ['revision' => 4, 'path' => '/about', 'title' => 'Second', 'status' => 'draft', 'summary' => 'path changed', 'user' => null, 'token' => null, 'local' => true],
            ['revision' => 3, 'path' => '/about', 'title' => 'Second', 'status' => 'published', 'summary' => 'unpublished', 'user' => $who, 'token' => 'Laptop', 'local' => false],
            ['revision' => 2, 'path' => '/about', 'title' => 'Second', 'status' => 'draft', 'summary' => 'published', 'user' => $who, 'token' => null, 'local' => false],
            ['revision' => 1, 'path' => '/about', 'title' => 'First', 'status' => 'draft', 'summary' => 'blocks, title changed', 'user' => $who, 'token' => null, 'local' => false],
        ];
        $history = self::history($page->id);
        $this->assertSame($expected, array_map(fn (array $entry): array => array_diff_key($entry, ['replaced_at' => null]), $history));

        NarviServer::tool(ListPageRevisions::class, ['id' => $page->id])->assertOk()->assertStructuredContent(fn ($json) => $json
            ->where('current', 5)->where('total', 4)->where('page', 1)->where('next_page', null)
            // For who reads "user" as the author of the state.
            ->where('revisions.0.replaced_by', ['revision' => 5, 'who' => 'Local agent', 'change' => 'path changed'])
            ->where('revisions.1.replaced_by', ['revision' => 4, 'who' => 'Ada, with the token "Laptop"', 'change' => 'unpublished'])
            ->where('revisions.2.replaced_by', ['revision' => 3, 'who' => 'Ada', 'change' => 'published'])
            ->where('revisions', fn ($entries): bool => $entries->map(fn ($entry): array => Arr::except($entry, 'replaced_by'))->all() === $history));
        $this->actingAs($ada)->get(route('admin.pages.edit', $page))->assertInertia(fn (Assert $inertia) => $inertia->where('page.revision', 5)->where('history.data', $history));

        // What a person did is not taken for the work of an agent once their account is gone.
        $ada->delete();
        $this->assertSame([[4, null, true], [3, 'Laptop', false], [2, null, false], [1, null, false]], array_map(fn (array $entry): array => [$entry['revision'], $entry['token'], $entry['local']], self::history($page->id)));
        // The release before did not say it.
        Revision::query()->where('revision', 1)->update(['is_local' => null]);
        $this->assertTrue(self::history($page->id)[3]['local']);
    }

    public function test_each_change_of_the_site_keeps_the_state_before_it_and_who_made_it(): void
    {
        $ada = User::factory()->admin()->create(['name' => 'Ada']);
        $token = $ada->createToken('Laptop', TokenRequest::SCOPES['admin'])->plainTextToken;

        $this->callTool($token, 'save_site', ['name' => 'Oak', 'language' => 'it', 'revision' => 0]);
        NarviServer::tool(SaveSite::class, ['header' => [self::node('core/section')], 'name' => 'Oak', 'revision' => 1])->assertOk();
        // Nothing to change: no entry.
        NarviServer::tool(SaveSite::class, ['name' => 'Oak', 'revision' => 2])->assertOk()->assertStructuredContentPath('revision', 2);

        $history = self::history(null);
        $this->assertSame([
            ['revision' => 1, 'summary' => 'header changed', 'user' => null, 'token' => null, 'local' => true],
            ['revision' => 0, 'summary' => 'name, language changed', 'user' => ['id' => $ada->id, 'name' => 'Ada'], 'token' => 'Laptop', 'local' => false],
        ], array_map(fn (array $entry): array => array_diff_key($entry, ['replaced_at' => null]), $history));

        NarviServer::tool(ListSiteRevisions::class)->assertOk()->assertStructuredContent(fn ($json) => $json
            ->where('current', 2)->where('total', 2)->where('page', 1)->where('next_page', null)
            ->where('revisions.0.replaced_by', ['revision' => 2, 'who' => 'Local agent', 'change' => 'header changed'])
            ->where('revisions.1', fn ($entry): bool => Arr::except(collect($entry)->all(), 'replaced_by') === $history[1]));
        $this->actingAs($ada)->get(route('admin.site.edit'))->assertInertia(fn (Assert $inertia) => $inertia->where('site.revision', 2)->where('history.data', $history));
    }

    public function test_the_history_names_the_settings_for_people(): void
    {
        Site::current()->save(['person_publishes' => true, 'discourage_search' => true, 'allow_ai_training' => false, 'name' => 'Oak']);
        $page = Page::factory()->draft()->create();
        $page->update(['seo_title' => 'Oak', 'noindex' => true, 'published_at' => now()]);
        $page->fill(['title' => 'New'])->save(['summary' => 'accepted a proposed version of "a, noindex changed"']);

        $this->assertSame('who may publish, hiding from search engines, permission to train AI models, name changed', self::history(null)[0]['summary']);
        $this->assertSame(['accepted a proposed version of "a, noindex changed"', 'title for search engines, hiding from search engines changed, published'], array_column(self::history($page->id), 'summary'));
        NarviServer::tool(ListPageRevisions::class, ['id' => $page->id])->assertStructuredContentPath('revisions.1.replaced_by.change', 'title for search engines, hiding from search engines changed, published');
    }

    public function test_the_same_blocks_with_their_keys_in_another_order_are_no_change(): void
    {
        $blocks = [(object) ['id' => 'a', 'type' => 'core/section', 'version' => 1, 'props' => (object) ['width' => 'wide', 'padding' => 'sm'], 'children' => [self::node('core/section')]]];
        $page = Page::factory()->create(['title' => 'First', 'blocks' => $blocks]);
        Site::current()->save(['header' => $blocks]);

        // As the editor sends it back right after the page was created, and as an agent sends the same call twice.
        Page::findOrFail($page->id)->update(['blocks' => $blocks]);
        $page->update(['blocks' => Page::findOrFail($page->id)->blocks]);
        Site::current()->save(['header' => $blocks]);
        $this->assertSame([1, 1], [Page::findOrFail($page->id)->revision, Site::current()->revision]);
        $this->assertSame([], self::history($page->id));

        Page::findOrFail($page->id)->update(['blocks' => $blocks, 'title' => 'Second']);
        $this->assertSame('title changed', Revision::entries($page->id)->value('summary'));

        // The order of a list, an empty object and the type of a value do count.
        foreach ([['[1,2]', '[2,1]'], ['{}', '[]'], ['{"a":"1"}', '{"a":1}'], ['{"a":"1"}', '{"a":"01"}'], ['{"a":null}', '{}']] as [$one, $other]) {
            $this->assertFalse(Revision::sameJson($one, $other), "$one and $other");
        }
    }

    public function test_the_last_50_states_of_each_are_kept(): void
    {
        $other = $this->changedPage();
        $page = Page::factory()->create(['title' => 'Edit 0']);

        for ($i = 1; $i <= 52; $i++) {
            $page->update(['title' => "Edit $i"]);
            Site::current()->save(['name' => "Edit $i"]);
        }

        $this->assertSame(range(52, 3), array_column(self::history($page->id), 'revision'));
        $this->assertSame(range(51, 2), array_column(self::history(null), 'revision'));
        $this->assertCount(1, self::history($other->id));

        $page->forceDelete();
        $this->assertSame([], self::history($page->id));
        $this->assertDatabaseCount('revisions', 51);
    }

    public function test_the_panel_filters_the_history_by_day_and_by_who_and_shows_it_in_pages(): void
    {
        [$ada, $bob] = [User::factory()->create(['name' => 'Ada']), User::factory()->create(['name' => 'Bob'])];
        $page = $this->changedPage();
        Revision::query()->delete();
        // One a day from 1 December, at 23:30 in London.
        foreach (range(1, 25) as $day) {
            Revision::query()->create(['page_id' => $page->id, 'revision' => $day, 'content' => (object) ['title' => 'A', 'path' => '/a'], 'summary' => 'title changed', ...match (true) {
                $day <= 3 => ['user_id' => $ada->id],
                $day === 4 => ['user_id' => $ada->id, 'token_name' => 'Laptop'],
                $day === 5 => ['is_local' => false],
                default => ['is_local' => true],
            }])->forceFill(['created_at' => "2026-12-$day 23:30:00"])->save();
        }
        Revision::query()->create(['page_id' => null, 'revision' => 1, 'content' => (object) [], 'summary' => 'name changed', 'user_id' => $bob->id]);
        $this->actingAs($ada);
        $assertShown = function (array $revisions, array $filters, array $shown = []) use ($page): void {
            $names = array_combine(array_map(fn (string $name): string => "history_$name", array_keys($filters)), $filters);
            $this->get(route('admin.pages.edit', [$page, ...$names]))->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
                ->where('history.data', fn ($entries): bool => $entries->pluck('revision')->all() === $revisions)
                ->where('history.filters', ['by' => '', 'from' => '', 'to' => '', ...$shown]));
        };

        $assertShown(range(25, 6), []);
        $assertShown(range(5, 1), ['page' => '2']);
        $this->get(route('admin.pages.edit', $page))->assertInertia(fn (Assert $inertia) => $inertia->where('history.total', 25)->where('history.authors', [
            ['local' => false, 'token' => null, 'user' => null, 'value' => ':'],
            ['local' => true, 'token' => null, 'user' => null, 'value' => 'local'],
            ['local' => false, 'token' => null, 'user' => ['id' => $ada->id, 'name' => 'Ada'], 'value' => "$ada->id:"],
            ['local' => false, 'token' => 'Laptop', 'user' => ['id' => $ada->id, 'name' => 'Ada'], 'value' => "$ada->id:Laptop"],
        ]));

        $assertShown([3, 2, 1], ['by' => "$ada->id:"], ['by' => "$ada->id:"]);
        $assertShown([4], ['by' => "$ada->id:Laptop"], ['by' => "$ada->id:Laptop"]);
        $assertShown([5], ['by' => ':'], ['by' => ':']);
        $assertShown([8, 7, 6], ['by' => 'local', 'to' => '2026-12-08'], ['by' => 'local', 'to' => '2026-12-08']);

        // Both days are in. In Rome it was the day after already.
        $days = ['from' => '2026-12-10', 'to' => '2026-12-11'];
        $assertShown([11, 10], $days, $days);
        $assertShown([10, 9], [...$days, 'zone' => 'Europe/Rome'], $days);
        $assertShown([], ['from' => '2027-01-01'], ['from' => '2027-01-01']);

        // Somebody typed it.
        $assertShown(range(25, 6), ['from' => '0000-01-01', 'to' => '20x', 'by' => "\0", 'zone' => 'Nowhere']);
        $this->get(route('admin.pages.edit', $page).'?history_from[]=2026-12-10&history_by[]=local&history_zone[]=UTC')->assertOk();
    }

    public function test_a_page_is_restored_as_it_was_and_the_restore_can_be_undone(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->create(['path' => '/about', 'title' => 'First', 'description' => null, 'blocks' => [self::node('core/section')]]);
        $page->update(['path' => '/team', 'title' => 'Second', 'description' => 'Us.', 'blocks' => [], 'published_at' => null]);

        $this->post(route('admin.pages.restore', [$page, 1]), ['revision' => 2])->assertSessionHasNoErrors()->assertRedirect(route('admin.pages.edit', $page));

        $page->refresh();
        $this->assertSame(['/about', 'First', null, 3], [$page->path, $page->title, $page->description, $page->revision]);
        $this->assertEquals([self::node('core/section')], $page->blocks);
        $this->assertNotNull($page->published_at);
        $this->assertSame('restored revision 1', Revision::entries($page->id)->value('summary'));

        NarviServer::tool(RestorePageRevision::class, ['id' => $page->id, 'restore' => 2, 'revision' => 3])
            ->assertOk()
            ->assertStructuredContentPaths(['action' => 'restore', 'page.path' => '/team', 'page.status' => 'draft', 'page.revision' => 4]);
    }

    public function test_the_site_is_restored_as_it_was(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Site::current()->save(['name' => 'Oak', 'header' => [self::node('core/section')]]);
        Site::current()->save(['name' => 'Elm', 'description' => 'Trees.', 'header' => []]);

        $this->post(route('admin.site.restore', 1), ['revision' => 2])->assertSessionHasNoErrors()->assertRedirect(route('admin.site.edit'));

        $site = Site::current();
        $this->assertSame(['Oak', null, 3], [$site->name, $site->description, $site->revision]);
        $this->assertEquals([self::node('core/section')], $site->header);

        NarviServer::tool(RestoreSiteRevision::class, ['restore' => 2, 'revision' => 3])->assertOk()->assertStructuredContentPaths(['action' => 'restore', 'revision' => 4]);
        $this->assertSame('Trees.', Site::current()->description);
    }

    public function test_a_restore_of_the_site_leads_to_where_the_change_was_made(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $blocks = [self::node('core/section')];
        $places = [
            [['name' => 'Oak', 'person_publishes' => true], 'name'],
            [['theme' => (object) [...(array) Theme::defaults(), 'radius' => 'lg']], 'theme'],
            [['header' => $blocks], 'header'],
            [['languages' => (object) ['it' => (object) []]], 'languages'],
            [['languages' => (object) ['it' => (object) ['footer' => $blocks]]], 'languages/it/footer'],
            [['languages' => (object) []], 'languages'],
            // A restore brings none of these back: the language that came since stays, and so do who may publish and the modules.
            [['languages' => (object) ['fr' => (object) []]], 'languages'],
            [['person_publishes' => false], 'person_publishes'],
            [['modules' => ['contact' => false]], null],
        ];

        foreach ($places as [$change]) {
            Site::current()->save($change);
        }

        $this->assertSame(array_column($places, 1), array_map(Site::changedAfter(...), array_keys($places)));

        $restore = function (int $revision): TestResponse {
            // The browser is on a screen, which took what the last answer said.
            $this->get(route('admin.site.part.edit', 'footer'))->assertOk();

            return $this->from(route('admin.site.part.edit', 'footer'))->post(route('admin.site.restore', $revision), ['revision' => Site::current()->revision])->assertSessionHasNoErrors();
        };
        foreach ([8 => 'history', 7 => 'person_publishes', 6 => 'languages'] as $revision => $section) {
            $restore($revision)->assertRedirect(route('admin.site.edit'))->assertInertiaFlash('section', $section)->assertInertiaFlash('toast.type', 'info');
        }
        $this->assertSame(9, Site::current()->revision);

        $restore(4)->assertRedirect(route('admin.site.part.edit', ['part' => 'footer', 'language' => 'it']))->assertInertiaFlashMissing('section')->assertInertiaFlash('toast.type', 'success');
        $restore(2)->assertRedirect(route('admin.site.part.edit', 'header'));
        $restore(1)->assertRedirect(route('admin.site.edit'))->assertInertiaFlash('section', 'theme');
    }

    public function test_a_state_that_is_no_longer_valid_is_not_restored(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $page = Page::factory()->published()->create(['path' => '/about', 'blocks' => [self::node('site/removed')]]);
        $page->update(['path' => '/team', 'blocks' => []]);
        Page::factory()->create(['path' => '/about']);
        Site::current()->save(['footer' => [self::node('site/removed')]]);
        Site::current()->save(['footer' => []]);
        $before = $this->state();

        $this->postJson(route('admin.pages.restore', [$page, 1]), ['revision' => 2])->assertUnprocessable()->assertOnlyJsonValidationErrors(['path', 'blocks/0/type']);
        $this->postJson(route('admin.site.restore', 1), ['revision' => 2])->assertUnprocessable()->assertOnlyJsonValidationErrors(['footer/0/type']);

        foreach ([true, false] as $dryRun) {
            NarviServer::tool(RestorePageRevision::class, ['id' => $page->id, 'restore' => 1, 'revision' => 2, 'dry_run' => $dryRun])
                ->assertHasErrors()
                ->assertStructuredContentPaths(['violations.0.rule' => 'path', 'violations.1.file' => 'page', 'violations.1.path' => '/0/type', 'violations.1.rule' => 'reference']);
            NarviServer::tool(RestoreSiteRevision::class, ['restore' => 1, 'revision' => 2, 'dry_run' => $dryRun])
                ->assertHasErrors()
                ->assertStructuredContentPaths(['violations.0.file' => 'footer', 'violations.0.path' => '/0/type', 'violations.0.rule' => 'reference']);
        }

        $this->assertSame($before, $this->state());
    }

    public function test_a_revision_that_the_history_does_not_hold_is_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $page = Page::factory()->create();
        // The history of another page is not that of this one.
        $this->changedPage();

        $this->post(route('admin.pages.restore', [$page, 1]), ['revision' => 1])->assertNotFound();
        $this->post(route('admin.site.restore', 1), ['revision' => 0])->assertNotFound();
        NarviServer::tool(RestorePageRevision::class, ['id' => $page->id, 'restore' => 1, 'revision' => 1])->assertHasErrors()->assertStructuredContentPaths(['violations.0.path' => '/restore', 'violations.0.rule' => 'exists']);
        NarviServer::tool(RestoreSiteRevision::class, ['restore' => 1, 'revision' => 0])->assertHasErrors()->assertStructuredContentPaths(['violations.0.path' => '/restore', 'violations.0.rule' => 'exists']);
    }

    /**
     * All of it, as the panel shows it.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function history(?int $pageId): array
    {
        return Revision::entries($pageId)->get()->map(Revision::row(...))->all();
    }

    /** A published page at revision 2. */
    private function changedPage(): Page
    {
        $page = Page::factory()->create(['path' => '/about', 'title' => 'First']);
        $page->update(['title' => 'Theirs']);

        return $page;
    }

    /** All that a refused write must leave as it was. */
    private function state(): string
    {
        return (string) json_encode(array_map(
            fn (string $table): array => DB::table($table)->orderBy($table === 'settings' ? 'key' : 'id')->get()->all(),
            ['pages', 'settings', 'revisions'],
        ));
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callTool(string $token, string $tool, array $arguments): void
    {
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]], ['Authorization' => "Bearer $token"])
            ->assertJsonPath('result.structuredContent.ok', true);

        // The local server, called next, knows no user.
        $this->app['auth']->setDefaultDriver('web');
        $this->app['auth']->forgetGuards();
    }

    private static function node(string $type): stdClass
    {
        return (object) ['id' => 'a', 'type' => $type, 'version' => 1, 'props' => (object) [], 'children' => []];
    }
}
