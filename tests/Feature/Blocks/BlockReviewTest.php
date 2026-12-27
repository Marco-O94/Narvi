<?php

namespace Tests\Feature\Blocks;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\GetBlock;
use App\Mcp\Tools\GetSite;
use App\Mcp\Tools\InstallBlock;
use App\Mcp\Tools\ListBlocks;
use App\Mcp\Tools\PublishPage;
use App\Mcp\Tools\RemoveBlock;
use App\Mcp\Tools\RestoreDeletedPage;
use App\Mcp\Tools\RestorePageRevision;
use App\Mcp\Tools\RestoreSiteRevision;
use App\Mcp\Tools\SavePage;
use App\Mcp\Tools\SaveSite;
use App\Mcp\Tools\TranslatePage;
use App\Mcp\Tools\ValidatePage;
use App\Models\BlockReview;
use App\Models\Page;
use App\Models\Proposal;
use App\Models\User;
use App\PageWarnings;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockPackage;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\InstallsBlocks;
use Tests\TestCase;

class BlockReviewTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    private const string TYPE = 'site/growth-ring';

    public function test_only_an_administrator_who_typed_the_password_approves(): void
    {
        $this->install();
        $hash = $this->block()->hash;
        $approve = route('admin.blocks.approve', ['site', 'growth-ring', $hash]);
        $refuse = route('admin.blocks.refuse', ['site', 'growth-ring', $hash]);
        $example = route('admin.blocks.example', ['site', 'growth-ring']);

        $this->post($approve)->assertRedirect(route('login'));
        $this->delete($refuse)->assertRedirect(route('login'));
        $this->get($example)->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);
        $this->post($approve)->assertForbidden();
        $this->delete($refuse)->assertForbidden();
        $this->get($example)->assertForbidden();

        $this->flushSession();
        $this->actingAs($admin = User::factory()->admin()->create());
        $this->post($approve)->assertRedirect(route('password.confirm'));
        $this->assertSame('waiting', $this->block()->review);

        $this->withSession(['auth.password_confirmed_at' => time()]);
        // Not the content that is there now.
        $this->post(route('admin.blocks.approve', ['site', 'growth-ring', 'other']))->assertSessionHasErrors('hash');
        $this->assertSame('waiting', $this->block()->review);

        $this->post($approve)->assertRedirect(route('admin.blocks.show', ['site', 'growth-ring']))->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->block()->review);
        $this->assertSame($admin->id, BlockReview::sole()->reviewer_id);

        // To take it away needs no password.
        $this->flushSession();
        $this->actingAs($admin)->delete($refuse)->assertSessionHasNoErrors();
        $this->assertSame('refused', $this->block()->review);

        $this->withSession(['auth.password_confirmed_at' => time()])->post(route('admin.blocks.approve', ['core', 'heading', 'x']))->assertNotFound();
    }

    public function test_a_block_that_was_replaced_while_the_password_was_typed_is_not_up_for_approval(): void
    {
        $this->install();
        $seen = $this->block()->hash;
        $unlock = route('admin.blocks.unlock', ['site', 'growth-ring', 'approve' => $seen]);
        $this->actingAs(User::factory()->admin()->create())->get($unlock)->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => time()]);

        $this->get($unlock)->assertRedirect(route('admin.blocks.show', ['site', 'growth-ring']))->assertInertiaFlash('unlocked', 'approve');
        $this->get(route('admin.blocks.show', ['site', 'growth-ring']))->assertOk();

        $this->install(['title' => 'Another ring']);
        $this->get($unlock)->assertRedirect(route('admin.blocks.show', ['site', 'growth-ring']))->assertInertiaFlashMissing('unlocked')->assertInertiaFlash('toast.type', 'warning');
    }

    #[TestWith([null])]
    #[TestWith(['refused'])]
    #[TestWith(['approved'])]
    public function test_visitors_find_nothing_of_a_block_until_it_is_approved(?string $answer): void
    {
        $this->install();
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/outer' => self::composite('site/outer', ['tree' => [
            'type' => 'core/section', 'version' => 1, 'props' => (object) [], 'children' => [
                ['type' => 'core/heading', 'version' => 1, 'props' => ['text' => ['$bind' => 'text'], 'level' => 2], 'children' => []],
                ['type' => self::TYPE, 'version' => 1, 'props' => ['label' => 'Fixed words'], 'children' => []],
            ],
        ]])]));
        $ring = self::pageBlock(self::TYPE, ['label' => 'Secret words']);
        $outer = self::pageBlock('site/outer', ['text' => 'Shown']);
        $outer->id = 'b';
        Page::factory()->published()->create(['path' => '/ring', 'title' => 'Ring', 'blocks' => [$ring, $outer]]);
        Site::current()->save(['header' => [$ring]]);

        if ($answer !== null) {
            BlockReview::answer($this->block(), $answer);
        }

        if ($answer === 'approved') {
            $this->withoutVite()->get('/ring')->assertSee('Secret words')->assertSee('Fixed words')
                ->assertInertia(fn (Assert $page) => $page->has('blocks', 2)->where('blocks.0.drawing.nodes.0.tag', 'figure')->where('header.0.props.label', 'Secret words'));
            $this->get('/ring.md')->assertSee('Secret words');

            return;
        }

        foreach (['/ring', '/ring.md', '/sitemap.xml', '/llms.txt'] as $path) {
            $this->withoutVite()->get($path)->assertOk()
                ->assertDontSee('Secret words')->assertDontSee('Fixed words')->assertDontSee('growth-ring')->assertDontSee('@scope');
        }

        $this->get('/ring')->assertSee('Shown')->assertInertia(fn (Assert $page) => $page->has('blocks', 1)->where('header', []));
    }

    public function test_an_approval_is_for_one_content_and_goes_with_it(): void
    {
        $this->install();
        BlockReview::answer($this->block(), 'approved');

        $this->install();
        $this->assertSame('approved', $this->block()->review, 'The same content was sent again.');

        $this->install(['title' => 'Another ring']);
        $this->assertSame('waiting', $this->block()->review);
        $this->assertNull(BlockReview::sole()->reviewer_id);

        // Also what was approved before.
        $this->install();
        $this->assertSame('waiting', $this->block()->review);

        BlockReview::answer($this->block(), 'approved');
        $this->app->make(Installer::class)->remove(self::TYPE);
        $this->assertDatabaseEmpty('block_reviews');
        $this->install();
        $this->assertSame('waiting', $this->block()->review);

        // And what somebody writes on the disk, past the Installer.
        BlockReview::answer($this->block(), 'approved');
        File::put("$this->installed/".self::TYPE.'/fixtures.json', '[{"name": "default", "props": {"label": "Other"}}]');
        $this->app->forgetInstance(BlockRegistry::class);
        $this->assertSame('waiting', $this->block()->review);
    }

    public function test_a_block_of_the_repository_and_a_composite_need_no_approval(): void
    {
        $shipped = BlockRegistry::fromDirectory(base_path('tests/fixtures/markup'), Log::getLogger());
        $this->assertNull($shipped->blocks[self::TYPE]->review);
        $this->assertObjectHasProperty('drawing', $shipped->expand(self::pageBlock(self::TYPE, ['label' => 'A'])));

        $this->app->make(Installer::class)->install(['site/title' => self::composite('site/title')]);
        $this->assertNull($this->block('site/title')->review);
        $this->assertDatabaseEmpty('block_reviews');
    }

    public function test_a_site_takes_no_markup_from_an_agent_unless_an_administrator_allows_it(): void
    {
        $sent = self::sent();
        $page = ['path' => '/ring', 'title' => 'Ring', 'blocks' => [self::pageBlock(self::TYPE, ['label' => 'A'])]];

        NarviServer::tool(GetSite::class)->assertStructuredContentPath('agents_send_markup', false);

        foreach ([[InstallBlock::class, (array) $sent, '/block/kind'], [SavePage::class, [...$page, 'composites' => [$sent]], '/composites/0/block/kind'], [ValidatePage::class, ['blocks' => $page['blocks'], 'composites' => [$sent]], '/composites/0/block/kind']] as [$tool, $arguments, $path]) {
            NarviServer::tool($tool, $arguments)->assertHasErrors()->assertStructuredContentPaths(['violations.0.rule' => 'not_allowed', 'violations.0.path' => $path]);
        }

        $this->assertSame([], $this->installedFiles());
        $this->assertDatabaseEmpty('pages');

        Site::current()->save(['agents_send_markup' => true]);

        NarviServer::tool(SavePage::class, [...$page, 'composites' => [$sent]])->assertOk()
            ->assertStructuredContentPaths(['publishable' => true, 'warnings.0.rule' => 'approval', 'warnings.0.path' => '/0']);
        NarviServer::tool(PublishPage::class, ['id' => Page::sole()->id, 'revision' => 1, 'published' => true])->assertOk()
            ->assertStructuredContentPath('warnings.0.rule', 'approval');
        $this->assertTrue(BlockReview::sole()->is_local);
        $this->assertSame('waiting', $this->block()->review);
    }

    public function test_no_tool_answers_for_an_administrator_or_changes_the_setting(): void
    {
        NarviServer::tool(SaveSite::class, ['revision' => 0, 'agents_send_markup' => true])->assertHasErrors()->assertStructuredContentPath('violations.0.rule', 'person');
        $this->assertStringNotContainsString('agents_send_markup', (string) json_encode(new SaveSite()->toArray()['inputSchema']));
        $this->assertFalse(Site::current()->agents_send_markup);

        $this->actingAs(User::factory()->admin()->create());
        $save = fn (int $revision, bool $allowed) => $this->putJson(route('admin.site.update'), ['name' => 'Oak', 'language' => 'en', 'revision' => $revision, 'agents_send_markup' => $allowed])->assertSessionHasNoErrors();
        $save(0, true);
        $this->assertTrue(Site::current()->agents_send_markup);
        $save(1, false);
        // The state that comes back had it on.
        NarviServer::tool(RestoreSiteRevision::class, ['restore' => 1, 'revision' => 2])->assertOk();
        $this->assertFalse(Site::current()->agents_send_markup);
        $save(Site::current()->revision, true);

        $this->install();
        BlockReview::answer($this->block(), 'refused');
        NarviServer::tool(InstallBlock::class, (array) self::sent())->assertOk()->assertStructuredContentPaths(['review' => 'refused', 'warnings.0.rule' => 'approval']);
        NarviServer::tool(ListBlocks::class)->assertStructuredContentPath('blocks.'.array_search(self::TYPE, array_keys($this->app->make(BlockRegistry::class)->blocks), true).'.review', 'refused');
        NarviServer::tool(GetBlock::class, ['type' => self::TYPE])->assertStructuredContentPath('review', 'refused');

        // Whatever a tool writes, what comes back waits at most.
        NarviServer::tool(RemoveBlock::class, ['type' => self::TYPE])->assertOk();
        NarviServer::tool(InstallBlock::class, (array) self::sent())->assertOk()->assertStructuredContentPaths(['review' => 'waiting', 'review_url' => Site::url('/admin/blocks/site/growth-ring')]);
        $this->assertSame('waiting', $this->block()->review);
    }

    public function test_who_replaces_a_block_that_visitors_see_reads_that_they_lose_it(): void
    {
        Site::current()->save(['agents_send_markup' => true]);
        $this->install();
        BlockReview::answer($this->block(), 'approved');
        Page::factory()->published()->create(['path' => '/ring', 'blocks' => [self::pageBlock(self::TYPE, ['label' => 'A'])]]);

        NarviServer::tool(InstallBlock::class, [...(array) self::sent(['title' => 'New']), 'dry_run' => true])->assertOk()
            ->assertStructuredContentPath('warnings.1.message', fn (string $message): bool => str_contains($message, 'under another type'));
        $this->assertSame('approved', $this->block()->review);

        // Where a person publishes the call is refused, as any other that changes a public page.
        Site::current()->save(['person_publishes' => true]);
        NarviServer::tool(InstallBlock::class, (array) self::sent(['title' => 'New']))->assertHasErrors()->assertStructuredContentPath('violations.0.rule', 'person');
    }

    public function test_a_composite_sent_with_a_page_says_too_that_visitors_lose_a_block(): void
    {
        Site::current()->save(['agents_send_markup' => true]);
        $this->install();
        BlockReview::answer($this->block(), 'approved');
        $blocks = [self::pageBlock(self::TYPE, ['label' => 'A'])];
        Page::factory()->published()->create(['path' => '/ring', 'blocks' => $blocks]);
        $composites = [(object) [...(array) self::sent(['title' => 'New']), 'replace' => true]];
        $says = fn (array $warnings): bool => array_any($warnings, fn (array $warning): bool => $warning['file'] === self::TYPE.'/block.json' && $warning['rule'] === 'approval' && str_contains($warning['message'], 'under another type'));

        NarviServer::tool(ValidatePage::class, ['blocks' => $blocks, 'composites' => $composites])->assertOk()->assertStructuredContentPath('warnings', $says);
        NarviServer::tool(SavePage::class, ['path' => '/other', 'title' => 'Other', 'blocks' => $blocks, 'composites' => $composites])->assertOk()->assertStructuredContentPath('warnings', $says);
        $this->assertSame('waiting', $this->block()->review);
    }

    public function test_every_way_to_bring_a_waiting_block_back_says_so(): void
    {
        $this->install();
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/outer' => self::composite('site/outer', ['tree' => [
            'type' => 'core/section', 'version' => 1, 'props' => (object) [], 'children' => [
                ['type' => 'core/heading', 'version' => 1, 'props' => ['text' => ['$bind' => 'text'], 'level' => 2], 'children' => []],
                ['type' => self::TYPE, 'version' => 1, 'props' => ['label' => 'Fixed words'], 'children' => []],
            ],
        ]])]));
        $outer = [self::pageBlock('site/outer', ['text' => 'Shown'])];
        $waits = fn (string $file): array => ['warnings.0.file' => $file, 'warnings.0.rule' => 'approval', 'warnings.0.found' => self::TYPE];

        NarviServer::tool(SaveSite::class, ['revision' => 0, 'header' => $outer])->assertOk()->assertStructuredContentPaths($waits('header'));
        NarviServer::tool(SaveSite::class, ['revision' => 1, 'header' => []])->assertOk()->assertStructuredContentPath('warnings', []);
        NarviServer::tool(RestoreSiteRevision::class, ['restore' => 1, 'revision' => 2])->assertOk()->assertStructuredContentPaths($waits('header'));

        $page = Page::factory()->create(['path' => '/ring', 'blocks' => $outer]);
        $page->update(['blocks' => [self::pageBlock('core/heading', ['text' => 'A', 'level' => 1])]]);
        NarviServer::tool(RestorePageRevision::class, ['id' => $page->id, 'restore' => 1, 'revision' => 2])->assertOk()->assertStructuredContentPaths($waits('page'));
        $page->refresh()->delete();
        NarviServer::tool(RestoreDeletedPage::class, ['id' => $page->id, 'revision' => $page->revision])->assertOk()->assertStructuredContentPaths($waits('page'));

        // What nobody sees has no other mistake: only that it waits.
        $registry = $this->app->make(BlockRegistry::class);
        $this->assertSame([], PageWarnings::read([self::pageBlock(self::TYPE, ['label' => 'A'])], $registry)['types']);
        $this->assertSame([self::TYPE], PageWarnings::read([self::pageBlock(self::TYPE, ['label' => 'A'])], $registry->revealed())['types']);
    }

    public function test_the_panel_tells_a_person_what_waits(): void
    {
        $this->install();
        $this->actingAs($admin = User::factory()->admin()->create());
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('waiting.blocks', 1)->where('administration.waitingBlocks', 1));
        $this->actingAs(User::factory()->create())->get('/admin')->assertInertia(fn (Assert $page) => $page->where('waiting.blocks', 0)->where('administration', null));

        $page = Page::factory()->published()->create(['path' => '/ring', 'blocks' => [self::pageBlock('core/heading', ['text' => 'A', 'level' => 1])]]);
        $page->fill(['blocks' => [self::pageBlock(self::TYPE, ['label' => 'A'])]]);
        Proposal::leave($page, false);
        $this->get(route('admin.pages.proposal.show', $page))->assertInertia(fn (Assert $inertia) => $inertia->has('held', 1)->where('held.0.type', self::TYPE)->has('held.0.message'));
        $this->post(route('admin.pages.proposal.accept', [$page, Proposal::sole()]))->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.type', 'warning')->assertInertiaFlash('toast.message', "Visitors now see the new version of $page->title. Visitors see nothing in the place of site/growth-ring until an administrator approves it.");

        $draft = Page::factory()->draft()->create(['path' => '/draft', 'blocks' => $page->blocks]);
        $this->post(route('admin.pages.publish', $draft), ['revision' => 1])->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'warning');

        $this->actingAs($admin);
        BlockReview::answer($this->block(), 'refused');
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('waiting.blocks', 0)->where('administration.waitingBlocks', 0));
    }

    public function test_the_texts_of_a_block_that_waits_are_translated_too(): void
    {
        $this->install();
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
        $page = Page::factory()->create(['path' => '/ring', 'blocks' => [self::pageBlock(self::TYPE, ['label' => 'Forty years'])]]);

        NarviServer::tool(TranslatePage::class, ['id' => $page->id, 'language' => 'it', 'texts' => (object) ['Forty years' => 'Quarant\'anni']])->assertOk()
            ->assertStructuredContentPaths(['untranslated' => [], 'warnings.0.rule' => 'approval']);
        $this->assertSame('Quarant\'anni', Page::query()->where('language', 'it')->sole()->blocks[0]->props->label);
    }

    public function test_an_administrator_uploads_a_markup_block_and_looks_at_it_before_the_answer(): void
    {
        $this->actingAs($admin = User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => time()]);
        $path = dirname($this->installed).'/package.zip';
        BlockPackage::write($path, [$this->definition()]);

        $this->post(route('admin.blocks.store'), ['package' => new UploadedFile($path, 'blocks.zip', test: true)])->assertSessionHasNoErrors();
        $this->assertSame([$admin->id, false, 'waiting'], [BlockReview::sole()->user_id, BlockReview::sole()->is_local, $this->block()->review]);

        $this->get(route('admin.blocks.index'))->assertInertia(fn (Assert $page) => $page
            ->where('blocks', fn ($blocks): bool => collect($blocks)->firstWhere('type', self::TYPE)['review'] === 'waiting' && collect($blocks)->firstWhere('type', self::TYPE)['fixtures'][0]['tree'] === null));
        $this->get(route('admin.blocks.show', ['site', 'growth-ring']))->assertInertia(fn (Assert $page) => $page
            ->where('block.review.state', 'waiting')->where('block.review.user', $admin->name)->where('block.review.hash', $this->block()->hash)
            ->where('block.fixtures.0.tree', null)->has('block.written.markup')->has('block.written.style'));

        // The frame shows a page of the public site, and changes nothing for the others.
        $this->withoutVite()->get(route('admin.blocks.example', ['site', 'growth-ring', 'example' => 'default']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('site/page')->where('header', [])
                ->where('blocks.0.children.0.props.label', 'Ten years of growth')->where('blocks.0.children.0.drawing.nodes.0.tag', 'figure'));
        $this->assertSame('waiting', $this->block()->review);

        // It has the session of the administrator, so no script but those of the build runs in it.
        $frame = $this->get(route('admin.blocks.example', ['site', 'growth-ring']))->assertOk();
        $policy = (string) $frame->headers->get('Content-Security-Policy');
        $this->assertSame(1, preg_match("~^script-src 'nonce-(\w{40})' 'strict-dynamic'; connect-src 'none'; img-src 'self' data:;~", $policy, $nonce), $policy);
        preg_match_all('~<script(?![^>]*type="application/)([^>]*)>~', (string) $frame->getContent(), $scripts);
        $this->assertNotSame([], $scripts[1]);

        foreach ($scripts[1] as $attributes) {
            $this->assertStringContainsString("nonce=\"$nonce[1]\"", $attributes);
        }

        // The builder offers only what visitors would see.
        $catalogue = fn (): array => array_column($this->app->make(BlockRegistry::class)->catalogue(), 'type');
        $this->assertNotContains(self::TYPE, $catalogue());
        BlockReview::answer($this->block(), 'approved');
        $this->assertContains(self::TYPE, $catalogue());
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function install(array $manifest = []): void
    {
        $this->assertSame([], $this->app->make(Installer::class)->install([self::TYPE => self::markup($manifest)]));
    }

    private function block(string $type = self::TYPE): BlockDefinition
    {
        return $this->app->make(BlockRegistry::class)->blocks[$type];
    }

    private function definition(): BlockDefinition
    {
        return BlockRegistry::fromDirectory(base_path('tests/fixtures/markup'), Log::getLogger())->blocks[self::TYPE];
    }

    /**
     * The block as an agent sends it.
     *
     * @param  array<string, mixed>  $manifest
     */
    private static function sent(array $manifest = []): object
    {
        $files = self::markup($manifest);

        return (object) ['block' => json_decode($files['block.json']), 'fixtures' => json_decode($files['fixtures.json'])];
    }
}
