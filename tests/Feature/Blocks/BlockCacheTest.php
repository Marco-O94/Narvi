<?php

namespace Tests\Feature\Blocks;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Mockery;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\InstallsBlocks;
use Tests\TestCase;

class BlockCacheTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    private string $shipped;

    private Repository $cache;

    private TestHandler $log;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shipped = storage_path('shipped');
        $this->cache = new Repository(new ArrayStore);
        $this->log = new TestHandler;

        File::copyDirectory(base_path('blocks/core/heading'), "$this->shipped/core/heading");
        // Not valid: the log has a line for each time the blocks are read, and none when they come from the cache.
        File::ensureDirectoryExists("$this->shipped/core/broken");
    }

    public function test_the_blocks_are_checked_once_and_come_back_the_same(): void
    {
        $first = $this->registry();
        $second = $this->registry();

        $this->assertCount(1, $this->log->getRecords());
        $this->assertSame(['core/heading'], array_keys($second->blocks));
        $this->assertEquals($first, $second);
    }

    public function test_a_changed_shipped_file_is_seen_at_once(): void
    {
        $file = "$this->shipped/core/heading/block.json";
        $changed = str_replace('"title": "Heading"', '"title": "Heeding"', File::get($file), $count);
        $this->assertSame(1, $count);
        $time = File::lastModified($file);
        $this->registry();

        // The same size and the same time, as a deploy or two changes in one second can leave them.
        File::put($file, $changed);
        touch($file, $time);

        $this->assertSame('Heeding', $this->registry()->blocks['core/heading']->title);

        File::put("$this->shipped/core/heading/extra.txt", '');
        $this->assertSame([], $this->registry()->blocks);
    }

    public function test_a_file_that_changes_while_the_blocks_are_read_is_not_kept_under_the_old_state(): void
    {
        $file = "$this->shipped/core/heading/block.json";
        $original = File::get($file);
        // The broken block comes before the heading, so its line in the log is a moment in the middle of the reading.
        $this->log = new class($file) extends TestHandler
        {
            public function __construct(private string $file)
            {
                parent::__construct();
            }

            public function write($record): void
            {
                File::put($this->file, str_replace('"title": "Heading"', '"title": "Heeding"', File::get($this->file)));
            }
        };

        $this->assertSame('Heeding', $this->registry()->blocks['core/heading']->title);

        File::put($file, $original);
        $this->log = new TestHandler;
        $this->assertSame('Heading', $this->registry()->blocks['core/heading']->title);
    }

    #[DataProvider('damagedValues')]
    public function test_a_damaged_cache_is_replaced(mixed $blocks): void
    {
        $this->registry();
        $stored = $this->cache->get('narvi.blocks');
        $this->cache->forever('narvi.blocks', is_int($blocks) ? [...$stored, 'blocks' => substr($stored['blocks'], 0, $blocks)] : $blocks);

        $this->assertSame(['core/heading'], array_keys($this->registry()->blocks));
        $this->registry();
        $this->assertCount(2, $this->log->getRecords());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function damagedValues(): iterable
    {
        yield 'half of it' => [500];
        yield 'nothing' => [0];
        yield 'not a list' => ['text'];
        yield 'another shape' => [['a' => 1]];
    }

    public function test_without_a_cache_the_blocks_come_from_the_disk(): void
    {
        $noRead = Mockery::mock(Repository::class, [new ArrayStore])->makePartial();
        $noRead->shouldReceive('get')->andThrow(new RuntimeException('No connection.'));
        $noWrite = Mockery::mock(Repository::class, [new ArrayStore])->makePartial();
        $noWrite->shouldReceive('forever')->andThrow(new RuntimeException('Disk full.'));

        foreach ([$noRead, $noWrite] as $cache) {
            $this->cache = $cache;
            $this->log->clear();

            $this->assertSame(['core/heading'], array_keys($this->registry()->blocks));
            $this->assertTrue($this->log->hasWarningThatContains('cache of the blocks does not work'));
        }
    }

    public function test_installing_replacing_and_removing_a_block_is_seen_by_every_worker(): void
    {
        $title = function (): ?string {
            // Another worker: it shares the cache and the disk, and nothing in memory.
            $this->app->forgetInstance(BlockRegistry::class);

            return ($this->app->make(BlockRegistry::class)->blocks['site/title'] ?? null)?->title;
        };
        $install = fn (string $name): array => $this->app->make(Installer::class)->install(['site/title' => self::composite('site/title', ['title' => $name])]);

        $this->assertNull($title());
        $this->assertNotNull($this->app->make(Cache::class)->get('narvi.blocks'));

        $this->assertSame([], $install('One'));
        $this->assertSame('One', $title());
        $this->assertSame([], $install('Two'));
        $this->assertSame('Two', $title());

        // Back to a state that was cached before.
        $this->assertSame([], $install('One'));
        $this->assertSame('One', $title());

        $this->assertSame([], $this->app->make(Installer::class)->remove('site/title'));
        $this->assertNull($title());
    }

    public function test_a_change_that_is_half_done_is_not_read(): void
    {
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/title' => self::composite('site/title')]));

        // Another process that replaces the block: it moved the old one away and not yet the new one in.
        $installer = Process::path($this->installed)->start([PHP_BINARY, '-r', <<<'PHP'
            $lock = fopen('.lock', 'c');
            flock($lock, LOCK_EX);
            rename('site/title', '.old');
            echo 'half';
            usleep(300_000);
            rename('.old', 'site/title');
            PHP]);
        $installer->waitUntil(fn (string $type, string $output): bool => $output === 'half');
        $this->assertDirectoryDoesNotExist("$this->installed/site/title");

        $this->app->forgetInstance(BlockRegistry::class);
        $this->assertArrayHasKey('site/title', $this->app->make(BlockRegistry::class)->blocks);
        $installer->wait();
    }

    public function test_a_public_page_does_not_check_the_blocks_again(): void
    {
        File::ensureDirectoryExists("$this->installed/site/broken");
        Log::spy();

        foreach ([1, 2] as $ignored) {
            $this->app->forgetInstance(BlockRegistry::class);
            $this->get('/nothing')->assertNotFound();
        }

        Log::shouldHaveReceived('error')->once();
    }

    private function registry(): BlockRegistry
    {
        return BlockRegistry::cached($this->cache, $this->shipped, new Logger('test', [$this->log]));
    }
}
