<?php

namespace Tests\Feature\Admin;

use App\Models\Page;
use App\Models\Proposal;
use App\Models\User;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Blocks\BlockPackage;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Tests\InstallsBlocks;
use Tests\TestCase;
use ZipArchive;

class BlocksTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    public function test_guests_unverified_and_unapproved_accounts_reach_no_route(): void
    {
        $this->install('site/title');

        $this->assertNoRouteAnswers(route('login'));
        $this->actingAs(User::factory()->unverified()->create());
        $this->assertNoRouteAnswers(route('verification.notice'));
        $this->actingAs(User::factory()->unapproved()->create());
        $this->assertNoRouteAnswers(route('approval.pending'));
    }

    public function test_an_approved_user_sees_and_downloads_blocks_but_cannot_change_them(): void
    {
        $this->install('site/title');
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);

        $this->get(route('admin.blocks.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
        $this->get(route('admin.blocks.show', ['site', 'title']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
        $this->get(route('admin.blocks.download', ['site', 'title']))->assertOk();
        $this->get(route('admin.blocks.download-all'))->assertOk();
        $this->post(route('admin.blocks.store'), ['package' => $this->package(['site/new' => self::composite('site/new')])])->assertForbidden();
        $this->delete(route('admin.blocks.destroy', ['site', 'title']))->assertForbidden();

        $this->assertCount(2, $this->installedFiles());
    }

    public function test_an_administrator_confirms_their_password_before_a_change(): void
    {
        $this->install('site/title');
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.blocks.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', true));
        $this->get(route('admin.blocks.show', ['site', 'title']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', true));
        $this->post(route('admin.blocks.store'), ['package' => $this->package(['site/new' => self::composite('site/new')])])
            ->assertRedirect(route('password.confirm'));
        $this->delete(route('admin.blocks.destroy', ['site', 'title']))->assertRedirect(route('password.confirm'));

        $this->assertCount(2, $this->installedFiles());

        // Back on the screen it is said once, because what was sent is lost.
        $this->get(route('password.confirm'))->assertInertia(fn (Assert $page) => $page->missingFlash('toast'));
        $this->get(route('admin.blocks.index'))->assertInertia(fn (Assert $page) => $page->hasFlash('toast.type', 'warning'));
        $this->get(route('admin.blocks.index'))->assertInertia(fn (Assert $page) => $page->missingFlash('toast'));
    }

    public function test_the_password_comes_before_the_dialog_that_needs_it(): void
    {
        $this->install('site/title');
        // Its name is also the end of the address of a download.
        $this->install('site/package');
        $user = User::factory()->admin()->create();
        $screens = [[], ['site', 'title'], ['site', 'package']];

        foreach ($screens as $block) {
            $screen = route($block === [] ? 'admin.blocks.index' : 'admin.blocks.show', $block);
            $unlock = route('admin.blocks.unlock', $block);
            $this->flushSession();
            $this->actingAs($user);

            $this->get($screen)->assertInertia(fn (Assert $page) => $page->where('isLocked', true));
            $this->get($unlock)->assertRedirect(route('password.confirm'));
            $this->post(route('password.confirm.store'), ['password' => 'password'])->assertRedirect($unlock);
            $this->get($unlock)->assertRedirect($screen);
            $this->get($screen)->assertInertia(fn (Assert $page) => $page->where('isLocked', false)->hasFlash('unlocked', true)->missingFlash('toast'));
        }

        $this->actingAs(User::factory()->create())->get(route('admin.blocks.unlock'))->assertForbidden();
    }

    public function test_the_catalogue_shows_every_block_with_its_first_example_expanded(): void
    {
        $this->install('site/title');
        // Left on the disk by a version of the site that had the block it uses.
        File::makeDirectory("$this->installed/site/stale", recursive: true);
        foreach (self::composite('site/stale', ['tree' => self::tree('site/gone')]) as $file => $content) {
            File::put("$this->installed/site/stale/$file", $content);
        }
        $this->app->forgetInstance(BlockRegistry::class);
        $this->actingAs(User::factory()->create());

        $response = $this->get(route('admin.blocks.index'))->assertOk();

        $blocks = array_column($response->inertiaProps('blocks'), null, 'type');
        $this->assertSame('shipped', $blocks['core/heading']['source']);
        $this->assertSame('installed', $blocks['site/title']['source']);
        $this->assertSame(['name' => 'default', 'tree' => [
            'type' => 'core/heading', 'props' => ['text' => 'Hello', 'level' => 1], 'children' => [],
        ]], $blocks['site/title']['fixtures'][0]);
        $this->assertNull($blocks['site/stale']['fixtures'][0]['tree']);
        $this->assertGreaterThan(1, count($this->app->make(BlockRegistry::class)->blocks['core/heading']->fixtures));
        $this->assertCount(1, $blocks['core/heading']['fixtures']);
    }

    public function test_a_block_is_shown_with_all_its_examples_and_where_it_is_used(): void
    {
        $this->install('site/title');
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/hero' => self::composite('site/hero', ['tree' => self::tree('site/title')])]));
        // Twice on the page, and listed once.
        $team = Page::factory()->create(['title' => 'Our team', 'path' => '/team', 'blocks' => [self::pageBlock('site/title'), self::pageBlock('site/title')]]);
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.blocks.show', ['site', 'title']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/blocks/show')
            ->where('block.type', 'site/title')
            ->where('block.source', 'installed')
            ->where('block.children', [])
            ->has('block.props.properties.text')
            ->where('block.fixtures.0.tree.type', 'core/heading')
            ->where('block.tree.type', 'core/heading')
            ->where('parts', ['core/heading' => 'Heading'])
            ->where('usages', [
                ['name' => 'block "site/hero"', 'href' => '/admin/blocks/site/hero'],
                ['name' => 'page "Our team" (/team)', 'href' => "/admin/pages/$team->id/edit"],
            ]));

        $heading = $this->app->make(BlockRegistry::class)->blocks['core/heading'];
        $this->get(route('admin.blocks.show', ['core', 'heading']))->assertInertia(fn (Assert $page) => $page
            ->where('block.source', 'shipped')
            ->has('block.fixtures', count($heading->fixtures)));

        $this->get(route('admin.blocks.show', ['site', 'missing']))->assertNotFound();
    }

    public function test_the_examples_of_one_block_cannot_break_its_page_or_the_catalogue(): void
    {
        $section = self::tree('core/section', []);
        $section['children'] = array_fill(0, 200, self::tree('core/heading', ['text' => ['$bind' => 'text'], 'level' => 1]));
        $tree = self::tree('core/section', []);
        $tree['children'] = array_fill(0, 8, $section);
        $fixtures = array_map(fn (int $index): array => ['name' => "example-$index", 'props' => ['text' => 'Hello']], range(1, 50));
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/big' => self::composite('site/big', ['tree' => $tree], $fixtures)]));
        $this->actingAs(User::factory()->create());

        $blocks = array_column($this->get(route('admin.blocks.index'))->assertOk()->inertiaProps('blocks'), null, 'type');

        $this->assertNotNull($blocks['core/heading']['fixtures'][0]['tree']);
        $this->assertNotNull($blocks['site/big']['fixtures'][0]['tree']);

        $trees = array_column($this->get(route('admin.blocks.show', ['site', 'big']))->assertOk()->inertiaProps('block')['fixtures'], 'tree');
        $this->assertNotNull($trees[0]);
        $this->assertCount(50, $trees);
        // 1609 blocks each, and 5000 for the whole page.
        $this->assertLessThanOrEqual(3, count(array_filter($trees)));
    }

    public function test_an_uploaded_package_is_installed_and_usable_until_it_is_removed(): void
    {
        $this->admin();
        $page = ['title' => 'Team', 'path' => '/team', 'description' => null, 'blocks' => [self::pageBlock('site/title')]];
        $types = fn (): array => array_column($this->get(route('admin.pages.create'))->inertiaProps('catalogue'), 'type');

        $this->postJson(route('admin.pages.check'), $page)->assertOk()->assertJsonPath('violations.0.path', '/0/type');

        $this->post(route('admin.blocks.store'), ['package' => $this->package(['site/title' => self::composite('site/title')])])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.blocks.index'));

        $this->assertContains('site/title', $types());
        $this->postJson(route('admin.pages.store'), $page)->assertRedirect();
        $stored = Page::query()->sole();
        $this->put(route('admin.pages.publish', $stored), ['revision' => 1])->assertSessionHasNoErrors();
        $this->get('/team')->assertInertia(fn (Assert $inertia) => $inertia->where('blocks.0.children.0.type', 'core/heading')->where('blocks.0.children.0.props.text', 'Team'));

        $this->from(route('admin.blocks.index'))->delete(route('admin.blocks.destroy', ['site', 'title']))
            ->assertRedirect(route('admin.blocks.index'))
            ->assertSessionHasErrors(['violations/0' => 'The page "Team" (/team) uses this block.'])
            ->assertInertiaFlash('usedAt', ['violations/0' => "/admin/pages/$stored->id/edit"]);

        $stored->refresh()->delete();
        $this->delete(route('admin.blocks.destroy', ['site', 'title']))->assertSessionHasNoErrors();
        $this->assertNotContains('site/title', $types());
        $this->delete(route('admin.blocks.destroy', ['site', 'title']))->assertNotFound();
        $this->delete(route('admin.blocks.destroy', ['core', 'heading']))->assertNotFound();
    }

    public function test_a_refusal_names_each_place_that_uses_the_block_once(): void
    {
        $this->admin();
        $this->install('site/title');
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/hero' => self::composite('site/hero', ['tree' => self::tree('site/title')])]));
        $twice = [self::pageBlock('site/title'), (object) [...(array) self::pageBlock('site/title'), 'id' => 'b']];
        $page = Page::factory()->create(['title' => 'Team', 'path' => '/team', 'blocks' => $twice]);
        $page->fill(['title' => 'New team']);
        Proposal::leave($page, false);
        Site::current()->save(['header' => $twice, 'languages' => (object) ['it' => (object) ['footer' => $twice]]]);

        $this->delete(route('admin.blocks.destroy', ['site', 'title']))->assertSessionHasErrors([
            'violations/0' => 'The block "site/hero" uses this block.',
            'violations/1' => 'The header of the site uses this block.',
            'violations/2' => 'The footer of the site in Italian uses this block.',
            'violations/3' => 'The page "Team" (/team) uses this block.',
            'violations/4' => 'The proposed version of "Team" (/team) uses this block.',
        ])->assertInertiaFlash('usedAt', [
            'violations/0' => '/admin/blocks/site/hero',
            'violations/1' => '/admin/site/header',
            'violations/2' => '/admin/site/footer?language=it',
            'violations/3' => "/admin/pages/$page->id/edit",
            'violations/4' => "/admin/pages/$page->id/proposal",
        ]);
    }

    public function test_a_package_that_would_break_a_page_names_the_page(): void
    {
        $this->admin();
        $this->install('site/title');
        $page = Page::factory()->create(['title' => 'Team', 'path' => '/team', 'blocks' => [self::pageBlock('site/title')]]);

        $this->post(route('admin.blocks.store'), ['package' => $this->package(['site/title' => self::composite('site/title', ['props' => [
            'type' => 'object', 'additionalProperties' => false, 'required' => ['text'],
            'properties' => ['text' => ['type' => 'string', 'maxLength' => 2, 'description' => 'The title.']],
        ]], [['name' => 'default', 'props' => ['text' => 'Hi']]])])])
            ->assertSessionHasErrors(['violations/0' => 'The page "Team" (/team) would no longer be valid: Maximum string length is 2, found 4. See /0/props/text.'])
            ->assertInertiaFlash('usedAt', ['violations/0' => "/admin/pages/$page->id/edit"]);
    }

    public function test_a_refused_package_lists_every_violation(): void
    {
        $this->admin();
        $level = self::tree('core/heading', ['text' => ['$bind' => 'text'], 'level' => 9]);

        $this->post(route('admin.blocks.store'), ['package' => $this->package([
            'site/a' => self::composite('site/a', ['tree' => self::tree('site/missing')]),
            'site/b' => self::composite('site/b', ['tree' => $level]),
        ])])->assertSessionHasErrors([
            'violations/0' => 'In the block "site/a": No block of this type is installed, or its module is off (with fixture "default"). See /tree/type in block.json.',
            'violations/1',
        ]);

        $this->post(route('admin.blocks.store'), ['package' => $this->package(['site/a' => self::composite('site/a') + ['script.js' => 'alert(1)']])])
            ->assertSessionHasErrors(['violations/0' => 'Unexpected entry "site/a/script.js". A package holds only <namespace>/<name>/block.json and <namespace>/<name>/fixtures.json, with <namespace>/<name>/index.tsx for a block with code, and no entries for directories.']);
        $this->post(route('admin.blocks.store'), ['package' => UploadedFile::fake()->createWithContent('blocks.zip', 'not a zip')])
            ->assertSessionHasErrors(['violations/0']);
        $this->post(route('admin.blocks.store'), ['package' => UploadedFile::fake()->create('blocks.zip', 2049)])->assertSessionHasErrors(['package']);
        $this->post(route('admin.blocks.store'), ['package' => '/etc/passwd'])->assertSessionHasErrors(['package']);
        $this->post(route('admin.blocks.store'))->assertSessionHasErrors(['package']);

        $this->assertSame([], $this->installedFiles());
    }

    public function test_a_download_can_be_uploaded_again(): void
    {
        $this->install('site/title');
        $this->install('acme/title');
        $this->actingAs(User::factory()->create());

        $one = $this->get(route('admin.blocks.download', ['site', 'title']))->assertDownload('site-title.zip');
        $this->assertSame(['site/title' => self::composite('site/title')], BlockPackage::read($one->baseResponse->getFile()->getPathname()));

        $all = $this->get(route('admin.blocks.download-all'))->assertDownload('blocks.zip');
        $this->assertSame(
            ['acme/title' => self::composite('acme/title'), 'site/title' => self::composite('site/title')],
            BlockPackage::read($all->baseResponse->getFile()->getPathname()),
        );

        $this->get(route('admin.blocks.download', ['core', 'heading']))->assertNotFound();
        $this->get(route('admin.blocks.download', ['site', 'missing']))->assertNotFound();
    }

    public function test_there_is_nothing_to_download_without_installed_blocks(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.blocks.download-all'))->assertNotFound();
    }

    private function assertNoRouteAnswers(string $redirect): void
    {
        $this->get(route('admin.blocks.index'))->assertRedirect($redirect);
        $this->get(route('admin.blocks.show', ['site', 'title']))->assertRedirect($redirect);
        $this->get(route('admin.blocks.download-all'))->assertRedirect($redirect);
        $this->get(route('admin.blocks.download', ['site', 'title']))->assertRedirect($redirect);
        $this->post(route('admin.blocks.store'), ['package' => $this->package(['site/new' => self::composite('site/new')])])->assertRedirect($redirect);
        $this->delete(route('admin.blocks.destroy', ['site', 'title']))->assertRedirect($redirect);

        $this->assertCount(2, $this->installedFiles());
    }

    private function admin(): void
    {
        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function install(string $type): void
    {
        $this->assertSame([], $this->app->make(Installer::class)->install([$type => self::composite($type)]));
    }

    /**
     * @param  array<string, array<string, string>>  $blocks
     */
    private function package(array $blocks): UploadedFile
    {
        $path = dirname($this->installed).'/package.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($blocks as $type => $files) {
            foreach ($files as $file => $content) {
                $zip->addFromString("$type/$file", $content);
            }
        }

        $zip->close();

        // A name and a MIME type that say something else: neither is trusted.
        return new UploadedFile($path, '../../evil.php', 'text/html', test: true);
    }
}
