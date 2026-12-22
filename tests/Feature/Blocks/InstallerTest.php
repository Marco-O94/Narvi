<?php

namespace Tests\Feature\Blocks;

use App\Models\Page;
use App\Site;
use Closure;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\InstallsBlocks;
use Tests\TestCase;
use Throwable;

class InstallerTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    public function test_a_valid_composite_is_installed_and_seen_at_once(): void
    {
        $page = [self::pageBlock('site/title')];
        $this->assertSame('reference', $this->app->make(PageValidator::class)->check($page)[0]->rule);

        $this->assertSame([], $this->install(['site/title' => self::composite('site/title')]));

        $this->assertSame(['site/title/block.json', 'site/title/fixtures.json'], array_keys($this->installedFiles()));
        $this->assertTrue($this->app->make(BlockRegistry::class)->blocks['site/title']->installed);
        $this->assertFalse($this->app->make(BlockRegistry::class)->blocks['core/heading']->installed);
        $this->assertSame([], $this->app->make(PageValidator::class)->check($page));
    }

    public function test_the_blocks_of_one_package_may_use_each_other(): void
    {
        $this->assertSame([], $this->install([
            'site/hero' => self::composite('site/hero', ['tree' => self::tree('site/title')]),
            'site/title' => self::composite('site/title'),
        ]));
    }

    public function test_a_dry_run_installs_nothing(): void
    {
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/title' => self::composite('site/title')], dryRun: true));
        $this->assertSame([], $this->installedFiles());
    }

    /**
     * @param  array<string, array<string, string>>  $blocks
     * @param  list<string>  $expected
     */
    #[DataProvider('refusedBlocks')]
    public function test_a_refused_block_changes_nothing(array $blocks, array $expected): void
    {
        // One valid block with it: a package is installed whole or not at all.
        $violations = $this->install(['site/valid' => self::composite('site/valid'), ...$blocks]);

        $this->assertSame($expected, self::summary($violations));
        $this->assertSame([], $this->installedFiles());
        $this->assertSame([], glob("$this->installed/.staging-*"));
    }

    /**
     * @return array<string, array{array<string, array<string, string>>, list<string>}>
     */
    public static function refusedBlocks(): array
    {
        $primitive = json_decode(self::composite('site/code')['block.json'], true);
        unset($primitive['tree']);
        $primitive['kind'] = 'primitive';

        return [
            'a primitive' => [
                ['site/code' => ['block.json' => (string) json_encode($primitive), 'fixtures.json' => self::composite('site/code')['fixtures.json']]],
                ['site/code/block.json /kind [kind]'],
            ],
            'the core namespace' => [
                ['core/title' => self::composite('core/title')],
                ['core/title/block.json /type [namespace]'],
            ],
            'a shipped block' => [
                ['core/heading' => self::composite('core/heading')],
                ['core/heading/block.json /type [shipped]'],
            ],
            'a type that is a path' => [
                ['../../evil' => self::composite('site/title')],
                ['block.json /type [pattern]'],
            ],
            'a manifest of another type' => [
                ['site/title' => self::composite('site/other')],
                ['site/title/block.json /type [directory]'],
            ],
            'a manifest of another namespace' => [
                ['site/title' => self::composite('acme/title')],
                ['site/title/block.json /type [namespace]'],
            ],
            'an unknown reference' => [
                ['site/title' => self::composite('site/title', ['tree' => self::tree('site/missing')])],
                ['site/title/block.json /tree/type [reference]'],
            ],
            'a tree that a fixture breaks' => [
                ['site/title' => self::composite('site/title', ['tree' => self::tree('core/heading', ['text' => ['$bind' => 'text'], 'level' => 9])])],
                ['site/title/block.json /tree/props/level [enum]'],
            ],
            'a missing file' => [
                ['site/title' => ['block.json' => self::composite('site/title')['block.json']]],
                ['site/title/fixtures.json  [file]'],
            ],
            'a file over the size limit' => [
                ['site/title' => ['fixtures.json' => str_repeat(' ', 262_145)] + self::composite('site/title')],
                ['site/title/fixtures.json  [file]'],
            ],
            'a number no page could be sent with' => [
                ['site/title' => ['fixtures.json' => '[{"name": "default", "props": {"text": 1e999}}]'] + self::composite('site/title')],
                ['site/title/fixtures.json  [json]'],
            ],
        ];
    }

    public function test_a_cycle_through_an_installed_block_is_refused(): void
    {
        $this->install(['site/title' => self::composite('site/title')]);
        $this->install(['site/hero' => self::composite('site/hero', ['tree' => self::tree('site/title')])]);
        $before = $this->installedFiles();

        $violations = $this->install(['site/title' => self::composite('site/title', ['tree' => self::tree('site/hero')])]);

        $this->assertContains('site/title/block.json /tree [cycle]', self::summary($violations));
        $this->assertSame($before, $this->installedFiles());
    }

    public function test_a_block_is_replaced(): void
    {
        $this->install(['site/title' => self::composite('site/title')]);

        $this->assertSame([], $this->install(['site/title' => self::composite('site/title', ['title' => 'New title'])]));
        $this->assertSame('New title', $this->app->make(BlockRegistry::class)->blocks['site/title']->title);
        $this->assertCount(2, $this->installedFiles());
    }

    public function test_a_replacement_that_breaks_another_block_or_a_page_is_refused(): void
    {
        $this->install(['site/title' => self::composite('site/title')]);
        Page::factory()->draft()->create(['path' => '/broken', 'blocks' => [self::pageBlock('site/missing')]]);
        Page::factory()->draft()->create(['path' => '/team', 'blocks' => [self::pageBlock('site/title')]]);
        $renamed = ['site/title' => self::composite('site/title', [
            'props' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['label'],
                'properties' => ['label' => ['type' => 'string', 'minLength' => 1, 'description' => 'The title.']],
            ],
            'tree' => self::tree('core/heading', ['text' => ['$bind' => 'label'], 'level' => 1]),
        ], [['name' => 'default', 'props' => ['label' => 'Hello']]])];

        Site::current()->save(['header' => [self::pageBlock('site/title')]]);

        // The page that was already broken is not the fault of this block.
        $this->assertSame(['header', 'page /team'], array_values(array_unique(array_column($this->install($renamed), 'file'))));

        $this->install(['site/hero' => self::composite('site/hero', ['tree' => self::tree('site/title')])]);
        $this->assertSame(['site/hero/block.json'], array_values(array_unique(array_column($this->install($renamed), 'file'))));
        $this->assertSame('Page title', $this->app->make(BlockRegistry::class)->blocks['site/title']->title);
        $this->assertStringContainsString('"text"', $this->installedFiles()['site/title/block.json']);
    }

    public function test_blocks_stored_by_the_same_change_are_checked_with_the_new_blocks(): void
    {
        $installer = $this->app->make(Installer::class);
        $title = ['site/title' => self::composite('site/title')];

        $this->assertSame(['page /0/props/text [minLength]'], self::summary($installer->install($title, pending: ['page' => [self::pageBlock('site/title', ['text' => ''])]])));
        $this->assertSame([], $this->installedFiles());

        $this->assertSame([], $installer->install($title, pending: ['page' => [self::pageBlock('site/title')]]));
        $this->assertCount(2, $this->installedFiles());
    }

    public function test_the_change_that_stores_blocks_runs_before_the_files_move_and_can_stop_them(): void
    {
        $installer = $this->app->make(Installer::class);
        $title = ['site/title' => self::composite('site/title')];
        $calls = 0;
        $commit = function (array $violations) use (&$calls): Closure {
            return function (BlockRegistry $current) use ($violations, &$calls): array {
                $calls++;
                $this->assertArrayNotHasKey('site/title', $current->blocks);
                $this->assertSame([], glob("$this->installed/site/*"));

                return $violations;
            };
        };

        $installer->install($title, dryRun: true, commit: $commit([]));
        $installer->install(['site/title' => self::composite('site/title', ['tree' => self::tree('site/missing')])], commit: $commit([]));
        $this->assertSame(0, $calls);

        $refusal = [new Violation('arguments', '/path', 'argument', 'Taken.')];
        $this->assertSame($refusal, $installer->install($title, commit: $commit($refusal)));
        $this->assertSame([], $this->installedFiles());

        try {
            $installer->install($title, commit: fn () => throw new RuntimeException('Stored nothing.'));
            $this->fail('The exception did not come out.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Stored nothing.', $exception->getMessage());
        }
        $this->assertSame([], $this->installedFiles());

        $this->assertSame([], $installer->install($title, commit: $commit([])));
        $this->assertSame(2, $calls);
        $this->assertCount(2, $this->installedFiles());
    }

    public function test_a_replacement_that_makes_a_page_too_large_is_refused(): void
    {
        $this->install(['site/title' => self::composite('site/title')]);
        Page::factory()->create(['path' => '/long', 'blocks' => [self::pageBlock('site/title', ['text' => str_repeat('a', 100_000)])]]);
        $tree = self::tree('core/section', []);
        $tree['children'] = array_fill(0, 11, self::tree('core/heading', ['text' => ['$bind' => 'text'], 'level' => 1]));

        $this->assertSame(['page /long /0 [size]'], self::summary($this->install(['site/title' => self::composite('site/title', ['tree' => $tree])])));
        $this->assertSame('core/heading', $this->app->make(BlockRegistry::class)->blocks['site/title']->tree->type);
    }

    public function test_the_first_install_holds_the_lock_and_survives_another_that_creates_the_directory(): void
    {
        $files = new class($this->installed) extends Filesystem
        {
            public ?bool $locked = null;

            public function __construct(private string $installed) {}

            // As if the other process created it right after this answer.
            public function isDirectory($directory): bool
            {
                return $directory !== $this->installed && parent::isDirectory($directory);
            }

            public function put($path, $contents, $lock = false): int|bool
            {
                $handle = fopen("$this->installed/.lock", 'c');
                $this->locked = $handle !== false && ! flock($handle, LOCK_EX | LOCK_NB);

                return parent::put($path, $contents, $lock);
            }
        };
        $installer = new Installer(base_path('blocks'), $this->installed, fn (): array => [], fn () => null, Log::getLogger(), $files);

        $this->assertSame([], $installer->install(['site/title' => self::composite('site/title')]));
        $this->assertTrue($files->locked);
    }

    public function test_a_failure_halfway_puts_everything_back(): void
    {
        $this->install(['site/title' => self::composite('site/title')]);
        // The second block cannot be moved into a namespace that is a file.
        File::put($this->installed.'/zeta', '');
        $before = $this->installedFiles();

        try {
            $this->install([
                'site/title' => self::composite('site/title', ['title' => 'New title']),
                'site/extra' => self::composite('site/extra'),
                'zeta/title' => self::composite('zeta/title'),
            ]);
            $this->fail('The install did not fail.');
        } catch (Throwable $exception) {
            $this->assertStringNotContainsString('did not fail', $exception->getMessage());
        }

        $this->assertSame($before, $this->installedFiles());
    }

    public function test_a_change_that_fails_after_the_blocks_moved_puts_them_back(): void
    {
        $this->install(['site/title' => self::composite('site/title'), 'site/old' => self::composite('site/old')]);
        $files = $this->installedFiles();
        $installer = $this->app->make(Installer::class);
        $free = function (): bool {
            $lock = fopen("$this->installed/.lock", 'c');

            return flock($lock, LOCK_EX | LOCK_NB);
        };

        try {
            $installer->together(function () use ($installer, $free, $files): void {
                $this->assertSame([], $installer->install(['site/title' => self::composite('site/title', ['title' => 'Other']), 'site/new' => self::composite('site/new')]));
                $this->assertSame([], $installer->remove('site/old'));
                $this->assertNotSame($files, $this->installedFiles());
                // Nobody sees the new blocks, or changes them, before the whole change is done.
                $this->assertFalse($free());

                throw new RuntimeException('The database is gone.');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('The database is gone.', $exception->getMessage());
        }

        $this->assertSame($files, $this->installedFiles());
        $this->assertSame([], glob("$this->installed/.staging-*"));
        $this->assertTrue($free());
        $this->assertArrayNotHasKey('site/new', $this->app->make(BlockRegistry::class)->blocks);
    }

    public function test_a_default_of_a_composite_reaches_its_tree(): void
    {
        $this->install(['site/action' => self::composite('site/action', [
            'props' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['text'], 'properties' => [
                'text' => ['type' => 'string', 'description' => 'The label.'],
                'variant' => ['type' => 'string', 'enum' => ['primary', 'outline'], 'default' => 'outline', 'description' => 'The look.'],
                'size' => ['type' => 'string', 'enum' => ['sm', 'md'], 'description' => 'The size.'],
            ]],
            'tree' => self::tree('core/button', ['label' => ['$bind' => 'text'], 'href' => '/', 'variant' => ['$bind' => 'variant'], 'size' => ['$bind' => 'size']]),
        ])]);
        $registry = $this->app->make(BlockRegistry::class);
        $props = fn (array $props): array => (array) $registry->expand(self::pageBlock('site/action', $props))->props;

        $this->assertSame(['label' => 'Go', 'href' => '/', 'variant' => 'outline'], $props(['text' => 'Go']));
        $this->assertSame('primary', $props(['text' => 'Go', 'variant' => 'primary'])['variant']);
    }

    public function test_a_block_in_use_is_not_removed(): void
    {
        $this->install(['site/title' => self::composite('site/title')]);
        $this->install(['site/hero' => self::composite('site/hero', ['tree' => self::tree('site/title')])]);
        $section = self::pageBlock('core/section', []);
        $section->children = [self::pageBlock('site/title')];
        $page = Page::factory()->draft()->create(['path' => '/team', 'blocks' => [$section]]);
        Site::current()->save(['footer' => [self::pageBlock('site/title')]]);
        $installer = $this->app->make(Installer::class);

        $this->assertSame([
            'site/hero/block.json /tree/type [in_use]',
            'footer /0/type [in_use]',
            'page /team /0/children/0/type [in_use]',
        ], self::summary($installer->remove('site/title')));
        $this->assertCount(4, $this->installedFiles());

        $page->delete();
        Site::current()->save(['footer' => []]);
        $this->assertSame([], $installer->remove('site/hero', dryRun: true));
        $this->assertCount(4, $this->installedFiles());

        $this->assertSame([], $installer->remove('site/hero'));
        $this->assertSame([], $installer->remove('site/title'));
        $this->assertSame([], $this->installedFiles());
        $this->assertArrayNotHasKey('site/title', $this->app->make(BlockRegistry::class)->blocks);
    }

    #[DataProvider('notInstalled')]
    public function test_only_an_installed_block_is_removed(string $type): void
    {
        $this->assertSame(['arguments /type [exists]'], self::summary($this->app->make(Installer::class)->remove($type)));
        $this->assertFileExists(base_path('blocks/core/heading/block.json'));
    }

    /**
     * @return list<array{string}>
     */
    public static function notInstalled(): array
    {
        return [['site/missing'], ['core/heading'], ['../blocks'], ['..'], ['']];
    }

    public function test_the_registry_never_lets_an_installed_block_replace_a_shipped_one(): void
    {
        foreach (['core/heading', 'core/title', 'site/title'] as $type) {
            File::makeDirectory("$this->installed/$type", recursive: true);

            foreach (self::composite($type) as $file => $content) {
                File::put("$this->installed/$type/$file", $content);
            }
        }

        $blocks = $this->app->make(BlockRegistry::class)->blocks;

        $this->assertSame('primitive', $blocks['core/heading']->kind);
        $this->assertArrayNotHasKey('core/title', $blocks);
        $this->assertArrayHasKey('site/title', $blocks);
    }

    public function test_a_shipped_block_of_any_namespace_wins_over_an_installed_one(): void
    {
        $this->install(['site/title' => self::composite('site/title')]);
        $shipped = dirname($this->installed).'/shipped';
        File::copyDirectory($this->installed, $shipped);

        $this->assertFalse(BlockRegistry::fromDirectory($shipped, Log::getLogger(), $this->installed)->blocks['site/title']->installed);
    }

    /**
     * @param  array<string, array<string, string>>  $blocks
     * @return list<Violation>
     */
    private function install(array $blocks): array
    {
        return $this->app->make(Installer::class)->install($blocks);
    }

    /**
     * @param  list<Violation>  $violations
     * @return list<string>
     */
    private static function summary(array $violations): array
    {
        return array_map(fn (Violation $violation): string => "$violation->file $violation->path [$violation->rule]", $violations);
    }
}
