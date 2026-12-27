<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\GetBlock;
use App\Mcp\Tools\InstallBlock;
use App\Mcp\Tools\ListBlocks;
use App\Mcp\Tools\RemoveBlock;
use App\Models\Page;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\InstallsBlocks;
use Tests\TestCase;

class BlockToolsTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    public function test_install_block_installs_and_replaces(): void
    {
        NarviServer::tool(InstallBlock::class, [...self::arguments(), 'dry_run' => true])
            ->assertOk()
            ->assertStructuredContentPaths(['ok' => true, 'dry_run' => true, 'action' => 'install', 'type' => 'site/title']);
        $this->assertSame([], $this->installedFiles());

        NarviServer::tool(InstallBlock::class, self::arguments())->assertOk()->assertStructuredContentPaths(['dry_run' => false, 'action' => 'install']);
        $this->assertCount(2, $this->installedFiles());

        NarviServer::tool(GetBlock::class, ['type' => 'site/title'])->assertOk()->assertStructuredContentPaths(['source' => 'installed', 'tree.type' => 'core/heading']);
        NarviServer::tool(ListBlocks::class)->assertOk()
            ->assertStructuredContentFragment(['type' => 'site/title', 'version' => 1, 'kind' => 'composite', 'source' => 'installed'])
            ->assertStructuredContentFragment(['type' => 'core/heading', 'version' => 1, 'kind' => 'primitive', 'source' => 'shipped']);

        NarviServer::tool(InstallBlock::class, self::arguments())->assertOk()->assertStructuredContentPath('action', 'replace');
    }

    public function test_empty_objects_reach_the_gate_as_they_were_sent(): void
    {
        // Through the raw message, because the helpers of the package skip its decoding of {} into [].
        $transport = new class extends FakeTransporter
        {
            public string $sent = '';

            public function send(string $message): void
            {
                $this->sent = $message;
            }
        };

        (new NarviServer($transport))->handle('{"jsonrpc": "2.0", "id": 1, "method": "tools/call", "params": {"name": "install_block", "arguments": {
            "block": {"contract": 1, "type": "site/gap", "version": 1, "kind": "composite", "title": "Gap", "description": "An empty section.",
                "props": {"type": "object", "additionalProperties": false, "properties": {}}, "children": [],
                "tree": {"type": "core/section", "version": 1, "props": {}, "children": []}},
            "fixtures": [{"name": "default", "props": {}}]
        }}}');

        $this->assertSame(
            ['ok' => true, 'dry_run' => false, 'action' => 'install', 'type' => 'site/gap', 'filled' => [], 'warnings' => []],
            json_decode($transport->sent, true)['result']['structuredContent'],
        );
    }

    public function test_install_block_says_what_is_wrong_in_a_markup_block_and_in_its_markup_together(): void
    {
        Site::current()->save(['agents_send_markup' => true]);
        $block = json_decode(self::markup(['markup' => '<p>{{label}}</p><script></script>', 'style' => 'p { position: fixed }'])['block.json']);
        unset($block->props->properties->label->description);

        NarviServer::tool(InstallBlock::class, ['block' => $block, 'fixtures' => [['name' => 'default', 'props' => ['label' => 'Rings']]]])
            ->assertHasErrors()
            ->assertStructuredContentPaths([
                'violations.0.path' => '/props/properties/label',
                'violations.1.path' => '/markup',
                'violations.2.path' => '/style',
            ]);
    }

    public function test_install_block_returns_the_violations_of_the_gate(): void
    {
        NarviServer::tool(InstallBlock::class, self::arguments(['tree' => self::tree('site/missing')]))
            ->assertHasErrors()
            ->assertStructuredContentPaths([
                'ok' => false,
                'violations.0.file' => 'site/title/block.json',
                'violations.0.path' => '/tree/type',
                'violations.0.rule' => 'reference',
                'violations.0.found' => 'site/missing',
            ]);

        $this->assertSame([], $this->installedFiles());
    }

    public function test_a_primitive_is_refused_as_code_and_a_refusal_does_not_repeat_the_block(): void
    {
        NarviServer::tool(InstallBlock::class, self::arguments(['kind' => 'primitive']))
            ->assertHasErrors()
            ->assertStructuredContentCount(1, 'violations')
            ->assertStructuredContentPaths(['violations.0.path' => '/kind', 'violations.0.message' => 'Only a composite or a markup block can be installed in this way. A primitive is code, and its index.tsx is missing: an agent sends the three files together with submit_block, and a package holds all three.', 'violations.0.found' => 'primitive']);

        NarviServer::tool(InstallBlock::class, self::arguments(['author' => 'Ada']))
            ->assertHasErrors()
            ->assertStructuredContentPaths(['violations.0.path' => '', 'violations.0.rule' => 'additionalProperties'])
            ->assertStructuredContentPath('violations.0.found', fn (string $found): bool => str_starts_with($found, '{"contract":1,"type":"site/title"') && strlen($found) < 210);
    }

    public function test_a_tree_gets_the_version_and_the_children_it_misses(): void
    {
        $arguments = self::arguments(['tree' => ['type' => 'core/section', 'props' => (object) [], 'children' => [
            ['type' => 'core/heading', 'props' => ['text' => ['$bind' => 'text'], 'level' => 1]],
        ]]]);
        unset($arguments['block']->version, $arguments['block']->children);

        NarviServer::tool(InstallBlock::class, $arguments)->assertOk()->assertStructuredContentPath('filled', [
            ['path' => '/block', 'added' => ['version' => 1, 'children' => []]],
            ['path' => '/block/tree', 'added' => ['version' => 1]],
            ['path' => '/block/tree/children/0', 'added' => ['version' => 1, 'children' => []]],
        ]);
        $this->assertSame([], json_decode($this->installedFiles()['site/title/block.json'])->tree->children[0]->children);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    #[DataProvider('refusedArguments')]
    public function test_a_bad_argument_installs_nothing(array $arguments, string $path, string $rule): void
    {
        NarviServer::tool(InstallBlock::class, [...self::arguments(), ...$arguments])
            ->assertHasErrors()
            ->assertStructuredContentPaths(['ok' => false, 'violations.0.path' => $path, 'violations.0.rule' => $rule]);

        $this->assertSame([], $this->installedFiles());
    }

    /**
     * @return list<array{array<string, mixed>, string, string}>
     */
    public static function refusedArguments(): array
    {
        return [
            [['dryRun' => true], '/dryRun', 'argument'],
            [['dry_run' => 'true'], '/dry_run', 'argument'],
            [['block' => null], '/block', 'argument'],
            [['block' => 'site/title'], '/block', 'argument'],
            [['block' => [1]], '/block', 'argument'],
            [['block' => (object) ['kind' => 'composite']], '/block', 'argument'],
            [['block' => (object) ['type' => ['site/title']]], '/block', 'argument'],
            [['block' => (object) ['type' => '../title']], '/type', 'pattern'],
            [['fixtures' => []], '', 'minItems'],
            [['fixtures' => [['name' => 'default', 'props' => ['text' => INF]]]], '/fixtures', 'argument'],
            [['block' => (object) ['type' => 'site/title', 'version' => INF]], '/block', 'argument'],
        ];
    }

    public function test_remove_block_removes_a_block_that_is_not_used(): void
    {
        NarviServer::tool(InstallBlock::class, self::arguments())->assertOk();
        $page = Page::factory()->draft()->create(['path' => '/team', 'blocks' => [self::pageBlock('site/title')]]);

        NarviServer::tool(RemoveBlock::class, ['type' => 'site/title'])
            ->assertHasErrors()
            ->assertStructuredContentPaths(['violations.0.file' => 'page /team', 'violations.0.path' => '/0/type', 'violations.0.rule' => 'in_use']);

        $page->delete();
        NarviServer::tool(RemoveBlock::class, ['type' => 'site/title', 'dry_run' => true])->assertOk();
        $this->assertCount(2, $this->installedFiles());

        NarviServer::tool(RemoveBlock::class, ['type' => 'site/title'])
            ->assertOk()
            ->assertStructuredContentPaths(['ok' => true, 'dry_run' => false, 'action' => 'remove', 'type' => 'site/title']);
        $this->assertSame([], $this->installedFiles());

        NarviServer::tool(RemoveBlock::class, ['type' => 'site/title'])->assertHasErrors()->assertStructuredContentPath('violations.0.rule', 'exists');
        NarviServer::tool(RemoveBlock::class, ['type' => 'core/heading'])->assertHasErrors()->assertStructuredContentPath('violations.0.rule', 'exists');
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @return array<string, mixed>
     */
    private static function arguments(array $manifest = []): array
    {
        $files = self::composite('site/title', $manifest);

        return ['block' => json_decode($files['block.json']), 'fixtures' => json_decode($files['fixtures.json'])];
    }
}
