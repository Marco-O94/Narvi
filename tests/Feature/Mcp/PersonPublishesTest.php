<?php

namespace Tests\Feature\Mcp;

use App\Dashboard;
use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\AddRedirect;
use App\Mcp\Tools\AddRedirects;
use App\Mcp\Tools\DeletePage;
use App\Mcp\Tools\DeleteRedirect;
use App\Mcp\Tools\DescribeMedia;
use App\Mcp\Tools\GetPage;
use App\Mcp\Tools\GetSite;
use App\Mcp\Tools\InstallBlock;
use App\Mcp\Tools\PublishPage;
use App\Mcp\Tools\PurgeDeletedPage;
use App\Mcp\Tools\RemoveBlock;
use App\Mcp\Tools\RestoreDeletedPage;
use App\Mcp\Tools\RestorePageRevision;
use App\Mcp\Tools\RestoreSiteRevision;
use App\Mcp\Tools\SaveDashboard;
use App\Mcp\Tools\SavePage;
use App\Mcp\Tools\SaveSite;
use App\Mcp\Tools\SaveTheme;
use App\Mcp\Tools\SubmitBlock;
use App\Mcp\Tools\TranslatePage;
use App\Mcp\Tools\UploadMedia;
use App\Models\Media;
use App\Models\Page;
use App\Models\Proposal;
use App\Models\Redirect;
use App\Models\User;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use stdClass;
use Tests\InstallsBlocks;
use Tests\TestCase;

class PersonPublishesTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    public function test_a_block_in_another_place_of_the_one_around_it_is_a_change(): void
    {
        $blocks = fn (string $slot): array => [self::block('cover', 'site/photo-cover', [], [(object) [...(array) self::block('nav', 'core/nav', []), 'slot' => $slot]])];
        $page = Page::factory()->create(['blocks' => $blocks('menu')]);

        foreach (['menu' => false, 'side' => true] as $slot => $isMoved) {
            $proposal = new Proposal;
            $proposal->content = (object) ['blocks' => $blocks($slot)];
            $this->assertSame(['fields' => [], 'blocks' => [], 'moved' => $isMoved], $proposal->changes($page));
        }
    }

    public function test_no_tool_changes_what_visitors_see_while_a_person_publishes(): void
    {
        Site::current()->save(['name' => 'Oak', 'languages' => (object) ['it' => (object) []]]);
        Site::current()->save(['person_publishes' => true, 'agents_send_code' => true]);

        $this->install('site/title');
        $this->install('site/outer', tree: 'site/title');
        $public = Page::factory()->create(['path' => '/about', 'blocks' => [self::block('outer', 'site/outer', ['text' => 'Now'])]]);
        $code = fn (array $manifest): array => [...array_map(json_decode(...), ['block' => self::code($manifest)['block.json'], 'fixtures' => self::code()['fixtures.json']]), 'code' => self::code()['index.tsx']];
        NarviServer::tool(SubmitBlock::class, $code(['type' => 'site/shown']))->assertOk();
        Page::factory()->published()->create(['path' => '/count', 'blocks' => [self::block('count', 'site/shown', ['title' => 'Now'])]]);
        $draft = Page::factory()->draft()->create();
        $wasPublic = Page::factory()->create();
        $wasPublic->update(['published_at' => null]);
        $trashed = Page::factory()->create();
        $trashed->delete();
        Redirect::add('/old', '/about');
        $image = Media::query()->create(['path' => 'media/chair.jpg', 'name' => 'chair.jpg', 'mime_type' => 'image/jpeg', 'size' => 1, 'width' => 10, 'height' => 10]);

        $content = ['path' => '/about', 'title' => 'New', 'blocks' => []];
        $refused = [
            [SavePage::class, [...$content, 'id' => $public->id, 'revision' => 1]],
            [SavePage::class, ['path' => '/new', 'title' => 'New', 'blocks' => [], 'composites' => [self::sent('site/title', replace: true)]]],
            [PublishPage::class, ['id' => $draft->id, 'revision' => 1, 'published' => true]],
            [PublishPage::class, ['id' => $public->id, 'revision' => 1, 'published' => false]],
            [DeletePage::class, ['id' => $public->id, 'revision' => 1]],
            [RestoreDeletedPage::class, ['id' => $trashed->id, 'revision' => 2]],
            [RestorePageRevision::class, ['id' => $wasPublic->id, 'restore' => 1, 'revision' => 2]],
            [InstallBlock::class, (array) self::sent('site/title')],
            [SubmitBlock::class, $code(['type' => 'site/shown', 'title' => 'New'])],
            [SaveSite::class, ['revision' => 2, 'name' => 'Elm']],
            [SaveTheme::class, ['revision' => 2, 'radius' => 'lg']],
            [RestoreSiteRevision::class, ['restore' => 0, 'revision' => 2]],
            [AddRedirect::class, ['path' => '/older', 'target' => '/about']],
            [AddRedirects::class, ['redirects' => [['path' => '/older', 'target' => '/about']]]],
            [DeleteRedirect::class, ['path' => '/old']],
        ];
        $before = [$this->state(), $this->installedFiles()];

        foreach ($refused as [$tool, $arguments]) {
            foreach ([[], ['dry_run' => true]] as $dryRun) {
                NarviServer::tool($tool, [...$arguments, ...$dryRun])->assertHasErrors()
                    ->assertStructuredContentPaths(['ok' => false, 'violations.0.file' => 'server', 'violations.0.rule' => 'person']);
            }
        }

        // Not even one that a token of an administrator calls over HTTP.
        $token = User::factory()->admin()->create()->createToken('Agent', ['read', 'write', 'admin'])->plainTextToken;
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'save_site', 'arguments' => ['revision' => 2, 'name' => 'Elm']]], ['Authorization' => "Bearer $token"])
            ->assertJsonPath('result.structuredContent.violations.0.rule', 'person');

        $this->assertEquals($before, [$this->state(), $this->installedFiles()]);

        // Every other tool that writes is here too: a new one belongs in one of the two lists.
        $allowed = [
            [SavePage::class, ['path' => '/new', 'title' => 'New', 'blocks' => [], 'composites' => [self::sent('site/title'), self::sent('site/other')]]],
            [SavePage::class, ['id' => $draft->id, 'revision' => 1, ...$content, 'path' => '/draft']],
            [TranslatePage::class, ['id' => $public->id, 'language' => 'it']],
            [DeletePage::class, ['id' => $draft->id, 'revision' => 2]],
            [RestoreDeletedPage::class, ['id' => $draft->id, 'revision' => 3]],
            [RestorePageRevision::class, ['id' => $draft->id, 'restore' => 1, 'revision' => 4]],
            [PurgeDeletedPage::class, ['id' => $trashed->id, 'revision' => 2]],
            [InstallBlock::class, (array) self::sent('site/other')],
            [SubmitBlock::class, $code([])],
            [RemoveBlock::class, ['type' => 'site/other']],
            // The text that a block gets when a person adds the image later.
            [DescribeMedia::class, ['id' => $image->id, 'alt' => 'An oak chair']],
            // Dry, because the library of this test is the real directory.
            [UploadMedia::class, ['data' => base64_encode((string) file_get_contents(dirname(__DIR__, 2).'/fixtures/images/small.png')), 'filename' => 'chair.png', 'dry_run' => true]],
            // Only who uses the panel sees it.
            [SaveDashboard::class, ['revision' => 2, 'sections' => Dashboard::DEFAULT]],
        ];

        foreach ($allowed as [$tool, $arguments]) {
            NarviServer::tool($tool, $arguments)->assertOk();
        }

        $writes = array_column(array_filter(NarviServer::catalogue(), fn (array $tool): bool => $tool['writes']), 'name');
        $this->assertEqualsCanonicalizing($writes, array_values(array_unique(array_map(fn (array $call): string => (new $call[0])->name(), [...$refused, ...$allowed]))));
    }

    public function test_only_a_person_changes_who_publishes(): void
    {
        NarviServer::tool(GetSite::class)->assertStructuredContentPaths(['person_publishes' => false]);
        NarviServer::tool(SaveSite::class, ['revision' => 0, 'person_publishes' => true])->assertHasErrors();

        $this->actingAs(User::factory()->admin()->create());
        $save = fn (int $revision, array $values) => $this->putJson(route('admin.site.update'), ['name' => 'Oak', 'language' => 'en', 'revision' => $revision, ...$values])->assertRedirect()->assertSessionHasNoErrors();
        $save(0, ['person_publishes' => true]);
        $save(1, ['name' => 'Elm']);

        // Bringing back what was there before does not turn it off without saying so.
        $this->post(route('admin.site.restore', 0), ['revision' => 2])->assertSessionHasNoErrors();
        $this->assertTrue(Site::current()->person_publishes);
        $this->assertSame(config('app.name'), Site::current()->name);

        // A person goes on as before.
        $page = Page::factory()->draft()->create();
        $this->put(route('admin.pages.publish', $page), ['revision' => 1])->assertSessionHasNoErrors();
        $this->assertNotNull($page->refresh()->published_at);

        $save(3, ['person_publishes' => false]);
        $this->assertFalse(Site::current()->person_publishes);
    }

    public function test_an_agent_proposes_a_change_and_a_person_accepts_it(): void
    {
        Site::current()->save(['person_publishes' => true]);
        $page = Page::factory()->create(['path' => '/about', 'title' => 'About', 'blocks' => [
            self::block('hero', 'core/section', [], [self::block('title', 'core/heading', ['text' => 'Old title', 'level' => 1]), self::block('link', 'core/button', ['label' => 'Call', 'href' => '/contact'])]),
        ]]);
        $token = ($person = User::factory()->create(['name' => 'Ada']))->createToken('Agent', ['read', 'write'])->plainTextToken;
        $arguments = ['id' => $page->id, 'revision' => 1, 'path' => '/about-us', 'title' => 'About us', 'keep_redirect' => true, 'propose' => true, 'blocks' => [
            self::block('hero', 'core/section', [], [self::block('link', 'core/button', ['label' => 'Call', 'href' => 'https://example.net']), self::block('title', 'core/heading', ['text' => 'New title', 'level' => 1])]),
            self::block('more', 'core/heading', ['text' => 'More </script><b>', 'level' => 2]),
        ]];
        $call = fn (array $arguments) => $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'save_page', 'arguments' => $arguments]], ['Authorization' => "Bearer $token"]);

        $call([...$arguments, 'dry_run' => true])->assertJsonPath('result.structuredContent.action', 'propose');
        $this->assertDatabaseEmpty('proposals');
        $review = "/admin/pages/$page->id/proposal";
        $call($arguments)->assertJsonPath('result.structuredContent.ok', true)
            ->assertJsonPath('result.structuredContent.wrapped', ['section-more'])
            ->assertJsonPath('result.structuredContent.page.revision', 1)
            ->assertJsonPath('result.structuredContent.review_url', Site::url($review));

        // Nothing changed for visitors, or in the history.
        // The call over HTTP left the guard of the tokens as the default one.
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->get('/about')->assertOk()->assertSee('Old title')->assertDontSee('New title');
        $this->get('/about-us')->assertNotFound();
        $this->get($review)->assertRedirect(route('login'));
        $this->get("$review/preview")->assertRedirect(route('login'));
        $this->assertDatabaseMissing('revisions', ['page_id' => $page->id]);
        $this->assertSame(1, $page->refresh()->revision);
        NarviServer::tool(GetPage::class, ['id' => $page->id])->assertStructuredContentPaths(['title' => 'About', 'proposal.title' => 'About us', 'proposal.outdated' => false]);

        $this->actingAs($person);
        $this->get('/admin')->assertInertia(fn (Assert $inertia) => $inertia->where('proposals', [['id' => $page->id, 'title' => 'About']])->where('counts.proposals', 1));
        Page::factory()->create(['path' => '/']);
        // First, whatever its path.
        $this->get('/admin/pages')->assertInertia(fn (Assert $inertia) => $inertia
            ->where('pages.data.0.proposed', true)
            ->where('pages.data.1.path', '/')
            ->where('proposed', [['id' => $page->id, 'title' => 'About']])
            ->where('counts.check', 1));
        $this->get(route('admin.pages.edit', $page))->assertInertia(fn (Assert $inertia) => $inertia->where('page.proposed', true));
        $this->get("$review/preview")->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->assertInertia(fn (Assert $inertia) => $inertia
            ->component('site/page')->where('blocks.0.children.1.props.text', 'New title'));
        $this->get($review)->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->component('admin/pages/proposal')
            ->where('proposal.token', 'Agent')->where('proposal.user', 'Ada')->where('proposal.outdated', false)
            ->where('changes', [
                'fields' => [
                    ['name' => 'path', 'from' => '/about', 'to' => '/about-us'],
                    ['name' => 'title', 'from' => 'About', 'to' => 'About us'],
                ],
                'blocks' => [
                    ['id' => 'link', 'type' => 'core/button', 'change' => 'changed', 'props' => [['name' => 'href', 'from' => '/contact', 'to' => 'https://example.net']]],
                    ['id' => 'title', 'type' => 'core/heading', 'change' => 'changed', 'props' => [['name' => 'text', 'from' => 'Old title', 'to' => 'New title']]],
                    ['id' => 'section-more', 'type' => 'core/section', 'change' => 'added', 'props' => []],
                    ['id' => 'more', 'type' => 'core/heading', 'change' => 'added', 'props' => [['name' => 'text', 'from' => null, 'to' => 'More </script><b>'], ['name' => 'level', 'from' => null, 'to' => '2']]],
                ],
                'moved' => true,
            ])
            // For the names of the blocks and their places.
            ->where('catalogue', fn ($catalogue): bool => $catalogue->pluck('title', 'type')->get('core/heading') === 'Heading')
            ->where('blocks.now.0.children.0.id', 'title')
            ->where('blocks.proposed.0.children.0.id', 'link'));

        $this->post(route('admin.pages.proposal.accept', [$page, Proposal::query()->sole()]))->assertSessionHasNoErrors()->assertRedirect(route('admin.pages.edit', $page));

        $this->assertSame(['/about-us', 'About us', 2], [$page->refresh()->path, $page->title, $page->revision]);
        $this->assertDatabaseEmpty('proposals');
        $this->assertDatabaseHas('revisions', ['page_id' => $page->id, 'revision' => 1, 'summary' => 'accepted a proposed version of "Agent"', 'user_id' => $person->id]);
        $this->get('/about')->assertRedirect('/about-us');
        $this->get('/about-us')->assertOk()->assertSee('New title');
    }

    public function test_a_person_accepts_only_what_they_read_and_what_still_fits(): void
    {
        $page = Page::factory()->create();
        $propose = fn (string $title, array $others = []) => NarviServer::tool(SavePage::class, ['id' => $page->id, 'revision' => $page->refresh()->revision, 'path' => $page->path, 'title' => $title, 'blocks' => [], 'propose' => true, ...$others]);
        $accept = fn (int $proposal) => $this->post(route('admin.pages.proposal.accept', [$page, $proposal]));
        $this->actingAs(User::factory()->create());
        $this->get(route('admin.pages.proposal.show', $page))->assertNotFound();

        // It is public as soon as somebody accepts it, so it is checked like a public page.
        $propose('Broken', ['blocks' => [self::block('x', 'core/heading', [])]])->assertHasErrors();
        $propose('Old', ['revision' => 7])->assertHasErrors();
        $this->assertDatabaseEmpty('proposals');

        // A newer one takes the place of the one on screen.
        $propose('First')->assertOk();
        $first = Proposal::query()->sole()->id;
        $propose('Second')->assertOk();
        $accept($first)->assertSessionHasErrors('proposal');
        $this->delete(route('admin.pages.proposal.refuse', [$page, $first]))->assertSessionHasErrors('proposal');
        $second = Proposal::query()->sole()->id;

        // Somebody changed the page: to accept would undo it.
        $page->update(['title' => 'By hand']);
        $this->get(route('admin.pages.proposal.show', $page))->assertInertia(fn (Assert $inertia) => $inertia->where('proposal.outdated', true));
        $accept($second)->assertSessionHasErrors('revision');
        $this->assertSame('By hand', $page->refresh()->title);

        $this->delete(route('admin.pages.proposal.refuse', [$page, $second]))->assertSessionHasNoErrors();
        $this->assertDatabaseEmpty('proposals');

        // Its path was taken while it waited.
        $propose('Moved', ['path' => '/free'])->assertOk();
        Page::factory()->create(['path' => '/free']);
        $accept(Proposal::query()->sole()->id)->assertSessionHasErrors('path');

        // Nobody sees a draft, so there is nothing to propose.
        $page->refresh()->update(['published_at' => null]);
        $propose('Draft')->assertHasErrors()->assertStructuredContentPath('violations.0.path', '/propose');

        $page->delete();
        $page->forceDelete();
        $this->assertDatabaseEmpty('proposals');
    }

    public function test_a_proposal_does_not_break_the_page_that_stays_public(): void
    {
        $this->install('site/title');
        $page = Page::factory()->create(['path' => '/about', 'blocks' => [self::block('a', 'site/title', ['text' => 'Now'])]]);
        $arguments = ['id' => $page->id, 'revision' => 1, 'path' => '/about', 'title' => 'New', 'blocks' => [self::block('a', 'site/title', ['label' => 'Later'])], 'composites' => [(object) [...(array) self::renamed('site/title'), 'replace' => true]]];

        NarviServer::tool(SavePage::class, [...$arguments, 'propose' => true])->assertHasErrors()->assertSee('The page /about would no longer be valid');
        $this->assertDatabaseEmpty('proposals');
        $this->get('/about')->assertSee('Now');

        // An update replaces the blocks of the page, and leaves behind the version that waits.
        NarviServer::tool(SavePage::class, ['id' => $page->id, 'revision' => 1, 'path' => '/about', 'title' => 'New', 'blocks' => [self::block('a', 'site/title', ['text' => 'Soon'])], 'propose' => true])->assertOk();
        NarviServer::tool(SavePage::class, $arguments)->assertOk();
        $this->assertSame('Later', $page->refresh()->blocks[0]->children[0]->props->label);
    }

    public function test_the_blocks_of_a_proposed_version_stay_as_the_person_read_them(): void
    {
        $page = Page::factory()->create(['path' => '/about']);
        $blocks = [self::block('a', 'site/outer', ['text' => 'New'])];
        $propose = fn (array $composites) => NarviServer::tool(SavePage::class, ['id' => $page->id, 'revision' => 1, 'path' => '/about', 'title' => 'New', 'blocks' => $blocks, 'composites' => $composites, 'propose' => true]);
        $propose([self::sent('site/title'), self::sent('site/outer', 'site/title')])->assertOk();

        // With the setting off too: what the version needs is not taken away.
        NarviServer::tool(RemoveBlock::class, ['type' => 'site/outer'])->assertHasErrors()->assertSee('The proposed version of page /about uses this block');
        NarviServer::tool(InstallBlock::class, (array) self::renamed('site/outer'))->assertHasErrors()->assertSee('The proposed version of page /about would no longer be valid');

        Site::current()->save(['person_publishes' => true]);
        $swapped = self::sent('site/title', replace: true);
        $swapped->block->title = 'Swapped';
        $before = $this->installedFiles();
        NarviServer::tool(InstallBlock::class, ['block' => $swapped->block, 'fixtures' => $swapped->fixtures])->assertHasErrors()->assertStructuredContentPath('violations.0.rule', 'person');
        NarviServer::tool(SavePage::class, ['path' => '/new', 'title' => 'New', 'blocks' => [], 'composites' => [$swapped]])->assertHasErrors()->assertStructuredContentPath('violations.0.rule', 'person');
        $this->assertSame($before, $this->installedFiles());

        // A newer version of the same page may bring other blocks: the person has to read it again.
        $read = Proposal::query()->sole()->id;
        $propose([$swapped])->assertOk();
        $this->assertNotSame($read, Proposal::query()->sole()->id);

        // One that nobody can accept any more holds nothing back.
        $page->refresh()->update(['title' => 'By hand']);
        NarviServer::tool(RemoveBlock::class, ['type' => 'site/outer'])->assertOk();
    }

    public function test_an_image_of_a_proposed_version_is_not_deleted(): void
    {
        $image = Media::query()->create(['path' => 'media/new.jpg', 'name' => 'new.jpg', 'mime_type' => 'image/jpeg', 'size' => 1, 'width' => 10, 'height' => 10]);
        $page = Page::factory()->create();
        NarviServer::tool(SavePage::class, ['id' => $page->id, 'revision' => 1, 'path' => $page->path, 'title' => 'New', 'blocks' => [], 'share_image' => $image->src(), 'propose' => true])->assertOk();

        $this->actingAs(User::factory()->create())->delete(route('admin.media.destroy', $image))->assertSessionHasErrors('usages/0');
    }

    /**
     * @return array<string, mixed>
     */
    private function state(): array
    {
        return ['pages' => Page::withTrashed()->orderBy('id')->get()->toArray(), 'redirects' => Redirect::query()->get()->toArray(), 'site' => Site::current(), 'proposals' => Proposal::query()->count()];
    }

    private function install(string $type, string $tree = 'core/heading'): void
    {
        NarviServer::tool(InstallBlock::class, (array) self::sent($type, $tree))->assertOk();
    }

    private static function sent(string $type, string $tree = 'core/heading', ?bool $replace = null): stdClass
    {
        $files = self::composite($type, ['tree' => self::tree($tree, ['text' => ['$bind' => 'text'], ...$tree === 'core/heading' ? ['level' => 1] : []])]);

        return (object) ['block' => json_decode($files['block.json']), 'fixtures' => json_decode($files['fixtures.json']), ...$replace === null ? [] : ['replace' => $replace]];
    }

    /**
     * As sent(), with a prop that no instance of today has.
     */
    private static function renamed(string $type): stdClass
    {
        $files = self::composite($type, [
            'props' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['label'], 'properties' => ['label' => ['type' => 'string', 'description' => 'The title.']]],
            'tree' => self::tree('core/heading', ['text' => ['$bind' => 'label'], 'level' => 1]),
        ], [['name' => 'default', 'props' => ['label' => 'Hello']]]);

        return (object) ['block' => json_decode($files['block.json']), 'fixtures' => json_decode($files['fixtures.json'])];
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  list<stdClass>  $children
     */
    private static function block(string $id, string $type, array $props, array $children = []): stdClass
    {
        return (object) ['id' => $id, 'type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => $children];
    }
}
