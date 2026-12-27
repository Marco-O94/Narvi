<?php

namespace Tests\Feature\Blocks;

use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;
use stdClass;
use Tests\TestCase;

/**
 * The builder expands composites in the browser, so that a letter is drawn at once. tests/fixtures/expand.json is what the server
 * makes of the same blocks, and resources/js/components/builder/expand.test.ts reads it.
 */
class ExpandTest extends TestCase
{
    private const string FIXTURE = __DIR__.'/../../fixtures/expand.json';

    public function test_the_fixture_of_the_builder_is_what_the_server_expands(): void
    {
        $json = json_encode($this->cases(), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";

        if (getenv('UPDATE_FIXTURES') === '1') {
            file_put_contents(self::FIXTURE, $json);
        }

        // As data: the formatter of the frontend has its own idea of the spaces.
        $this->assertJsonStringEqualsJsonFile(self::FIXTURE, $json, 'Write it again with UPDATE_FIXTURES=1 php artisan test --filter=ExpandTest, then npm run check:fix.');
    }

    /**
     * @return array{catalogue: list<array<string, mixed>>, cases: list<array<string, mixed>>}
     */
    private function cases(): array
    {
        $text = fn (mixed $value): array => ['type' => 'test/text', 'version' => 1, 'props' => ['text' => $value], 'children' => []];
        $bind = fn (string $prop): array => ['$bind' => $prop];
        $registry = new BlockRegistry([
            'test/text' => $this->block('test/text', ['text' => ['type' => 'string'], 'tone' => ['type' => 'string', 'default' => 'plain']]),
            'test/box' => $this->block('test/box', []),
            'test/card' => $this->block('test/card', [
                'title' => ['type' => 'string'],
                'note' => ['type' => 'string'],
                'size' => ['type' => 'string', 'default' => 'md'],
            ], [
                'type' => 'test/box',
                'version' => 1,
                'props' => ['size' => $bind('size'), 'items' => [['label' => $bind('title')], $bind('note'), 'fixed'], 'note' => $bind('note')],
                'children' => [$text($bind('title')), $text('Fixed')],
            ]),
            'test/pair' => $this->block('test/pair', [
                'first' => ['type' => 'string'],
                'second' => ['type' => 'string', 'default' => 'Second'],
            ], [
                'type' => 'test/box',
                'version' => 1,
                'props' => new stdClass,
                'children' => [
                    ['type' => 'test/card', 'version' => 1, 'props' => ['title' => $bind('first'), 'note' => 'Always'], 'children' => []],
                    ['type' => 'test/card', 'version' => 1, 'props' => ['title' => $bind('second'), 'size' => 'lg'], 'children' => []],
                ],
            ]),
            // Its first text is what the page can act on, and its own action holds in the tree alone.
            'test/window' => $this->block('test/window', ['press' => ['type' => 'object']], [
                'type' => 'test/panel',
                'id' => 'panel',
                'version' => 1,
                'props' => ['action' => ['do' => 'close', 'target' => 'panel']],
                'children' => [
                    ['type' => 'test/panel', 'id' => 'inner', 'version' => 1, 'props' => ['action' => $bind('press'), 'other' => ['do' => 'open', 'target' => 'inner']], 'children' => []],
                    ['type' => 'test/panel', 'version' => 1, 'props' => new stdClass, 'children' => []],
                ],
            ]),
            'test/windows' => $this->block('test/windows', [], [
                'type' => 'test/box',
                'version' => 1,
                'props' => new stdClass,
                'children' => [
                    ['type' => 'test/window', 'version' => 1, 'props' => new stdClass, 'children' => []],
                    ['type' => 'test/window', 'id' => 'second', 'version' => 1, 'props' => ['press' => ['do' => 'open', 'target' => 'second']], 'children' => []],
                ],
            ]),
            'test/places' => $this->block('test/places', [], [
                'type' => 'test/box',
                'version' => 1,
                'props' => new stdClass,
                'children' => [
                    ['type' => 'test/card', 'slot' => 'menu', 'version' => 1, 'props' => new stdClass, 'children' => []],
                    ['type' => 'test/box', 'slot' => 'body', 'version' => 1, 'props' => new stdClass, 'children' => []],
                ],
            ]),
            'test/panel' => $this->block('test/panel', [], actions: ['open', 'close']),
        ]);

        $cases = [
            'a primitive' => ['type' => 'test/text', 'props' => ['text' => 'A']],
            'a primitive with children' => ['type' => 'test/box', 'props' => new stdClass, 'children' => [
                ['type' => 'test/card', 'props' => ['title' => 'A'], 'children' => []],
            ]],
            'a default, and an optional prop left out' => ['type' => 'test/card', 'props' => ['title' => 'A']],
            'every prop given' => ['type' => 'test/card', 'props' => ['title' => 'A', 'note' => 'B', 'size' => 'sm']],
            'an action of the page, and those of the tree' => ['id' => 'a', 'type' => 'test/window', 'props' => ['press' => ['do' => 'open', 'target' => 'elsewhere']]],
            'the same composite twice inside another' => ['id' => 'a', 'type' => 'test/windows', 'props' => new stdClass],
            'a composite and its parts in the places of a markup block' => ['type' => 'test/box', 'props' => new stdClass, 'children' => [
                ['type' => 'test/card', 'slot' => 'menu', 'props' => ['title' => 'A'], 'children' => []],
                ['type' => 'test/places', 'slot' => 'side', 'props' => new stdClass, 'children' => []],
            ]],
            'a composite in a composite' => ['type' => 'test/pair', 'props' => ['first' => 'A']],
        ];

        return [
            'catalogue' => $registry->catalogue(),
            'cases' => array_map(function (string $name, array $node) use ($registry): array {
                $node += ['children' => []];

                return [
                    'name' => $name,
                    'node' => $node,
                    'expanded' => $registry->expand(json_decode(json_encode($node, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR)),
                ];
            }, array_keys($cases), $cases),
        ];
    }

    /**
     * @param  array<string, array<string, string>>  $props
     * @param  array<string, mixed>|null  $tree
     * @param  list<string>  $actions
     */
    private function block(string $type, array $props, ?array $tree = null, array $actions = []): BlockDefinition
    {
        $object = fn (mixed $value): stdClass => json_decode(json_encode($value, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);

        return new BlockDefinition(
            type: $type,
            version: 1,
            kind: $tree === null ? 'primitive' : 'composite',
            title: $type,
            description: 'For the test.',
            props: $object(['type' => 'object', 'additionalProperties' => false, 'properties' => (object) $props]),
            children: $type === 'test/box' || $type === 'test/panel' ? ['*'] : [],
            fixtures: [],
            tree: $tree === null ? null : $object($tree),
            directory: '',
            actions: $actions,
        );
    }
}
