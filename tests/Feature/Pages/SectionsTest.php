<?php

namespace Tests\Feature\Pages;

use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Pages\PageValidator;
use Narvi\Core\Pages\Sections;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Tests\TestCase;

class SectionsTest extends TestCase
{
    /**
     * @param  list<stdClass>  $blocks
     * @param  list<stdClass>  $stored
     * @param  list<string>  $wrapped
     */
    #[DataProvider('pages')]
    public function test_blocks_outside_a_section_get_one(array $blocks, array $stored, array $wrapped, bool $isBlank): void
    {
        $registry = $this->registry();

        $this->assertEquals([$stored, $wrapped], Sections::wrap($blocks, $registry, $isBlank));
        $this->assertEquals([$stored, []], Sections::wrap($stored, $registry, $isBlank));
    }

    /**
     * @return iterable<string, array{list<stdClass>, list<stdClass>, list<string>, bool}>
     */
    public static function pages(): iterable
    {
        foreach (json_decode((string) file_get_contents(__DIR__.'/../../fixtures/sections.json'), flags: JSON_THROW_ON_ERROR) as $case) {
            yield $case->name => [$case->blocks, $case->stored, $case->wrapped, $case->blank ?? false];
        }
    }

    public function test_a_page_that_a_section_makes_too_deep_is_refused(): void
    {
        $nested = fn (int $levels): stdClass => array_reduce(
            range(1, $levels),
            fn (?stdClass $child, int $level): stdClass => (object) ['id' => "b$level", 'type' => 'core/box', 'version' => 1, 'props' => new stdClass, 'children' => $child === null ? [] : [$child]],
        );
        $validator = new PageValidator($this->registry());

        $this->assertSame([], $validator->check([$nested(BlockRegistry::MAX_DEPTH + 1)]));
        $this->assertSame(['size'], array_column($validator->inSections([$nested(BlockRegistry::MAX_DEPTH + 1)])[2], 'rule'));
        $this->assertSame([], $validator->inSections([$nested(BlockRegistry::MAX_DEPTH)])[2]);
    }

    private function registry(): BlockRegistry
    {
        $blocks = $this->app->make(BlockRegistry::class)->blocks;

        foreach (['test/nested-section' => 'core/hero', 'test/nested-text' => 'core/text', 'test/drawing' => null, 'site/petals' => null, 'test/nested-drawing' => 'test/drawing'] as $name => $type) {
            $blocks[$name] = new BlockDefinition(
                type: $name,
                version: 1,
                kind: $type !== null ? 'composite' : ($name === 'test/drawing' ? 'markup' : 'primitive'),
                title: 'Nested',
                description: 'Starts with another block.',
                props: json_decode('{"type": "object", "additionalProperties": false}'),
                children: [],
                fixtures: [],
                tree: $type === null ? null : (object) ['type' => $type, 'version' => 1, 'props' => new stdClass, 'children' => []],
                directory: '',
            );
        }

        return new BlockRegistry($blocks);
    }
}
