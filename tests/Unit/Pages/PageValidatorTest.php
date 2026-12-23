<?php

namespace Tests\Unit\Pages;

use Illuminate\Filesystem\Filesystem;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

class PageValidatorTest extends TestCase
{
    private string $directory;

    private AbstractLogger $log;

    private BlockRegistry $registry;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/narvi-pages-'.bin2hex(random_bytes(6));

        $this->block('demo/title', ['text' => ['type' => 'string', 'minLength' => 3], 'size' => ['type' => 'number']]);
        $this->block('demo/box', children: ['demo/title', 'demo/box']);
        $this->block('demo/intro', ['text' => ['type' => 'string']], tree: [
            'type' => 'demo/box', 'version' => 1, 'props' => (object) [], 'children' => [
                ['type' => 'demo/title', 'version' => 1, 'props' => ['text' => ['$bind' => 'text']], 'children' => []],
            ],
        ]);

        $this->log = new class extends AbstractLogger
        {
            /** @var list<string> */
            public array $messages = [];

            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->messages[] = (string) $message;
            }
        };
        $this->registry = BlockRegistry::fromDirectory($this->directory, $this->log);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->directory);
    }

    public function test_a_valid_page_has_no_violations(): void
    {
        $this->assertSame([], $this->check([]));
        $this->assertSame([], $this->check([
            self::node('a', 'demo/box', children: [self::node('b', 'demo/title', ['text' => 'A literal \u0000 and \\\\u0000'])]),
            self::node('c', 'demo/intro', ['text' => 'Hello']),
        ]));
        $this->assertSame([], $this->log->messages);
    }

    /**
     * @param  list<array{string, string}>  $expected
     */
    #[DataProvider('invalidPages')]
    public function test_an_invalid_page_is_refused(mixed $blocks, array $expected): void
    {
        $violations = $this->check($blocks);

        $this->assertSame($expected, array_map(fn (Violation $violation): array => [$violation->path, $violation->rule], $violations));
        $this->assertSame(['page'], array_unique(array_column($violations, 'file')));
    }

    /**
     * @return iterable<string, array{mixed, list<array{string, string}>}>
     */
    public static function invalidPages(): iterable
    {
        $title = self::node('a', 'demo/title', ['text' => 'Hello']);

        yield 'not a list' => [(object) [], [['', 'type']]];
        yield 'props missing' => [[array_diff_key($title, ['props' => 0])], [['/0', 'required']]];
        yield 'unknown type' => [[self::node('a', 'demo/nope')], [['/0/type', 'reference']]];
        yield 'invalid props' => [[$title, self::node('b', 'demo/title', ['text' => 'x'])], [['/1/props/text', 'minLength']]];
        yield 'wrong version' => [[[...$title, 'version' => 2]], [['/0/version', 'version']]];
        yield 'child not accepted' => [
            [self::node('b', 'demo/box', children: [self::node('a', 'demo/intro', ['text' => 'Hello'])])],
            [['/0/children/0/type', 'children']],
        ];
        yield 'duplicate ids at different depths' => [
            [$title, self::node('b', 'demo/box', children: [self::node('c', 'demo/box', children: [$title])])],
            [['/1/children/0/children/0/id', 'unique']],
        ];
        yield 'too many blocks' => [
            array_map(fn (int $index): array => self::node("b$index", 'demo/title', ['text' => 'Hello']), range(1, 201)),
            [['', 'maxItems']],
        ];
        yield 'a composite expanding to something invalid' => [[self::node('a', 'demo/intro', ['text' => 'x'])], [['/0', 'minLength']]];
        yield 'a NUL after more backslashes than a regular expression can count' => [
            [self::node('a', 'demo/title', ['text' => str_repeat('\\', 200_000)."\0"])], [['', 'storage']],
        ];
        yield 'a NUL after an escaped backslash' => [[self::node('a', 'demo/title', ['text' => "\\\0"])], [['', 'storage']]];
        yield 'text PostgreSQL cannot store' => [[self::node('a', 'demo/title', ['text' => "Hello\0"])], [['', 'storage']]];
    }

    public function test_all_the_blocks_of_a_page_share_one_limit(): void
    {
        $boxes = json_encode(array_fill(0, 98, ['type' => 'demo/box', 'version' => 1, 'props' => (object) [], 'children' => []]));
        $big = json_decode('{"type": "demo/box", "version": 1, "props": {}, "children": '.$boxes.'}');
        $this->registry = new BlockRegistry([...$this->registry->blocks, 'demo/big' => new BlockDefinition(
            type: 'demo/big',
            version: 1,
            kind: 'composite',
            title: 'Big',
            description: 'One hundred blocks, itself included.',
            props: json_decode('{"type": "object", "additionalProperties": false}'),
            children: [],
            fixtures: [],
            tree: $big,
            directory: '',
        )]);
        $page = array_map(fn (int $index): array => self::node("b$index", 'demo/big'), range(0, 51));

        $this->assertSame([], $this->check(array_slice($page, 0, 50)));
        // Each one over the limit is named, because the public site leaves out only the blocks that are.
        $this->assertSame([['/50', 'size'], ['/51', 'size']], array_map(
            fn (Violation $violation): array => [$violation->path, $violation->rule],
            $this->check($page),
        ));
    }

    public function test_a_text_repeated_by_a_composite_counts_each_time(): void
    {
        $title = ['type' => 'demo/title', 'version' => 1, 'props' => ['text' => ['$bind' => 'text']], 'children' => []];
        $this->block('demo/echo', ['text' => ['type' => 'string']], tree: [
            'type' => 'demo/box', 'version' => 1, 'props' => (object) [], 'children' => array_fill(0, 20, $title),
        ]);
        $this->registry = BlockRegistry::fromDirectory($this->directory, $this->log);
        $page = [
            self::node('a', 'demo/echo', ['text' => str_repeat('a', 50_000)]),
            self::node('b', 'demo/title', ['text' => 'Hello']),
            self::node('c', 'demo/title', ['text' => str_repeat('a', 50_000)]),
            self::node('d', 'demo/title', ['text' => 'Hello']),
        ];

        $this->assertSame([], $this->check(array_slice($page, 0, 2)));
        $this->assertSame([['/2', 'size'], ['/3', 'size']], array_map(
            fn (Violation $violation): array => [$violation->path, $violation->rule],
            $this->check($page),
        ));
    }

    public function test_a_block_nested_too_deep_does_not_hide_the_ones_after_it(): void
    {
        $deep = self::node('d', 'demo/box');

        for ($level = 0; $level < 65; $level++) {
            $deep = self::node("d$level", 'demo/box', children: [$deep]);
        }

        $this->assertSame(['size', 'reference'], array_column($this->check([$deep, self::node('a', 'demo/nope')]), 'rule'));
    }

    public function test_a_draft_has_the_limits_also_in_what_is_not_installed_or_not_valid(): void
    {
        $long = str_repeat('a', BlockRegistry::MAX_BYTES);
        $deep = self::node('d', 'demo/nope');

        for ($level = 0; $level < 65; $level++) {
            $deep = self::node("d$level", 'demo/nope', children: [$deep]);
        }

        $many = fn (string $id): array => self::node($id, 'demo/nope', children: array_map(
            fn (int $index): array => self::node("$id-$index", 'demo/nope'),
            range(1, 199),
        ));

        foreach ([
            'props' => [self::node('a', 'demo/nope', ['text' => $long])],
            'props inside' => [self::node('a', 'demo/nope', children: [self::node('b', 'demo/title', ['text' => $long])])],
            'props of a composite that is not expanded' => [self::node('a', 'demo/intro', ['nope' => $long])],
            'depth' => [$deep],
            'number' => array_map(fn (int $index): array => $many("m$index"), range(1, 26)),
        ] as $name => $blocks) {
            $this->assertSame(['size'], array_unique(array_column($this->storable($blocks), 'rule')), $name);
        }

        $this->assertSame([], $this->storable([$many('a'), self::node('b', 'demo/nope', ['text' => 'Hello'])]));
    }

    public function test_a_version_written_as_a_decimal_is_the_same_version(): void
    {
        $blocks = json_decode('[{"id": "a", "type": "demo/box", "version": 1.0, "props": {}, "children": []}]');

        $this->assertSame([], (new PageValidator($this->registry))->check($blocks));
    }

    public function test_a_number_that_overflows_is_refused(): void
    {
        $blocks = json_decode('[{"id": "a", "type": "demo/title", "version": 1, "props": {"text": "Hello", "size": 1e999}, "children": []}]');

        $this->assertSame(['storage'], array_column((new PageValidator($this->registry))->check($blocks), 'rule'));
    }

    public function test_an_invalid_block_directory_is_logged_and_left_out(): void
    {
        $this->block('demo/broken');
        unlink($this->directory.'/demo/broken/fixtures.json');
        rename($this->directory.'/demo/title', $this->directory.'/demo/moved');

        $registry = BlockRegistry::fromDirectory($this->directory, $this->log);

        $this->assertSame(['demo/box', 'demo/intro'], array_keys($registry->blocks));
        $this->assertCount(2, $this->log->messages);
    }

    /**
     * @return list<Violation>
     */
    private function check(mixed $blocks): array
    {
        return (new PageValidator($this->registry))->check(json_decode((string) json_encode($blocks)));
    }

    /**
     * @return list<Violation>
     */
    private function storable(mixed $blocks): array
    {
        return (new PageValidator($this->registry))->storable(json_decode((string) json_encode($blocks)));
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  list<array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private static function node(string $id, string $type, array $props = [], array $children = []): array
    {
        return ['id' => $id, 'type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => $children];
    }

    /**
     * @param  array<string, array<string, mixed>>  $props
     * @param  list<string>  $children
     * @param  array<string, mixed>|null  $tree
     */
    private function block(string $type, array $props = [], array $children = [], ?array $tree = null): void
    {
        $directory = "$this->directory/$type";
        mkdir($directory, recursive: true);

        file_put_contents("$directory/block.json", json_encode([
            'contract' => 1,
            'type' => $type,
            'version' => 1,
            'kind' => $tree === null ? 'primitive' : 'composite',
            'title' => 'Demo',
            'description' => 'A block for these tests.',
            'props' => [
                'type' => 'object',
                'additionalProperties' => false,
                'properties' => (object) array_map(fn (array $prop): array => [...$prop, 'description' => 'A prop.'], $props),
            ],
            'children' => $children,
            ...($tree === null ? [] : ['tree' => $tree]),
        ]));
        file_put_contents("$directory/fixtures.json", json_encode([['name' => 'default', 'props' => (object) []]]));

        if ($tree === null) {
            file_put_contents("$directory/index.tsx", 'export default () => null;');
        }
    }
}
