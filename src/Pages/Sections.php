<?php

namespace Narvi\Core\Pages;

use Narvi\Core\Blocks\BlockRegistry;
use stdClass;

/**
 * Gives a section to the blocks of a page that stand outside one: only a section sets the width of the page and the space at
 * its sides. The page builder of the panel does the same, held to it by tests/fixtures/sections.json.
 */
final class Sections
{
    private const string TYPE = 'core/section';

    /**
     * Blocks that follow each other share one section. Doing it twice changes nothing.
     *
     * @param  list<stdClass>  $blocks  that passed PageValidator::storable()
     * @return array{list<stdClass>, list<string>} the blocks, and the ids of the sections that were added
     */
    public static function wrap(array $blocks, BlockRegistry $registry): array
    {
        $section = $registry->blocks[self::TYPE] ?? null;
        $wrapped = [];
        $added = [];
        $taken = self::ids($blocks);
        $current = null;

        foreach ($blocks as $block) {
            if ($section === null || ! self::isLoose($block, $registry)) {
                $wrapped[] = $block;
                $current = null;

                continue;
            }

            if ($current === null) {
                $current = (object) [
                    'id' => self::freeId($block->id, $taken),
                    'type' => self::TYPE,
                    'version' => $section->version,
                    'props' => new stdClass,
                    'children' => [],
                ];
                $wrapped[] = $current;
                $taken[] = $added[] = $current->id;
            }

            $current->children[] = $block;
        }

        return [$wrapped, $added];
    }

    /**
     * Whether a block is neither a section nor a composite that starts with one. An unknown block may be either.
     */
    private static function isLoose(stdClass $block, BlockRegistry $registry): bool
    {
        $type = $block->type;

        // Counted, because a composite that contains itself has no end. PageValidator reports it.
        for ($depth = 0; $depth <= BlockRegistry::MAX_DEPTH; $depth++) {
            $definition = $registry->blocks[$type] ?? null;

            if ($definition === null || $type === self::TYPE) {
                return false;
            }

            if ($definition->tree === null) {
                return true;
            }

            $type = $definition->tree->type;
        }

        return false;
    }

    /**
     * @param  list<string>  $taken
     */
    private static function freeId(string $first, array $taken): string
    {
        $id = substr("section-$first", 0, 64);

        for ($number = 2; in_array($id, $taken, true); $number++) {
            $id = substr("section-$first", 0, 64 - strlen("-$number"))."-$number";
        }

        return $id;
    }

    /**
     * @param  list<stdClass>  $blocks
     * @return list<string>
     */
    private static function ids(array $blocks): array
    {
        return array_merge([], ...array_map(fn (stdClass $block): array => [$block->id, ...self::ids($block->children)], $blocks));
    }
}
