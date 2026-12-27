<?php

namespace Tests\Feature\Blocks;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Narvi\Core\Blocks\Verifier;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MakeBlockTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        // Inside the project, so the components resolve the project's node_modules.
        $this->directory = 'storage/framework/testing/make-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(base_path($this->directory));

        parent::tearDown();
    }

    public function test_every_failure_is_reported_as_json(): void
    {
        // The namespace is a file, so the block directory cannot be created.
        File::ensureDirectoryExists(base_path($this->directory));
        File::put(base_path("$this->directory/core"), '');

        foreach ([['core/x', []], ["core/\xff", []], ['core/y', ['--title' => "\xff"]], ['core/z', ['--directory' => '/']]] as [$type, $options]) {
            [$exit, $result] = $this->make($type, $options);

            $this->assertSame(1, $exit);
            $this->assertFalse($result['ok']);
            $this->assertNotSame('', $result['error']);
        }

        $this->assertSame(['core'], array_values(array_diff(scandir(base_path($this->directory)) ?: [], ['.', '..'])));
    }

    public function test_a_composite_finds_primitives_in_a_directory_with_glob_characters(): void
    {
        $this->directory .= '/deep [x]';

        $this->assertSame(0, $this->make('core/first')[0]);
        [$exit, $composite] = $this->make('site/second', ['--kind' => 'composite']);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString("narvi:verify '$this->directory'", implode("\n", $composite['next']));

        $this->directory = dirname($this->directory);
    }

    public function test_generated_blocks_pass_every_check(): void
    {
        [$exit, $primitive] = $this->make('core/web-socket');

        $this->assertSame(0, $exit);
        $this->assertTrue($primitive['ok']);
        $this->assertSame('core/web-socket', $primitive['type']);
        $this->assertSame("$this->directory/core/web-socket", $primitive['directory']);
        $this->assertSame([
            "$this->directory/core/web-socket/block.json",
            "$this->directory/core/web-socket/fixtures.json",
            "$this->directory/core/web-socket/index.tsx",
        ], $primitive['files']);
        $this->assertStringContainsString("narvi:verify $this->directory", implode("\n", $primitive['next']));

        $manifest = $this->manifest('core/web-socket');
        $this->assertSame('Web Socket', $manifest['title']);
        $this->assertStringContainsString('rewrite', $manifest['description']);

        [$exit, $composite] = $this->make('site/intro', ['--kind' => 'composite', '--title' => 'Intro', '--description' => 'The opening lines of a page.']);

        $this->assertSame(0, $exit);
        $this->assertCount(2, $composite['files']);

        $manifest = $this->manifest('site/intro');
        $this->assertSame('Intro', $manifest['title']);
        $this->assertSame('The opening lines of a page.', $manifest['description']);
        $this->assertSame('core/web-socket', $manifest['tree']['type']);
        $this->assertSame(['text' => ['$bind' => 'text']], $manifest['tree']['props']);

        [$exit, $markup] = $this->make('site/drawing', ['--kind' => 'markup']);

        $this->assertSame(0, $exit);
        $this->assertCount(2, $markup['files']);
        $this->assertSame('<p class="text">{{text}}</p>', $this->manifest('site/drawing')['markup']);

        $this->assertVerified(3);
    }

    public function test_a_composite_keeps_the_children_and_optional_props_of_the_block_it_wraps(): void
    {
        $this->make('core/a-list');
        $this->make('core/item');

        $path = base_path("$this->directory/core/a-list");
        File::put("$path/block.json", (string) json_encode([
            'props' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['label' => ['type' => 'string', 'description' => 'The name of the list.']]],
            'children' => ['core/item'],
        ] + $this->manifest('core/a-list')));
        File::put("$path/fixtures.json", (string) json_encode([['name' => 'default', 'props' => (object) [], 'children' => [
            ['id' => 'a', 'type' => 'core/item', 'version' => 1, 'props' => ['text' => 'One'], 'children' => []],
        ]]]));
        File::put("$path/index.tsx", "import type { ReactNode } from 'react';\n\nexport default function List({ label, children }: { label?: string; children?: ReactNode }) {\n    return <section aria-label={label}>{children}</section>;\n}\n");

        $this->make('site/menu', ['--kind' => 'composite']);

        $this->assertSame(
            [['type' => 'core/item', 'version' => 1, 'props' => ['text' => 'One'], 'children' => []]],
            $this->manifest('site/menu')['tree']['children'],
        );
        $this->assertVerified(3);
    }

    public function test_a_composite_wraps_a_core_block_rather_than_one_of_another_namespace(): void
    {
        $this->make('acme/first');
        $this->make('core/text');
        $this->make('site/intro', ['--kind' => 'composite']);

        $this->assertSame('core/text', $this->manifest('site/intro')['tree']['type']);
    }

    public function test_a_composite_needs_an_existing_block(): void
    {
        [$exit, $result] = $this->make('site/intro', ['--kind' => 'composite']);

        $this->assertSame(1, $exit);
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('Create one first', $result['error']);
        $this->assertDirectoryDoesNotExist(base_path($this->directory));
    }

    public function test_an_existing_block_is_not_overwritten(): void
    {
        $this->make('core/text');
        File::put(base_path("$this->directory/core/text/index.tsx"), 'mine');

        [$exit, $result] = $this->make('core/text');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('already exists', $result['error']);
        $this->assertSame('mine', File::get(base_path("$this->directory/core/text/index.tsx")));
    }

    /**
     * @param  array<string, string>  $options
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_writes_nothing(string $type, array $options, string $error): void
    {
        [$exit, $result] = $this->make($type, $options);

        $this->assertSame(1, $exit);
        $this->assertSame(['ok', 'error'], array_keys($result));
        $this->assertStringContainsString($error, $result['error']);
        $this->assertDirectoryDoesNotExist(base_path($this->directory));
    }

    /**
     * @return array<string, array{string, array<string, string>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'no namespace' => ['heading', [], 'type'],
            'path traversal' => ['core/../../x', [], 'type'],
            'uppercase' => ['core/Heading', [], 'type'],
            'kind' => ['core/heading', ['--kind' => 'widget'], 'widget'],
            'short description' => ['core/heading', ['--description' => 'Short'], 'description'],
            'long title' => ['core/heading', ['--title' => str_repeat('a', 61)], 'title'],
        ];
    }

    public function test_without_json_it_prints_the_next_steps(): void
    {
        $this->assertSame(0, Artisan::call('narvi:make:block', ['type' => 'core/text', '--directory' => $this->directory]));
        $this->assertStringContainsString("narvi:verify $this->directory", Artisan::output());
    }

    /**
     * @param  array<string, string>  $options
     * @return array{int, array<string, mixed>}
     */
    private function make(string $type, array $options = []): array
    {
        $exit = Artisan::call('narvi:make:block', ['type' => $type, '--directory' => $this->directory, '--json' => true, ...$options]);

        return [$exit, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)];
    }

    /**
     * @return array<string, mixed>
     */
    private function manifest(string $type): array
    {
        return json_decode(File::get(base_path("$this->directory/$type/block.json")), true, flags: JSON_THROW_ON_ERROR);
    }

    private function assertVerified(int $blocks): void
    {
        $report = (new Verifier(base_path()))->verify(base_path($this->directory));

        $this->assertSame([], $report->violations, (string) json_encode($report));
        $this->assertSame([], $report->skipped);
        $this->assertCount($blocks, $report->blocks);
    }
}
