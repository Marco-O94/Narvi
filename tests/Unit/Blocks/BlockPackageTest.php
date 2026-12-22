<?php

namespace Tests\Unit\Blocks;

use Closure;
use Illuminate\Filesystem\Filesystem;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockPackage;
use Narvi\Core\Blocks\InvalidBlock;
use Narvi\Core\Blocks\Violation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use ZipArchive;

class BlockPackageTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = (string) tempnam(sys_get_temp_dir(), 'narvi');
    }

    protected function tearDown(): void
    {
        unlink($this->path);
    }

    public function test_it_reads_the_files_of_each_block(): void
    {
        $this->zip(function (ZipArchive $zip): void {
            $zip->addFromString('site/a/block.json', '{"a": 1}');
            $zip->addFromString('site/a/fixtures.json', '[]');
            $zip->addFromString('acme/b/block.json', '');
        });

        $this->assertSame([
            'site/a' => ['block.json' => '{"a": 1}', 'fixtures.json' => '[]'],
            'acme/b' => ['block.json' => ''],
        ], BlockPackage::read($this->path));
    }

    public function test_it_reads_what_it_wrote_even_when_it_compresses_very_well(): void
    {
        $directory = sys_get_temp_dir().'/narvi-package-'.bin2hex(random_bytes(6));
        mkdir($directory);
        file_put_contents("$directory/block.json", '{}');
        file_put_contents("$directory/fixtures.json", str_repeat('a', 200_000));

        try {
            BlockPackage::write($this->path, [new BlockDefinition(
                type: 'site/a', version: 1, kind: 'composite', title: '', description: '', props: new stdClass,
                children: [], fixtures: [], tree: null, directory: $directory, installed: true,
            )]);
        } finally {
            (new Filesystem)->deleteDirectory($directory);
        }

        $this->assertSame(['site/a' => ['block.json' => '{}', 'fixtures.json' => str_repeat('a', 200_000)]], BlockPackage::read($this->path));
    }

    /**
     * @param  Closure(ZipArchive): mixed  $build
     */
    #[DataProvider('refusedPackages')]
    public function test_it_refuses(Closure $build, string $rule, string $file = 'package'): void
    {
        $this->zip(function (ZipArchive $zip) use ($build): void {
            $zip->addFromString('site/valid/block.json', '{}');
            $build($zip);
        });

        $violation = $this->violations()[0];
        $this->assertSame([$file, $rule], [$violation->file, $violation->rule]);
    }

    /**
     * @return iterable<string, array{0: Closure(ZipArchive): mixed, 1: string, 2?: string}>
     */
    public static function refusedPackages(): iterable
    {
        $names = [
            '../site/a/block.json', 'site/../block.json', 'site/a/../../../block.json', '/site/a/block.json', '/etc/passwd',
            'C:\site\a\block.json', 'site\a\block.json', 'site/a/index.tsx', 'site/a/index.js', 'site/a/index.mjs', 'site/a/block.json.js', 'site/a/evil.php', 'site/a/block.json/x', 'site/a/',
            'block.json', 'site/block.json', 'Site/A/block.json', "site/a/block.json\n", 'x/site/a/block.json', '__MACOSX/site/._a',
        ];

        foreach ($names as $name) {
            yield 'the entry '.json_encode($name) => [
                fn (ZipArchive $zip) => str_ends_with($name, '/') ? $zip->addEmptyDir($name) : $zip->addFromString($name, '{}'),
                'entry',
            ];
        }

        yield 'a symbolic link' => [function (ZipArchive $zip): void {
            $zip->addFromString('site/a/block.json', '/etc/passwd');
            $zip->setExternalAttributesName('site/a/block.json', ZipArchive::OPSYS_UNIX, 0o120777 << 16);
        }, 'entry', 'site/a/block.json'];

        yield 'too many blocks' => [function (ZipArchive $zip): void {
            for ($index = 0; $index < 100; $index++) {
                $zip->addFromString("site/a$index/block.json", '{}');
            }
        }, 'zip'];

        yield 'a highly compressed entry' => [
            fn (ZipArchive $zip) => $zip->addFromString('site/a/block.json', str_repeat(' ', 1_000_000)),
            'size',
            'site/a/block.json',
        ];

        yield 'too much content in total' => [function (ZipArchive $zip): void {
            foreach (range(1, 6) as $index) {
                $zip->addFromString("site/a$index/block.json", str_repeat(' ', 1_000_000));
                $zip->setCompressionName("site/a$index/block.json", ZipArchive::CM_STORE);
            }
        }, 'size'];

        yield 'an encrypted entry' => [function (ZipArchive $zip): void {
            $zip->addFromString('site/a/block.json', '{}');
            $zip->setEncryptionName('site/a/block.json', ZipArchive::EM_AES_256, 'secret');
        }, 'zip', 'site/a/block.json'];
    }

    public function test_it_refuses_an_entry_that_lies_about_its_size(): void
    {
        $content = str_repeat('0123456789', 100);
        $this->zip(fn (ZipArchive $zip) => $zip->addFromString('site/a/block.json', $content));
        // The size is in the local header and in the central directory.
        file_put_contents($this->path, str_replace(pack('V', strlen($content)), pack('V', 10), (string) file_get_contents($this->path), $count));

        $this->assertSame(2, $count);
        $this->assertSame('zip', $this->violations()[0]->rule);
    }

    public function test_it_refuses_the_same_entry_twice(): void
    {
        $this->zip(function (ZipArchive $zip): void {
            $zip->addFromString('site/a/block.json', '{}');
            $zip->addFromString('site/b/block.json', '{}');
        });
        // ZipArchive does not write two entries with one name.
        file_put_contents($this->path, str_replace('site/b/', 'site/a/', (string) file_get_contents($this->path)));

        $this->assertSame('entry', $this->violations()[0]->rule);
    }

    public function test_it_refuses_what_is_not_an_archive(): void
    {
        foreach (['', 'not a zip', "PK\x03\x04 cut"] as $content) {
            file_put_contents($this->path, $content);

            $this->assertSame('zip', $this->violations()[0]->rule);
        }
    }

    /**
     * @param  Closure(ZipArchive): mixed  $build
     */
    private function zip(Closure $build): void
    {
        $zip = new ZipArchive;
        $zip->open($this->path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $build($zip);
        $zip->close();
    }

    /**
     * @return non-empty-list<Violation>
     */
    private function violations(): array
    {
        try {
            BlockPackage::read($this->path);
        } catch (InvalidBlock $exception) {
            return $exception->violations;
        }

        $this->fail('The package was accepted.');
    }
}
