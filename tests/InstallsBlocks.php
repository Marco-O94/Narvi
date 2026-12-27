<?php

namespace Tests;

use Illuminate\Support\Facades\File;

/**
 * Keeps the blocks a test installs away from those of the site.
 */
trait InstallsBlocks
{
    private string $installed;

    protected function setUpInstallsBlocks(): void
    {
        $storage = storage_path('framework/testing/storage-'.bin2hex(random_bytes(4)));
        $this->installed = "$storage/app/blocks";

        File::ensureDirectoryExists($this->installed);
        $this->app->useStoragePath($storage);
    }

    protected function tearDownInstallsBlocks(): void
    {
        File::deleteDirectory(dirname($this->installed, 2));
    }

    /**
     * The files under the directory of the installed blocks, by path, without the lock.
     *
     * @return array<string, string>
     */
    private function installedFiles(): array
    {
        $files = [];

        foreach (File::allFiles($this->installed, hidden: true) as $file) {
            $files[$file->getRelativePathname()] = $file->getContents();
        }

        unset($files['.lock']);
        ksort($files);

        return $files;
    }

    /**
     * The markup block of tests/fixtures/markup.
     *
     * @param  array<string, mixed>  $manifest  what to change in it
     * @return array{'block.json': string, 'fixtures.json': string}
     */
    private static function markup(array $manifest = []): array
    {
        $directory = base_path('tests/fixtures/markup/site/growth-ring');

        return [
            'block.json' => (string) json_encode([...(array) json_decode((string) file_get_contents("$directory/block.json")), ...$manifest]),
            'fixtures.json' => (string) file_get_contents("$directory/fixtures.json"),
        ];
    }

    /**
     * A markup block of tests/fixtures/markup with a button, an image of its style and two places for blocks.
     *
     * @return array{'block.json': string, 'fixtures.json': string}
     */
    private static function cover(): array
    {
        $directory = base_path('tests/fixtures/markup/site/photo-cover');

        return [
            'block.json' => (string) file_get_contents("$directory/block.json"),
            'fixtures.json' => (string) file_get_contents("$directory/fixtures.json"),
        ];
    }

    /**
     * The block with code of tests/fixtures/sent.
     *
     * @param  array<string, mixed>  $manifest  what to change in it
     * @return array{'block.json': string, 'fixtures.json': string, 'index.tsx': string}
     */
    private static function code(array $manifest = [], ?string $code = null): array
    {
        $directory = base_path('tests/fixtures/sent/site/counter');

        return [
            'block.json' => (string) json_encode([...(array) json_decode((string) file_get_contents("$directory/block.json")), ...$manifest]),
            'fixtures.json' => (string) file_get_contents("$directory/fixtures.json"),
            'index.tsx' => $code ?? (string) file_get_contents("$directory/index.tsx"),
        ];
    }

    /**
     * A composite around core/heading, with one required prop "text".
     *
     * @param  array<string, mixed>  $manifest
     * @param  list<array<string, mixed>>|null  $fixtures
     * @return array<string, string>
     */
    private static function composite(string $type, array $manifest = [], ?array $fixtures = null): array
    {
        return [
            'block.json' => (string) json_encode([
                'contract' => 1,
                'type' => $type,
                'version' => 1,
                'kind' => 'composite',
                'title' => 'Page title',
                'description' => 'The main title of a page.',
                'props' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['text'],
                    'properties' => ['text' => ['type' => 'string', 'minLength' => 1, 'description' => 'The title.']],
                ],
                'children' => [],
                'tree' => self::tree('core/heading', ['text' => ['$bind' => 'text'], 'level' => 1]),
                ...$manifest,
            ]),
            'fixtures.json' => (string) json_encode($fixtures ?? [['name' => 'default', 'props' => ['text' => 'Hello']]]),
        ];
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private static function tree(string $type, array $props = ['text' => ['$bind' => 'text']]): array
    {
        return ['type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => []];
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  list<object>  $children
     */
    private static function pageBlock(string $type, array $props = ['text' => 'Team'], array $children = []): object
    {
        return (object) ['id' => 'a', 'type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => $children];
    }
}
