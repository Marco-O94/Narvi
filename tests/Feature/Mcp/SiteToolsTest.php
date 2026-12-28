<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\GetSite;
use App\Mcp\Tools\SaveSite;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SiteToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_keys_sent_change(): void
    {
        NarviServer::tool(SaveSite::class, ['revision' => 0, 'name' => ' Oak ', 'description' => 'Furniture.', 'language' => 'it', 'footer' => [self::heading()]])
            ->assertOk()
            ->assertStructuredContent(['ok' => true, 'dry_run' => false, 'action' => 'update', 'changed' => ['name', 'description', 'language', 'footer'], 'revision' => 1, 'filled' => [], 'wrapped' => [], 'warnings' => []]);

        NarviServer::tool(SaveSite::class, ['revision' => 1, 'header' => [self::heading()], 'description' => null])->assertOk();

        NarviServer::tool(GetSite::class)->assertOk()->assertStructuredContentPaths([
            'name' => 'Oak',
            'description' => null,
            'language' => 'it',
            'header.0.type' => 'core/heading',
            'footer.0.type' => 'core/heading',
        ]);
    }

    public function test_the_blocks_of_the_header_the_footer_and_a_language_get_what_they_miss(): void
    {
        $section = fn (): object => (object) ['type' => 'core/section', 'props' => (object) []];

        NarviServer::tool(SaveSite::class, ['revision' => 0, 'header' => [$section()], 'footer' => [$section()], 'languages' => (object) ['it' => (object) ['header' => [$section()]]]])
            ->assertOk()
            ->assertStructuredContentPath('filled', fn ($filled): bool => collect($filled)->pluck('path')->all() === ['/header/0', '/footer/0', '/languages/it/header/0']);

        $site = Site::current();
        $this->assertSame([1, []], [$site->header[0]->version, $site->languages->it->header[0]->children]);
        $this->assertCount(3, array_unique([$site->header[0]->id, $site->footer[0]->id, $site->languages->it->header[0]->id]));
    }

    public function test_a_description_of_zero_is_a_description(): void
    {
        NarviServer::tool(SaveSite::class, ['revision' => 0, 'description' => '0'])->assertOk();

        NarviServer::tool(GetSite::class)->assertOk()->assertStructuredContentPath('description', '0');
    }

    public function test_empty_objects_reach_the_validator_as_they_were_sent(): void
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

        (new NarviServer($transport))->handle('{"jsonrpc": "2.0", "id": 1, "method": "tools/call", "params": {"name": "save_site", "arguments": {
            "revision": 0,
            "header": [{"id": "a", "type": "core/section", "version": 1, "props": {}, "children": []}],
            "footer": [{"id": "a", "type": "core/section", "version": 1, "props": {}, "children": []}]
        }}}');

        $this->assertTrue(json_decode($transport->sent)->result->structuredContent->ok);
        $this->assertEquals((object) [], Site::current()->header[0]->props);
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        NarviServer::tool(SaveSite::class, ['revision' => 0, 'name' => 'Oak', 'dry_run' => true])
            ->assertOk()
            ->assertStructuredContent(['ok' => true, 'dry_run' => true, 'action' => 'update', 'changed' => ['name'], 'revision' => 0, 'filled' => [], 'wrapped' => [], 'warnings' => []]);

        $this->assertDatabaseEmpty('settings');
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    #[DataProvider('refusedArguments')]
    public function test_a_bad_argument_writes_nothing(array $arguments, string $file, string $path, string $rule): void
    {
        NarviServer::tool(SaveSite::class, ['revision' => 0, ...$arguments])
            ->assertHasErrors()
            ->assertStructuredContentCount(1, 'violations')
            ->assertStructuredContentPaths(['ok' => false, 'violations.0.file' => $file, 'violations.0.path' => $path, 'violations.0.rule' => $rule]);

        $this->assertDatabaseEmpty('settings');
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string, string}>
     */
    public static function refusedArguments(): array
    {
        return [
            'nothing to change' => [['dry_run' => false], 'arguments', '', 'argument'],
            'no revision' => [['name' => 'Oak', 'revision' => null], 'arguments', '/revision', 'argument'],
            'revision as text' => [['name' => 'Oak', 'revision' => '0'], 'arguments', '/revision', 'argument'],
            'misspelt' => [['name' => 'Oak', 'dryRun' => true], 'arguments', '/dryRun', 'argument'],
            'no name' => [['name' => null], 'arguments', '/name', 'argument'],
            'language' => [['name' => 'Oak', 'language' => 'en_US'], 'arguments', '/language', 'argument'],
            'NUL' => [['description' => "a\0"], 'arguments', '/description', 'argument'],
            'header' => [['name' => 'Oak', 'header' => [self::heading(9)]], 'header', '/0/props/level', 'enum'],
            'footer' => [['footer' => null], 'footer', '', 'type'],
        ];
    }

    private static function heading(int $level = 2): object
    {
        return (object) ['id' => 'title', 'type' => 'core/heading', 'version' => 1, 'props' => (object) ['text' => 'Oak', 'level' => $level], 'children' => []];
    }
}
