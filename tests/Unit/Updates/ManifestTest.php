<?php

namespace Tests\Unit\Updates;

use App\Updates\Manifest;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ManifestTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = storage_path('framework/testing/manifest-'.bin2hex(random_bytes(4)));

        foreach (['releases/1.0.0/app/One.php', 'releases/1.0.0/app/Two.php', 'releases/1.0.0/.npmrc', 'public/index.php', 'public/favicon.ico', 'public/build/1.0.0/app.js'] as $file) {
            $this->write($file, $file);
        }

        $this->write('releases/1.0.0/manifest.json', (string) json_encode(Manifest::of($this->root, '1.0.0')));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_a_release_as_it_was_shipped_has_no_changes(): void
    {
        $this->assertSame([], Manifest::changes($this->root, '1.0.0'));
        $this->assertSame(hash('sha256', 'public/favicon.ico'), Manifest::of($this->root, '1.0.0')['public/favicon.ico']);
    }

    public function test_it_ignores_what_laravel_and_the_site_write(): void
    {
        $this->write('releases/1.0.0/bootstrap/cache/packages.php', '');
        $this->write('public/.well-known/token', '');
        $this->write('public/build/0.9.0/app.js', '');
        $this->write('releases/0.9.0/app/One.php', '');
        symlink($this->root, "$this->root/public/storage");

        $this->assertSame([], Manifest::changes($this->root, '1.0.0'));
    }

    public function test_it_finds_what_changed_what_is_gone_and_what_is_new(): void
    {
        $this->write('releases/1.0.0/app/One.php', 'edited');
        $this->write('releases/1.0.0/app/Three.php', '');
        $this->write('releases/1.0.0/vendor/bootstrap/cache/new.php', '');
        $this->write('public/favicon.ico', 'mine');
        unlink("$this->root/releases/1.0.0/app/Two.php");
        unlink("$this->root/public/build/1.0.0/app.js");
        // The same content, and yet a link can lead to something else tomorrow.
        rename("$this->root/releases/1.0.0/.npmrc", "$this->root/elsewhere");
        symlink("$this->root/elsewhere", "$this->root/releases/1.0.0/.npmrc");

        $this->assertSame([
            'public/build/1.0.0/app.js' => 'deleted',
            'public/favicon.ico' => 'changed',
            'releases/1.0.0/.npmrc' => 'changed',
            'releases/1.0.0/app/One.php' => 'changed',
            'releases/1.0.0/app/Three.php' => 'added',
            'releases/1.0.0/app/Two.php' => 'deleted',
            'releases/1.0.0/vendor/bootstrap/cache/new.php' => 'added',
        ], Manifest::changes($this->root, '1.0.0'));
    }

    public function test_it_does_not_call_a_release_without_a_manifest_unchanged(): void
    {
        $this->write('releases/1.0.0/manifest.json', 'broken');

        $this->expectExceptionMessage('is missing or cannot be read');

        Manifest::changes($this->root, '1.0.0');
    }

    private function write(string $file, string $content): void
    {
        File::ensureDirectoryExists(dirname("$this->root/$file"));
        File::put("$this->root/$file", $content);
    }
}
