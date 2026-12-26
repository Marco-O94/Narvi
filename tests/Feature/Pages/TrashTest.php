<?php

namespace Tests\Feature\Pages;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\DeletePage;
use App\Mcp\Tools\GetPage;
use App\Mcp\Tools\ListDeletedPages;
use App\Mcp\Tools\ListPages;
use App\Mcp\Tools\PurgeDeletedPage;
use App\Mcp\Tools\RestoreDeletedPage;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Revision;
use App\Models\User;
use App\RevisionConflict;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrashTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_deleted_page_is_not_public_and_comes_back_as_it_was(): void
    {
        $this->actingAs($user = User::factory()->create());
        $page = Page::factory()->create(['path' => '/about', 'title' => 'About']);
        $page->update(['title' => 'About us']);
        Redirect::query()->create(['path' => '/old', 'page_id' => $page->id]);

        $this->delete(route('admin.pages.destroy', $page), ['revision' => 2])->assertRedirect(route('admin.pages.index'));

        foreach (['/about', '/old', route('admin.pages.edit', $page)] as $address) {
            $this->get($address)->assertNotFound();
        }

        $this->putJson(route('admin.pages.publish', $page), ['revision' => 3])->assertNotFound();
        $this->assertStringNotContainsString('/about', (string) $this->get('/sitemap.xml')->getContent());
        $this->get(route('admin.pages.index'))->assertInertia(fn (Assert $inertia) => $inertia->where('pages.data', []));
        $this->get(route('admin.pages.trash'))->assertInertia(fn (Assert $inertia) => $inertia
            ->component('admin/pages/trash')
            ->where('days', 30)
            ->has('pages.data', 1, fn (Assert $row) => $row
                ->where('id', $page->id)->where('title', 'About us')->where('path', '/about')->where('published', true)->where('revision', 3)->has('deletedAt')));

        $this->postJson(route('admin.pages.recover', $page->id), ['revision' => 2])->assertJsonValidationErrors('revision');
        $this->post(route('admin.pages.recover', $page->id), ['revision' => 3])->assertRedirect(route('admin.pages.trash'))->assertSessionHasNoErrors();

        $this->get('/about')->assertOk();
        $this->get('/old')->assertRedirect('/about');
        $this->assertStringContainsString('/about', (string) $this->get('/sitemap.xml')->getContent());
        $this->assertSame(
            [[3, 'restored from the trash', $user->id], [2, 'moved to the trash', $user->id], [1, 'title changed', $user->id]],
            Revision::entries($page->id)->get()->map(fn (Revision $entry): array => [$entry->revision, $entry->summary, $entry->user_id ?? $user->id])->all(),
        );
    }

    public function test_the_path_of_a_deleted_page_is_free_and_a_page_there_keeps_the_old_one_in_the_trash(): void
    {
        $this->actingAs(User::factory()->create());
        [$first, $second] = [$this->deletedPage(), $this->deletedPage()];

        $this->postJson(route('admin.pages.store'), ['title' => 'New', 'path' => '/about', 'description' => null, 'blocks' => []])->assertSessionHasNoErrors();
        $new = Page::query()->sole();

        $this->postJson(route('admin.pages.recover', $first->id), ['revision' => 2])->assertJsonValidationErrors(['path' => 'Another page uses this path now.']);

        foreach ([true, false] as $dryRun) {
            NarviServer::tool(RestoreDeletedPage::class, ['id' => $first->id, 'revision' => 2, 'dry_run' => $dryRun])
                ->assertHasErrors()
                ->assertStructuredContentPaths(['violations.0.file' => 'page', 'violations.0.rule' => 'path', 'violations.0.found' => '/about']);
        }

        $this->assertTrue(Page::query()->sole()->is($new));

        $new->update(['path' => '/new']);
        $this->post(route('admin.pages.recover', $first->id), ['revision' => 2])->assertSessionHasNoErrors();
        $this->postJson(route('admin.pages.recover', $second->id), ['revision' => 2])->assertJsonValidationErrors('path');
    }

    public function test_a_page_whose_blocks_are_no_longer_valid_stays_in_the_trash(): void
    {
        $blocks = [(object) ['id' => 'a', 'type' => 'site/gone', 'version' => 1, 'props' => (object) [], 'children' => []]];
        $page = $this->deletedPage(['blocks' => $blocks]);

        NarviServer::tool(RestoreDeletedPage::class, ['id' => $page->id, 'revision' => 2])
            ->assertHasErrors()
            ->assertStructuredContentPaths(['violations.0.path' => '/0/type', 'violations.0.rule' => 'reference']);
        $this->actingAs(User::factory()->create())
            ->postJson(route('admin.pages.recover', $page->id), ['revision' => 2])->assertJsonValidationErrors('blocks/0/type');

        $this->assertTrue($page->refresh()->trashed());
    }

    public function test_only_an_administrator_removes_a_page_for_good_and_only_from_the_trash(): void
    {
        $page = $this->deletedPage();
        $live = Page::factory()->create(['path' => '/live']);
        Redirect::query()->create(['path' => '/old', 'page_id' => $page->id]);

        $this->delete(route('admin.pages.purge', $page->id), ['revision' => 2])->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->delete(route('admin.pages.purge', $page->id), ['revision' => 2])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->delete(route('admin.pages.purge', $live->id), ['revision' => 1])->assertNotFound();
        $this->post(route('admin.pages.recover', $live->id), ['revision' => 1])->assertNotFound();
        $this->deleteJson(route('admin.pages.purge', $page->id), ['revision' => 1])->assertJsonValidationErrors('revision');
        $this->assertSame(2, Page::withTrashed()->count());

        $this->delete(route('admin.pages.purge', $page->id), ['revision' => 2])->assertRedirect(route('admin.pages.trash'));

        $this->assertTrue(Page::withTrashed()->sole()->is($live));
        $this->assertDatabaseEmpty('revisions');
        $this->assertDatabaseEmpty('redirects');
    }

    public function test_an_agent_lists_restores_and_purges(): void
    {
        $page = Page::factory()->draft()->create(['path' => '/about', 'title' => 'About']);

        NarviServer::tool(DeletePage::class, ['id' => $page->id, 'revision' => 1, 'dry_run' => true])->assertOk();
        $this->assertNotSoftDeleted($page);
        NarviServer::tool(DeletePage::class, ['id' => $page->id, 'revision' => 1])->assertOk()->assertStructuredContentPath('page.revision', 2);

        NarviServer::tool(ListPages::class)->assertStructuredContentPath('total', 0);
        NarviServer::tool(GetPage::class, ['id' => $page->id])->assertHasErrors();
        NarviServer::tool(ListDeletedPages::class, ['search' => 'nothing'])->assertStructuredContentPath('total', 0);
        NarviServer::tool(ListDeletedPages::class, ['search' => 'about'])
            ->assertStructuredContentPaths(['pages.0.id' => $page->id, 'pages.0.status' => 'draft', 'pages.0.revision' => 2]);

        foreach ([RestoreDeletedPage::class, PurgeDeletedPage::class] as $tool) {
            NarviServer::tool($tool, ['id' => $page->id, 'revision' => 1])->assertHasErrors()->assertStructuredContentPath('violations.0.rule', 'conflict')->assertSee('Read it again with list_deleted_pages');
            NarviServer::tool($tool, ['id' => $page->id, 'revision' => 2, 'dry_run' => true])->assertOk()->assertStructuredContentPath('dry_run', true);
            $this->assertSoftDeleted($page);
        }

        NarviServer::tool(RestoreDeletedPage::class, ['id' => $page->id, 'revision' => 2])->assertOk()->assertStructuredContentPaths(['action' => 'restore', 'page.revision' => 3, 'page.status' => 'draft']);

        // It is a page again, so neither tool knows it.
        foreach ([RestoreDeletedPage::class, PurgeDeletedPage::class] as $tool) {
            NarviServer::tool($tool, ['id' => $page->id, 'revision' => 3])->assertHasErrors()->assertStructuredContentPaths(['violations.0.path' => '/id', 'violations.0.rule' => 'exists']);
        }

        $page->refresh()->delete();
        NarviServer::tool(PurgeDeletedPage::class, ['id' => $page->id, 'revision' => 4])->assertOk()->assertStructuredContentPath('action', 'purge');
        $this->assertModelMissing($page);
    }

    public function test_the_trash_is_emptied_after_30_days(): void
    {
        [$old, $recent, $restored] = [$this->deletedPage(), $this->deletedPage(), $this->deletedPage()];
        $live = Page::factory()->create(['path' => '/live']);
        Page::withTrashed()->whereKey([$old->id, $live->id])->toBase()->update(['created_at' => now()->subYear(), 'updated_at' => now()->subYear()]);
        Page::onlyTrashed()->whereKey($old->id)->toBase()->update(['deleted_at' => now()->subDays(30)]);
        Page::onlyTrashed()->whereKey($recent->id)->toBase()->update(['deleted_at' => now()->subDays(29)]);

        // Read by the command just before someone restores it.
        $stale = Page::onlyTrashed()->findOrFail($restored->id);
        Page::onlyTrashed()->findOrFail($restored->id)->restore();

        try {
            $stale->prune();
            $this->fail('A restored page was removed.');
        } catch (RevisionConflict) {
            $this->assertNotSoftDeleted($restored);
        }

        $command = array_filter(app(Schedule::class)->events(), fn ($event): bool => str_contains((string) $event->command, 'model:prune'));
        $this->assertSame('0 0 * * *', array_first($command)?->expression);
        $this->assertSame(0, Artisan::call('model:prune', ['--model' => [Page::class], '--chunk' => 100]));

        $this->assertEqualsCanonicalizing([$recent->id, $restored->id, $live->id], Page::withTrashed()->pluck('id')->all());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function deletedPage(array $attributes = []): Page
    {
        $page = Page::factory()->create(['path' => '/about', ...$attributes]);
        $page->delete();

        return $page;
    }
}
