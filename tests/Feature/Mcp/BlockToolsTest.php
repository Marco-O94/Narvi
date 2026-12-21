<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\GetBlock;
use App\Mcp\Tools\InstallBlock;
use App\Mcp\Tools\ListBlocks;
use App\Mcp\Tools\RemoveBlock;
use App\Models\Page;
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
            ['ok' => true, 'dry_run' => false, 'action' => 'install', 'type' => 'site/gap'],
            json_decode($transport->sent, true)['result']['structuredContent'],
        );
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
