<?php

namespace Narvi\Core\Pages;

use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;
use stdClass;

/**
 * Gives a section to the blocks of a page that stand outside one: only a section sets the width of the page and the space at
 * its sides. The page builder of the panel does the same, held to it by tests/fixtures/sections.json.
 */
final class Sections
{
    private const string TYPE = 'core/section';

    /** The place of the content of a page in a template: see Modules::pageTemplate(). What goes there brings its own sections. */
    public const string CONTENT = 'core/page-content';

    /**
     * Blocks that follow each other share one section. Doing it twice changes nothing.
     *
     * @param  list<stdClass>  $blocks  that passed PageValidator::storable()
     * @param  bool  $isBlank  whether the page has the layout "blank", where a design of its own goes from edge to edge: the blocks that draw it get a section
     *                         that adds nothing, and those of Narvi and of the modules the usual one
     * @return array{list<stdClass>, list<string>} the blocks, and the ids of the sections that were added
     */
    public static function wrap(array $blocks, BlockRegistry $registry, bool $isBlank = false): array
    {
        $section = $registry->blocks[self::TYPE] ?? null;
        $wrapped = [];
        $added = [];
        $taken = self::ids($blocks);
        $current = null;
        $bleeds = false;

        foreach ($blocks as $block) {
            $start = $section === null ? null : self::startOf($block, $registry);

            if ($start === null) {
                $wrapped[] = $block;
                $current = null;

                continue;
            }

            $isDrawn = $isBlank && ($start->kind === 'markup' || str_starts_with($start->type, 'site/'));

            if ($current === null || $isDrawn !== $bleeds) {
                $bleeds = $isDrawn;
                $current = (object) [
                    'id' => self::freeId($block->id, $taken),
                    'type' => self::TYPE,
                    'version' => $section->version,
                    'props' => (object) ($bleeds ? ['width' => 'bleed'] : []),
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
     * The block that this one starts with, through composites. Null for a section and for CONTENT, which stand by themselves, and for an unknown block, which may be one.
     */
    private static function startOf(stdClass $block, BlockRegistry $registry): ?BlockDefinition
    {
        $type = $block->type;

        // Counted, because a composite that contains itself has no end. PageValidator reports it.
        for ($depth = 0; $depth <= BlockRegistry::MAX_DEPTH; $depth++) {
            $definition = $registry->blocks[$type] ?? null;

            if ($definition === null || in_array($type, [self::TYPE, self::CONTENT], true)) {
                return null;
            }

            if ($definition->tree === null) {
                return $definition;
            }

            $type = $definition->tree->type;
        }

        return null;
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
