<?php

namespace Tests\Feature\Blocks;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\GetBlock;
use App\Mcp\Tools\GetSite;
use App\Mcp\Tools\InstallBlock;
use App\Mcp\Tools\RemoveBlock;
use App\Mcp\Tools\RestoreSiteRevision;
use App\Mcp\Tools\SaveSite;
use App\Mcp\Tools\SubmitBlock;
use App\Mcp\Tools\ValidatePage;
use App\Models\BlockReview;
use App\Models\BlockVersion;
use App\Models\Page;
use App\Models\User;
use App\PageWarnings;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Blocks\Violation;
use Symfony\Component\HttpFoundation\Response;
use Tests\InstallsBlocks;
use Tests\TestCase;
use ZipArchive;

/**
 * What a site does with a block with code: who may send it, who approves it and with what, and what visitors get.
 */
class CodeReviewTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    private const string TYPE = 'site/counter';

    private const string BUILT = 'export const imports = []; // built';

    public function test_only_an_administrator_who_typed_the_password_approves_a_block_that_passed(): void
    {
        $this->install();
        $hash = (string) $this->block()->hash;
        $checks = route('admin.blocks.check', ['site', 'counter', $hash]);
        $approve = route('admin.blocks.approve', ['site', 'counter', $hash]);
        $built = ['built' => self::BUILT];

        $this->put($checks, ['violations' => []])->assertRedirect(route('login'));
        $this->post($approve, $built)->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);
        $this->put($checks, ['violations' => []])->assertForbidden();
        $this->post($approve, $built)->assertForbidden();
        $this->get(route('admin.blocks.show', ['site', 'counter']))->assertInertia(fn (Assert $page) => $page->where('block.code', null));

        $this->flushSession();
        $this->actingAs($admin = User::factory()->admin()->create());
        $this->post($approve, $built)->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => time()]);

        // The checks did not run, and then they did not pass.
        $this->post($approve, $built)->assertSessionHasErrors('checks');
        $this->put($checks, ['violations' => [['file' => 'index.tsx', 'path' => '2:5', 'rule' => 'global', 'message' => 'No fetch.']]])->assertSessionHasNoErrors();
        $this->post($approve, $built)->assertSessionHasErrors('checks');
        NarviServer::tool(GetBlock::class, ['type' => self::TYPE])->assertStructuredContentPaths(['checks' => 'failed', 'violations.0.message' => 'No fetch.', 'review_url' => Site::url('/admin/blocks/site/counter')]);

        $this->put($checks, ['violations' => []])->assertSessionHasNoErrors();
        $this->put(route('admin.blocks.check', ['site', 'counter', 'other']), ['violations' => []])->assertSessionHasErrors('hash');
        $this->post(route('admin.blocks.approve', ['site', 'counter', 'other']), $built)->assertSessionHasErrors('hash');
        $this->post($approve)->assertSessionHasErrors('built');
        $this->post($approve, ['built' => str_repeat('a', BlockVersion::MAX_BUILT + 1)])->assertSessionHasErrors('built');
        $this->assertSame(['waiting', true], [$this->block()->review, $this->block()->isHeld()]);
        $this->assertDatabaseEmpty('block_versions');

        $this->post($approve, $built)->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');
        $this->assertSame(['approved', false], [$this->block()->review, $this->block()->isHeld()]);
        $this->assertSame([$admin->id, self::BUILT], [BlockVersion::sole()->user_id, BlockVersion::sole()->built]);
        $this->assertEquals(self::code(), BlockVersion::sole()->files);
        $this->assertSame(self::BUILT, File::get($this->served($hash)));
    }

    public function test_visitors_get_the_code_only_while_it_is_approved_and_the_site_runs_it(): void
    {
        $this->install();
        $hash = (string) $this->block()->hash;
        $page = $this->page();
        $file = "/storage/blocks/$hash.js";

        $isHeld = function () use ($hash): void {
            foreach (['/count', '/count.md', '/sitemap.xml', '/llms.txt'] as $path) {
                $this->visit($path)->assertOk()->assertDontSee('site/counter')->assertDontSee($hash)->assertDontSee('useState');
            }

            $this->visit('/count')->assertSee('In its place');
            $this->assertFileDoesNotExist($this->served($hash));
        };
        $isShown = fn () => $this->visit('/count')->assertInertia(fn (Assert $inertia) => $inertia->where('blocks.0.children.0.file', $file)->has('blocks.0.children.0.fallback'));

        $isHeld();
        $this->approve();
        $isShown();
        $this->assertFileExists($this->served($hash));

        // The switch, which the panel changes and no tool.
        $this->actingAs(User::factory()->admin()->create());
        $save = fn (bool $runs) => $this->putJson(route('admin.site.update'), ['name' => 'Oak', 'language' => 'en', 'revision' => Site::current()->revision, 'runs_code_blocks' => $runs])->assertSessionHasNoErrors();
        $save(false);
        $isHeld();
        $this->assertSame('approved', $this->block()->review);
        $this->get(route('admin.blocks.show', ['site', 'counter']))->assertInertia(fn (Assert $inertia) => $inertia->where('block.code.stopped', 'switch')->where('block.code.fallback.children.0.props.text', 'Pressed'));
        NarviServer::tool(GetBlock::class, ['type' => self::TYPE])->assertStructuredContentPaths(['review' => 'approved', 'warnings.0.message' => fn (string $message): bool => str_contains($message, 'Run blocks with code')]);

        NarviServer::tool(SaveSite::class, ['revision' => Site::current()->revision, 'runs_code_blocks' => true])->assertHasErrors()->assertStructuredContentPath('violations.0.rule', 'person');
        NarviServer::tool(RestoreSiteRevision::class, ['restore' => 0, 'revision' => 1]);
        $this->assertFalse(Site::current()->runs_code_blocks);
        $isHeld();

        $save(true);
        $isShown();

        // The builder draws what visitors get, and no more than that.
        $inBuilder = fn (?string $file) => $this->get(route('admin.pages.edit', $page))->assertInertia(fn (Assert $inertia) => $inertia
            ->where('catalogue', fn ($catalogue): bool => $catalogue->firstWhere('type', self::TYPE)['file'] === $file));
        $inBuilder($file);
        $save(false);
        $inBuilder(null);
        $save(true);

        BlockReview::answer($this->block(), 'refused');
        $isHeld();
        $inBuilder(null);
    }

    public function test_a_replaced_block_is_held_again_and_an_old_version_comes_back_with_the_password(): void
    {
        $this->install();
        $first = (string) $this->block()->hash;
        $this->page();
        $this->approve();

        $this->install(['title' => 'Another counter']);
        $second = (string) $this->block()->hash;
        $this->assertSame(['waiting', true], [$this->block()->review, $this->block()->isHeld()]);
        $this->assertNull(BlockReview::sole()->violations);
        $this->assertFileDoesNotExist($this->served($first));
        $this->visit('/count')->assertSee('In its place')->assertDontSee($first);

        $this->actingAs($admin = User::factory()->admin()->create());
        $this->get(route('admin.blocks.show', ['site', 'counter']))->assertInertia(fn (Assert $page) => $page
            ->where('block.code.before', self::code())->has('block.code.versions', 1)->where('block.code.versions.0.isCurrent', false)->has('block.code.examples.1.tree'));
        $version = BlockVersion::sole();
        $goBack = route('admin.blocks.go-back', ['site', 'counter', $version->id]);

        $checked = ['checked' => true];
        $this->post($goBack, $checked)->assertRedirect(route('password.confirm'));
        $this->get(route('admin.blocks.unlock', ['site', 'counter', 'version' => $version->id]))->assertRedirect(route('password.confirm'));
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()])->post($goBack, $checked)->assertForbidden();
        $this->assertSame($second, $this->block()->hash);

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
        $this->get(route('admin.blocks.unlock', ['site', 'counter', 'version' => $version->id]))->assertInertiaFlash('unlocked', "version $version->id");
        $this->get(route('admin.blocks.show', ['site', 'counter']))->assertInertia(fn (Assert $page) => $page->missing('version'));
        // The dialog asks for it, to show what would change.
        $ask = fn () => $this->get(route('admin.blocks.show', ['site', 'counter', 'version' => $version->id]), ['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia::getVersion(), 'X-Inertia-Partial-Component' => 'admin/blocks/show', 'X-Inertia-Partial-Data' => 'version'])->assertOk();
        $this->assertEquals(['id' => $version->id, 'files' => self::code()], $ask()->json('props.version'));
        $this->actingAs(User::factory()->create());
        $this->assertNull($ask()->json('props.version'));
        $this->actingAs($admin);
        $this->post(route('admin.blocks.go-back', ['site', 'other', $version->id]), $checked)->assertNotFound();
        // The browser asked the rules of today, and says so.
        $this->post($goBack)->assertSessionHasErrors('checks');
        $this->assertSame($second, $this->block()->hash);
        $this->post($goBack, $checked)->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');
        $this->assertSame([$first, 'approved', false], [$this->block()->hash, $this->block()->review, $this->block()->isHeld()]);
        $this->visit('/count')->assertInertia(fn (Assert $inertia) => $inertia->where('blocks.0.children.0.file', "/storage/blocks/$first.js"));
    }

    public function test_a_version_that_no_longer_fits_the_site_does_not_come_back(): void
    {
        $this->install(['props' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['title'], 'properties' => ['title' => ['type' => 'string', 'role' => 'text', 'maxLength' => 8, 'description' => 'The words.']]]]);
        $this->approve();
        $version = BlockVersion::sole();
        $this->install();
        $hash = $this->block()->hash;
        $this->page();

        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('admin.blocks.go-back', ['site', 'counter', $version->id]), ['checked' => true])->assertSessionHasErrors('violations/0');
        $this->assertSame([$hash, 'waiting'], [$this->block()->hash, $this->block()->review]);
    }

    public function test_the_last_ten_versions_are_kept_and_go_with_the_block(): void
    {
        foreach (range(0, BlockVersion::KEPT) as $number) {
            $this->travel(1)->minutes();
            $this->install(['title' => "Counter $number"]);
            $this->approve();
        }

        $this->assertSame(BlockVersion::KEPT, BlockVersion::query()->count());
        $this->assertStringContainsString('Counter 1"', BlockVersion::query()->oldest('approved_at')->firstOrFail()->files['block.json']);

        $hash = (string) $this->block()->hash;
        $this->app->make(BlockRegistry::class);
        $this->assertSame([], $this->app->make(Installer::class)->remove(self::TYPE));
        $this->assertDatabaseEmpty('block_versions');
        $this->assertFileDoesNotExist($this->served($hash));
    }

    public function test_a_file_that_is_missing_is_written_again(): void
    {
        $this->install();
        $this->approve();
        $hash = (string) $this->block()->hash;
        File::delete($this->served($hash));
        $this->app->forgetInstance(BlockRegistry::class);

        $this->assertFalse($this->block()->isHeld());
        $this->assertSame(self::BUILT, File::get($this->served($hash)));
    }

    public function test_a_version_that_failed_the_checks_does_not_come_back_and_a_block_that_fails_later_is_told(): void
    {
        $this->install();
        $this->approve();
        $hash = (string) $this->block()->hash;
        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => time()]);
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('administration.failingBlocks', 0));

        // Such as after an update with stricter rules. One browser that fails takes nothing from visitors.
        $violation = ['file' => 'index.tsx', 'path' => '2:5', 'rule' => 'global', 'message' => 'No fetch.'];
        $this->put(route('admin.blocks.check', ['site', 'counter', $hash]), ['violations' => [$violation]])->assertSessionHasNoErrors();
        $this->assertFalse($this->block()->isHeld());
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('administration.failingBlocks', 1));

        BlockReview::answer($this->block(), 'refused');
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('administration.failingBlocks', 0));
        $this->post(route('admin.blocks.go-back', ['site', 'counter', BlockVersion::sole()->id]), ['checked' => true])->assertSessionHasErrors('checks');
        $this->assertSame(['refused', [$violation]], [$this->block()->review, BlockReview::sole()->violations]);
    }

    public function test_a_visitor_who_came_just_before_a_refusal_does_not_put_the_file_back(): void
    {
        $this->install();
        $this->approve();
        $file = $this->served((string) $this->block()->hash);
        $this->app->forgetInstance(BlockRegistry::class);
        $isFirst = true;
        BlockReview::retrieved(function () use (&$isFirst, $file): void {
            if ($isFirst) {
                $isFirst = false;
                BlockReview::query()->update(['state' => 'refused']);
                File::delete($file);
            }
        });

        $this->assertTrue($this->block()->isHeld());
        $this->assertFileDoesNotExist($file);
    }

    public function test_a_second_approval_changes_nothing(): void
    {
        $this->install();
        $this->approve();
        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('admin.blocks.approve', ['site', 'counter', $this->block()->hash]), ['built' => 'another'])->assertSessionHasNoErrors();

        $this->assertSame([self::BUILT, self::BUILT], [BlockVersion::sole()->built, File::get($this->served((string) $this->block()->hash))]);
    }

    public function test_files_that_another_process_replaced_are_not_approved(): void
    {
        $this->install();
        $hash = (string) $this->block()->hash;
        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => time()]);
        $this->put(route('admin.blocks.check', ['site', 'counter', $hash]), ['violations' => []]);

        // The registry of this request read the old ones.
        $this->block();
        File::append("$this->installed/".self::TYPE.'/index.tsx', '// more');
        $this->post(route('admin.blocks.approve', ['site', 'counter', $hash]), ['built' => self::BUILT])->assertSessionHasErrors('hash');
        $this->assertDatabaseEmpty('block_versions');
        $this->assertSame('waiting', BlockReview::sole()->state);
    }

    public function test_the_file_of_a_block_that_somebody_deleted_by_hand_goes_away(): void
    {
        $this->install();
        $this->approve();
        $file = $this->served((string) $this->block()->hash);
        BlockReview::withdraw($this->app->make(BlockRegistry::class));
        $this->assertFileExists($file);

        File::deleteDirectory("$this->installed/".self::TYPE);
        $this->app->forgetInstance(BlockRegistry::class);
        BlockReview::withdraw($this->app->make(BlockRegistry::class));
        $this->assertFileDoesNotExist($file);
    }

    public function test_a_file_that_cannot_be_written_is_named_as_the_cause_and_not_the_switch(): void
    {
        $this->install();
        // A file where the directory should be.
        File::ensureDirectoryExists(dirname($this->installed).'/public');
        File::put(dirname($this->installed).'/public/blocks', '');

        $this->answer()->assertSessionHasNoErrors()->assertInertiaFlash('toast.message', 'Approved, but visitors do not see site/counter yet: its file could not be written. The web server needs permission to write in storage/app/public/blocks.');
        $this->get(route('admin.blocks.show', ['site', 'counter']))->assertInertia(fn (Assert $page) => $page->where('block.code.stopped', 'file'));
        NarviServer::tool(GetBlock::class, ['type' => self::TYPE])->assertStructuredContentPath('warnings.0.message', fn (string $message): bool => str_contains($message, 'storage/app/public/blocks') && ! str_contains($message, 'Run blocks with code'));
    }

    public function test_a_press_that_acts_on_a_held_block_is_told(): void
    {
        $this->install();
        $button = self::pageBlock('core/button', ['label' => 'Open', 'action' => (object) ['do' => 'open', 'target' => 'count']]);
        $target = self::pageBlock(self::TYPE, ['title' => 'A']);
        [$button->id, $target->id] = ['button', 'count'];
        $rules = fn (): array => array_map(fn (Violation $warning): string => "$warning->path [$warning->rule]", PageWarnings::for([$button, $target], $this->app->make(BlockRegistry::class)));

        $this->assertSame(['/0/props/action [action]', '/1 [approval]'], $rules());
        $this->approve();
        $this->assertSame([], $rules());
    }

    public function test_a_server_without_node_stores_the_block_and_leaves_the_checks_to_the_browser(): void
    {
        Site::current()->save(['agents_send_code' => true]);
        $path = (string) getenv('PATH');
        putenv('PATH=/nowhere');

        try {
            NarviServer::tool(SubmitBlock::class, self::sent(code: "export default function Counter({ title }: { title: string }) {\n    fetch(title);\n    return <p>{title}</p>;\n}\n"))
                ->assertOk()->assertStructuredContentPaths(['source_checked' => false, 'review' => 'waiting']);
        } finally {
            putenv("PATH=$path");
        }

        NarviServer::tool(GetBlock::class, ['type' => self::TYPE])->assertStructuredContentPath('checks', 'not_run');
        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('admin.blocks.approve', ['site', 'counter', $this->block()->hash]), ['built' => self::BUILT])->assertSessionHasErrors('checks');
        $this->assertTrue($this->block()->isHeld());
    }

    public function test_a_block_that_somebody_put_on_the_disk_can_be_checked_and_approved(): void
    {
        File::ensureDirectoryExists("$this->installed/".self::TYPE);

        foreach (self::code() as $name => $content) {
            File::put("$this->installed/".self::TYPE."/$name", $content);
        }

        $this->app->forgetInstance(BlockRegistry::class);
        $this->assertSame('waiting', $this->block()->review);
        $this->answer()->assertSessionHasNoErrors();
        $this->assertFalse($this->block()->isHeld());
        $this->assertNull(BlockReview::sole()->created_at);
    }

    public function test_an_agent_sends_a_block_only_where_an_administrator_allows_it(): void
    {
        NarviServer::tool(GetSite::class)->assertStructuredContentPaths(['agents_send_code' => false, 'runs_code_blocks' => true]);
        NarviServer::tool(SubmitBlock::class, self::sent())->assertHasErrors()->assertStructuredContentPath('violations.0.rule', 'not_allowed');
        NarviServer::tool(SaveSite::class, ['revision' => 0, 'agents_send_code' => true])->assertHasErrors()->assertStructuredContentPath('violations.0.rule', 'person');
        $this->assertStringNotContainsString('code', (string) json_encode(array_keys(new SaveSite()->toArray()['inputSchema']['properties'])));
        $this->assertSame([], $this->installedFiles());

        Site::current()->save(['agents_send_code' => true]);

        NarviServer::tool(SubmitBlock::class, [...self::sent(), 'dry_run' => true])->assertOk()->assertStructuredContentPaths(['review' => 'waiting', 'source_checked' => true]);
        $this->assertSame([], $this->installedFiles());
        NarviServer::tool(SubmitBlock::class, self::sent())->assertOk()
            ->assertStructuredContentPaths(['review' => 'waiting', 'review_url' => Site::url('/admin/blocks/site/counter'), 'warnings.0.rule' => 'approval']);
        $this->assertTrue($this->block()->isHeld());

        NarviServer::tool(GetBlock::class, ['type' => self::TYPE])->assertStructuredContentPaths(['checks' => 'not_run', 'code' => self::code()['index.tsx'], 'review' => 'waiting']);
        NarviServer::tool(ValidatePage::class, ['blocks' => [self::pageBlock(self::TYPE, ['title' => 'A'])]])->assertOk()
            ->assertStructuredContentPath('warnings.0.message', fn (string $message): bool => str_contains($message, 'visitors see its fallback'));

        // Sending it again, or any other call, never answers for the administrator.
        BlockReview::answer($this->block(), 'refused');
        NarviServer::tool(SubmitBlock::class, self::sent())->assertOk()->assertStructuredContentPath('review', 'refused');
        NarviServer::tool(RemoveBlock::class, ['type' => self::TYPE])->assertOk();
        NarviServer::tool(SubmitBlock::class, self::sent())->assertOk()->assertStructuredContentPath('review', 'waiting');
    }

    public function test_the_answers_to_an_agent_say_what_to_correct(): void
    {
        Site::current()->save(['agents_send_code' => true]);

        NarviServer::tool(SubmitBlock::class, self::sent(code: "export default function Counter({ title }: { title: string }) {\n    fetch(title);\n    return <p>{title}</p>;\n}\n"))
            ->assertHasErrors()->assertStructuredContentPaths(['violations.0.file' => 'site/counter/index.tsx', 'violations.0.path' => '2:5']);
        NarviServer::tool(SubmitBlock::class, self::sent(['type' => 'shopfront/counter']))->assertHasErrors()->assertStructuredContentPath('violations.0.rule', 'namespace');
        NarviServer::tool(SubmitBlock::class, self::sent(['kind' => 'composite']))->assertHasErrors()->assertStructuredContentPath('violations.0.message', fn (string $message): bool => str_contains($message, 'install_block'));
        NarviServer::tool(InstallBlock::class, array_diff_key(self::sent(), ['code' => null]))->assertHasErrors()->assertStructuredContentPath('violations.0.message', fn (string $message): bool => str_contains($message, 'submit_block'));

        // Without a fallback the page has a hole, and with one its blocks may leave out what nobody chooses.
        $sent = self::sent();
        unset($sent['block']->fallback);
        NarviServer::tool(SubmitBlock::class, $sent)->assertOk()->assertStructuredContentPath('warnings.0.message', fn (string $message): bool => str_contains($message, 'It has no "fallback"'));
        NarviServer::tool(SubmitBlock::class, self::sent(['fallback' => (object) ['type' => 'core/text', 'props' => (object) ['text' => 'Here']]]))->assertOk()
            ->assertStructuredContentPath('filled.0.path', '/block/fallback');

        // Who replaces one that visitors see reads what they have in its place.
        $this->approve();
        $this->page();
        NarviServer::tool(SubmitBlock::class, [...self::sent(['title' => 'New']), 'dry_run' => true])->assertOk()
            ->assertStructuredContentPath('warnings.1.message', fn (string $message): bool => str_contains($message, 'they see its fallback in its place'));
        $this->assertFalse($this->block()->isHeld());
    }

    public function test_an_administrator_uploads_a_package_with_code_and_downloads_it_again(): void
    {
        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => time()]);
        $path = dirname($this->installed).'/package.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);

        foreach (self::code() as $name => $content) {
            $zip->addFromString(self::TYPE."/$name", $content);
        }

        $zip->close();
        $this->post(route('admin.blocks.store'), ['package' => new UploadedFile($path, 'blocks.zip', test: true)])->assertSessionHasNoErrors();
        $this->assertTrue($this->block()->isHeld());

        $download = $this->get(route('admin.blocks.download', ['site', 'counter']))->assertOk()->baseResponse->getFile();
        $zip->open($download->getPathname());
        $this->assertSame(self::code()['index.tsx'], $zip->getFromName(self::TYPE.'/index.tsx'));
    }

    public function test_the_builder_knows_a_held_block_to_draw_it_where_a_page_has_it(): void
    {
        $this->install();
        $entry = fn (): array => array_find($this->app->make(BlockRegistry::class)->catalogue(), fn (array $block): bool => $block['type'] === self::TYPE) ?? [];

        $this->assertTrue($entry()['held']);
        $this->assertSame('core/stack', $entry()['fallback']->type);
        $this->assertNull($entry()['file']);
        $this->approve();
        $this->assertFalse($entry()['held']);
        $this->assertSame("/storage/blocks/{$this->block()->hash}.js", $entry()['file']);
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function install(array $manifest = []): void
    {
        $this->assertSame([], $this->app->make(Installer::class)->install([self::TYPE => self::code($manifest)]));
    }

    private function block(): BlockDefinition
    {
        return $this->app->make(BlockRegistry::class)->blocks[self::TYPE];
    }

    /**
     * As an administrator does in the panel.
     *
     * @return TestResponse<Response>
     */
    private function answer(): TestResponse
    {
        $route = ['site', 'counter', $this->block()->hash];
        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => time()]);
        $this->put(route('admin.blocks.check', $route), ['violations' => []])->assertSessionHasNoErrors();

        return $this->post(route('admin.blocks.approve', $route), ['built' => self::BUILT]);
    }

    /**
     * A page of the public site in a request of its own: a route keeps its controller, and with it the blocks that it read before.
     *
     * @return TestResponse<Response>
     */
    private function visit(string $path): TestResponse
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $route->flushController();
        }

        return $this->withoutVite()->get($path);
    }

    private function approve(): void
    {
        $this->answer()->assertSessionHasNoErrors();
        $this->flushSession();
        $this->app->make('auth')->forgetGuards();
    }

    private function served(string $hash): string
    {
        return dirname($this->installed)."/public/blocks/$hash.js";
    }

    private function page(): Page
    {
        return Page::factory()->published()->create(['path' => '/count', 'title' => 'Count', 'blocks' => [(object) ['id' => 's', 'type' => 'core/section', 'version' => 1, 'props' => (object) [], 'children' => [self::pageBlock(self::TYPE, ['title' => 'Press here'])]]]]);
    }

    /**
     * The block as an agent sends it.
     *
     * @param  array<string, mixed>  $manifest
     * @return array{block: \stdClass, fixtures: mixed, code: string}
     */
    private static function sent(array $manifest = [], ?string $code = null): array
    {
        $files = self::code($manifest, $code);

        return ['block' => json_decode($files['block.json']), 'fixtures' => json_decode($files['fixtures.json']), 'code' => $files['index.tsx']];
    }
}
