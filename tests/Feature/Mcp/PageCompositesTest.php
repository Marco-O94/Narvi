<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\InstallBlock;
use App\Mcp\Tools\SavePage;
use App\Mcp\Tools\ValidatePage;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Tests\InstallsBlocks;
use Tests\TestCase;

class PageCompositesTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    public function test_a_page_and_its_new_designs_are_saved_in_one_call(): void
    {
        $composites = [];
        $blocks = [];

        foreach (['split-hero', 'pricing', 'logo-row'] as $name) {
            $directory = base_path("tests/fixtures/composites/site/$name");
            $composites[] = (object) ['block' => json_decode(File::get("$directory/block.json"))];
            $blocks[] = (object) ['id' => $name, 'type' => "site/$name", 'version' => 1, 'props' => json_decode(File::get("$directory/fixtures.json"))[0]->props, 'children' => []];
        }

        $arguments = self::page(['blocks' => $blocks, 'composites' => $composites]);
        $expected = array_map(fn (string $type): array => ['type' => $type, 'action' => 'install'], ['site/split-hero', 'site/pricing', 'site/logo-row']);

        NarviServer::tool(ValidatePage::class, ['blocks' => $blocks, 'composites' => $composites])->assertOk()->assertStructuredContent(['ok' => true, 'violations' => [], 'filled' => [], 'wrapped' => [], 'warnings' => []]);
        NarviServer::tool(SavePage::class, [...$arguments, 'dry_run' => true])->assertOk()->assertStructuredContentPaths(['dry_run' => true, 'page.id' => null, 'composites' => $expected]);
        $this->assertNothingSaved();

        NarviServer::tool(SavePage::class, $arguments)->assertOk()->assertStructuredContentPaths(['action' => 'create', 'composites' => $expected]);
        $this->assertCount(6, $this->installedFiles());
        $this->assertEquals($blocks, Page::query()->sole()->blocks);

        $this->get('/team')->assertNotFound();
        Page::query()->sole()->update(['published_at' => now()]);
        $this->get('/team')->assertOk();

        // The same call again, such as after an answer that was lost.
        NarviServer::tool(SavePage::class, [...$arguments, 'id' => Page::query()->sole()->id, 'revision' => 2])
            ->assertOk()
            ->assertStructuredContentPaths(['action' => 'update', 'page.revision' => 2, 'composites.0.action' => 'unchanged', 'composites.2.action' => 'unchanged']);
    }

    public function test_the_tree_of_a_composite_gets_what_it_misses_too(): void
    {
        $title = self::sent('site/title');
        unset($title->block->tree->version, $title->block->tree->children);

        NarviServer::tool(SavePage::class, self::page(['composites' => [$title]]))->assertOk()
            ->assertStructuredContentPath('filled', [['path' => '/composites/0/block/tree', 'added' => ['version' => 1, 'children' => []]]]);
    }

    public function test_a_page_without_composites_says_so(): void
    {
        NarviServer::tool(SavePage::class, self::page(['blocks' => [], 'composites' => []]))->assertOk()->assertStructuredContentPath('composites', []);
        $this->assertSame([], $this->installedFiles());
    }

    public function test_composites_may_use_each_other_in_any_order(): void
    {
        $hero = self::sent('site/hero', ['tree' => self::tree('site/title')]);
        $section = self::pageBlock('core/section', []);
        $section->children = [self::pageBlock('site/hero')];
        $section->children[0]->id = 'b';
        $title = self::sent('site/title');

        // The page does not use the inner one, so nothing in it can be the example.
        NarviServer::tool(SavePage::class, self::page(['blocks' => [$section], 'composites' => [$hero, $title]]))
            ->assertHasErrors()
            ->assertStructuredContentCount(1, 'violations')
            ->assertStructuredContentPaths(['violations.0.file' => 'arguments', 'violations.0.path' => '/composites/1/fixtures']);
        $this->assertNothingSaved();

        $title->fixtures = [(object) ['name' => 'short', 'props' => (object) ['text' => 'Hi']]];
        NarviServer::tool(SavePage::class, self::page(['blocks' => [$section], 'composites' => [$hero, $title]]))->assertOk();

        $files = $this->installedFiles();
        $this->assertSame('Team', json_decode($files['site/hero/fixtures.json'])[0]->props->text);
        $this->assertSame('short', json_decode($files['site/title/fixtures.json'])[0]->name);
    }

    public function test_empty_props_survive_the_transport(): void
    {
        $transport = new class extends FakeTransporter
        {
            public string $sent = '';

            public function send(string $message): void
            {
                $this->sent = $message;
            }
        };

        (new NarviServer($transport))->handle('{"jsonrpc": "2.0", "id": 1, "method": "tools/call", "params": {"name": "save_page", "arguments": {
            "path": "/gap", "title": "Gap",
            "blocks": [{"id": "a", "type": "site/gap", "version": 1, "props": {}, "children": []}],
            "composites": [{"block": {"contract": 1, "type": "site/gap", "version": 1, "kind": "composite", "title": "Gap", "description": "An empty section.",
                "props": {"type": "object", "additionalProperties": false, "properties": {}}, "children": [],
                "tree": {"type": "core/section", "version": 1, "props": {}, "children": []}}}]
        }}}');

        $this->assertTrue(json_decode($transport->sent)->result->structuredContent->ok);
        $this->assertStringContainsString('"props": {}', $this->installedFiles()['site/gap/fixtures.json']);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    #[DataProvider('refusedCalls')]
    public function test_a_refused_call_saves_neither_the_page_nor_the_blocks(array $arguments, string $file, string $path, string $rule): void
    {
        Page::factory()->create(['path' => '/taken', 'blocks' => []]);

        foreach ([true, false] as $dryRun) {
            NarviServer::tool(SavePage::class, [...self::page(), ...$arguments, 'dry_run' => $dryRun])
                ->assertHasErrors()
                ->assertStructuredContentPaths(['ok' => false, 'violations.0.file' => $file, 'violations.0.path' => $path, 'violations.0.rule' => $rule]);

            $this->assertSame([], $this->installedFiles());
            $this->assertSame('/taken', Page::query()->sole()->path);
        }
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string, string}>
     */
    public static function refusedCalls(): array
    {
        $title = self::sent('site/title');
        $withField = fn (string $name, mixed $value): stdClass => (object) [...(array) $title, $name => $value];

        return [
            'a composite that the gate refuses' => [['composites' => [self::sent('site/title', ['tree' => self::tree('site/missing')])]], 'site/title/block.json', '/tree/type', 'reference'],
            'a composite in core' => [['composites' => [self::sent('core/title')], 'blocks' => [self::pageBlock('core/title')]], 'core/title/block.json', '/type', 'namespace'],
            'a shipped block, also with replace' => [['composites' => [(object) ['block' => (object) ['type' => 'core/heading'], 'fixtures' => [], 'replace' => true]]], 'core/heading/block.json', '/type', 'shipped'],
            'two blocks with one id' => [['blocks' => [self::pageBlock('site/title'), self::pageBlock('site/title')]], 'page', '/1/id', 'unique'],
            'blocks that no page can hold' => [['composites' => [$withField('fixtures', [(object) ['name' => 'default', 'props' => (object) ['text' => 'Hi']]])], 'blocks' => INF], 'page', '', 'storage'],
            'a taken path' => [['path' => '/taken'], 'arguments', '/path', 'argument'],
            'two of one type' => [['composites' => [$title, $title]], 'arguments', '/composites/1/block/type', 'unique'],
            'too many' => [['composites' => array_map(fn (int $i): stdClass => self::sent("site/title-$i"), range(1, 11))], 'arguments', '/composites', 'argument'],
            'not a list' => [['composites' => $title], 'arguments', '/composites', 'argument'],
            'null' => [['composites' => null], 'arguments', '/composites', 'argument'],
            'not an object' => [['composites' => ['site/title']], 'arguments', '/composites/0', 'argument'],
            'a block without a type' => [['composites' => [(object) ['block' => (object) []]]], 'arguments', '/composites/0', 'argument'],
            'an unknown field' => [['composites' => [$withField('Replace', true)]], 'arguments', '/composites/0/Replace', 'argument'],
            'a replace that is not a boolean' => [['composites' => [$withField('replace', 'true')]], 'arguments', '/composites/0/replace', 'argument'],
            'fixtures that JSON cannot hold' => [['composites' => [$withField('fixtures', [INF])]], 'arguments', '/composites/0/fixtures', 'argument'],
        ];
    }

    public function test_only_a_draft_may_use_a_new_block_without_what_it_needs(): void
    {
        $title = self::sent('site/title');
        $title->fixtures = [(object) ['name' => 'default', 'props' => (object) ['text' => 'Hi']]];
        $arguments = self::page(['blocks' => [self::pageBlock('site/title', ['text' => ''])], 'composites' => [$title]]);
        $published = Page::factory()->published()->create(['path' => '/public', 'blocks' => []]);

        NarviServer::tool(SavePage::class, [...$arguments, 'id' => $published->id, 'revision' => 1, 'path' => '/public'])
            ->assertHasErrors()
            ->assertStructuredContentPaths(['violations.0.path' => '/0/props/text', 'violations.0.rule' => 'minLength', 'violations.1.rule' => 'published']);
        $this->assertSame([], $this->installedFiles());

        NarviServer::tool(SavePage::class, $arguments)
            ->assertOk()
            ->assertStructuredContentPaths(['publishable' => false, 'violations.0.path' => '/0/props/text', 'wrapped' => ['section-a']]);
        $this->assertCount(2, $this->installedFiles());

        // An unfinished draft does not stop somebody else from replacing the block.
        $title->replace = true;
        $title->block->title = 'New title';
        NarviServer::tool(SavePage::class, self::page(['path' => '/other', 'composites' => [$title]]))->assertOk();
    }

    public function test_a_stale_revision_changes_nothing(): void
    {
        $page = Page::factory()->create(['path' => '/team', 'blocks' => []]);
        $page->update(['title' => 'Newer']);

        foreach ([true, false] as $dryRun) {
            NarviServer::tool(SavePage::class, self::page(['id' => $page->id, 'revision' => 1, 'dry_run' => $dryRun]))
                ->assertHasErrors()
                ->assertStructuredContentPath('violations.0.rule', 'conflict');
        }

        $this->assertSame([], $this->installedFiles());
        $this->assertSame([], $page->refresh()->blocks);
    }

    public function test_a_different_block_is_replaced_only_when_asked(): void
    {
        $files = self::composite('site/title');
        NarviServer::tool(InstallBlock::class, ['block' => json_decode($files['block.json']), 'fixtures' => json_decode($files['fixtures.json'])])->assertOk();
        $before = $this->installedFiles();
        $changed = self::sent('site/title', ['title' => 'New title']);

        NarviServer::tool(SavePage::class, self::page(['composites' => [$changed]]))
            ->assertHasErrors()
            ->assertStructuredContentPaths(['violations.0.path' => '/composites/0/replace', 'violations.0.rule' => 'installed', 'violations.0.found' => 'site/title']);
        $this->assertSame($before, $this->installedFiles());
        $this->assertDatabaseEmpty('pages');

        $changed->replace = true;
        NarviServer::tool(SavePage::class, self::page(['composites' => [$changed]]))->assertOk()->assertStructuredContentPath('composites', [['type' => 'site/title', 'action' => 'replace']]);
        $this->assertSame('New title', json_decode($this->installedFiles()['site/title/block.json'])->title);
    }

    public function test_a_page_changes_together_with_the_block_it_uses(): void
    {
        NarviServer::tool(SavePage::class, self::page())->assertOk();
        $page = Page::query()->sole();
        $renamed = self::sent('site/title', [
            'props' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['label'], 'properties' => ['label' => ['type' => 'string', 'description' => 'The title.']]],
            'tree' => self::tree('core/heading', ['text' => ['$bind' => 'label'], 'level' => 1]),
        ]);
        $renamed->replace = true;
        // Its path changes in the same call: the blocks it has now are still those stored at the old one.
        $arguments = self::page(['id' => $page->id, 'revision' => 1, 'path' => '/people', 'blocks' => [self::pageBlock('site/title', ['label' => 'People'])], 'composites' => [$renamed]]);

        $other = Page::factory()->create(['path' => '/other', 'blocks' => [self::pageBlock('site/title')]]);
        NarviServer::tool(SavePage::class, $arguments)->assertHasErrors()->assertStructuredContentPath('violations.0.file', 'page /other');
        $this->assertSame('/team', $page->refresh()->path);

        $other->delete();
        NarviServer::tool(SavePage::class, $arguments)->assertOk();
        $this->assertSame('People', $page->refresh()->blocks[0]->children[0]->props->label);
    }

    public function test_a_block_that_is_no_longer_valid_is_overwritten_only_when_asked(): void
    {
        File::ensureDirectoryExists("$this->installed/site/title");
        File::put("$this->installed/site/title/block.json", '{}');
        $sent = self::sent('site/title');

        NarviServer::tool(SavePage::class, self::page(['composites' => [$sent]]))
            ->assertHasErrors()
            ->assertStructuredContentPaths(['violations.0.rule' => 'installed', 'violations.0.path' => '/composites/0/replace']);
        $this->assertSame('{}', File::get("$this->installed/site/title/block.json"));

        $sent->replace = true;
        NarviServer::tool(SavePage::class, self::page(['composites' => [$sent]]))->assertOk()->assertStructuredContentPath('composites.0.action', 'replace');
    }

    public function test_the_warnings_know_the_new_blocks_also_on_a_dry_run(): void
    {
        $prices = self::sent('site/prices', ['tree' => self::tree('core/box', ['anchor' => 'prices'])]);
        $prices->block->props = json_decode('{"type": "object", "additionalProperties": false, "properties": {}}');
        $link = self::pageBlock('core/button', ['label' => 'Prices', 'href' => '/team#prices']);
        $link->id = 'b';
        $arguments = self::page(['blocks' => [self::pageBlock('site/prices', []), $link], 'composites' => [$prices]]);

        foreach ([true, false] as $dryRun) {
            NarviServer::tool(SavePage::class, [...$arguments, 'dry_run' => $dryRun])->assertOk()->assertStructuredContentPath('warnings', []);
        }

        $link->props->href = '/team#price';
        NarviServer::tool(ValidatePage::class, ['blocks' => $arguments['blocks'], 'composites' => [$prices]])
            ->assertOk()
            ->assertStructuredContentPaths(['ok' => true, 'warnings.0.rule' => 'anchor', 'warnings.0.path' => '/1/props/href']);
    }

    public function test_a_page_is_not_saved_when_its_blocks_cannot_be_moved_into_place(): void
    {
        Exceptions::fake();
        // Its namespace is a file, so the block has nowhere to go.
        File::put("$this->installed/zeta", '');

        NarviServer::tool(SavePage::class, self::page(['blocks' => [self::pageBlock('zeta/title')], 'composites' => [self::sent('zeta/title')]]))
            ->assertHasErrors()
            ->assertStructuredContentPath('violations.0.rule', 'internal');

        $this->assertDatabaseEmpty('pages');
    }

    public function test_a_block_that_someone_installed_after_the_first_check_is_not_replaced(): void
    {
        $stale = $this->app->make(BlockRegistry::class);
        $files = self::composite('site/title', ['title' => 'By someone else']);
        $this->app->make(Installer::class)->install(['site/title' => $files]);
        $before = $this->installedFiles();

        $result = $this->app->call([new SavePage, 'run'], ['request' => new Request(self::page()), 'registry' => $stale])->getStructuredContent();

        $this->assertSame('installed', $result['violations'][0]->rule);
        $this->assertSame($before, $this->installedFiles());
        $this->assertDatabaseEmpty('pages');
    }

    private function assertNothingSaved(): void
    {
        $this->assertSame([], $this->installedFiles());
        $this->assertDatabaseEmpty('pages');
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private static function sent(string $type, array $manifest = []): stdClass
    {
        return (object) ['block' => json_decode(self::composite($type, $manifest)['block.json'])];
    }

    /**
     * The arguments of save_page for a page with one new composite.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private static function page(array $arguments = []): array
    {
        return ['path' => '/team', 'title' => 'Team', 'blocks' => [self::pageBlock('site/title')], 'composites' => [self::sent('site/title')], ...$arguments];
    }
}
