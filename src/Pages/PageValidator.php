<?php

namespace Narvi\Core\Pages;

use Closure;
use Narvi\Core\Blocks\Actions;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Blocks\Violation;
use stdClass;

/**
 * The single gate for page content: whoever writes the blocks of a page, or of the header or footer of the site,
 * checks them here first.
 *
 * check() says whether visitors can see them. A draft may be unfinished, so it only has to pass storable().
 */
final readonly class PageValidator
{
    public function __construct(
        private BlockRegistry $registry,
        private SchemaValidator $schemas = new SchemaValidator,
    ) {}

    /**
     * Check the blocks of a page. An empty list means they can be stored and rendered.
     *
     * @param  mixed  $blocks  decoded JSON, with objects as stdClass: an associative array cannot tell {} from []
     * @return list<Violation> with "page" as the file, and JSON Pointers into the list of blocks
     */
    public function check(mixed $blocks): array
    {
        // Whether a target is there, and what it can do, is known only of blocks that can be expanded.
        return $this->violations($blocks) ?: (new Actions($this->registry))->check($blocks, 'page');
    }

    /**
     * The same for the example of one block, whose actions are for blocks that only a page has.
     *
     * @param  mixed  $blocks  as in check()
     * @return list<Violation> as in check()
     */
    public function checkExample(mixed $blocks): array
    {
        return $this->violations($blocks);
    }

    /**
     * The same for a template of pages, which has one place for the content of the page, among the blocks at the top level.
     *
     * @param  mixed  $blocks  as in check()
     * @return list<Violation> as in check()
     */
    public function checkTemplate(mixed $blocks): array
    {
        if (($violations = $this->check($blocks)) !== []) {
            return $violations;
        }

        return in_array(Sections::CONTENT, array_column($blocks, 'type'), true) && $this->places($blocks) === 1
            ? []
            : [new Violation('page', '', 'template', __('A template needs the block "core/page-content" once, at the top level and not inside another block: the content of each page goes there.'))];
    }

    /**
     * Check what the database and the editor need to open the blocks of a draft again: their shape, their ids and the limits
     * on size. What is missing or wrong in their props is for check(), before visitors see them.
     *
     * @param  mixed  $blocks  as in check()
     * @return list<Violation> as in check()
     */
    public function storable(mixed $blocks): array
    {
        return $this->violations($blocks, ofBlocks: fn (Violation $violation): bool => $violation->rule === 'size');
    }

    /**
     * The blocks of a page as they are stored, with a section around those that have none.
     *
     * @param  list<stdClass>  $blocks  that passed storable()
     * @param  bool  $isBlank  as in Sections::wrap()
     * @return array{list<stdClass>, list<string>, list<Violation>} the blocks, the ids of the added sections, and what makes the result too big to store
     */
    public function inSections(array $blocks, bool $isBlank = false): array
    {
        [$wrapped, $added] = Sections::wrap($blocks, $this->registry, $isBlank);

        return [$wrapped, $added, $added === [] ? [] : $this->storable($wrapped)];
    }

    /**
     * @param  list<stdClass>  $blocks  valid
     * @return int how many places for the content they hold, at any depth and also in the composites
     */
    private function places(array $blocks): int
    {
        return array_sum(array_map(fn (stdClass $block): int => ($block->type === Sections::CONTENT ? 1 : 0) + $this->places($block->children), array_map($this->registry->expand(...), $blocks)));
    }

    /**
     * @param  (Closure(Violation): bool)|null  $ofBlocks  which violations of the installed blocks count, by default all
     * @return list<Violation>
     */
    private function violations(mixed $blocks, ?Closure $ofBlocks = null): array
    {
        if (! SchemaValidator::isStorable($blocks)) {
            return [new Violation('page', '', 'storage', 'The blocks cannot be stored. Remove NUL characters and numbers too large to represent.')];
        }

        // The checks below read fields the schema guarantees.
        if (($violations = $this->schemas->check($blocks, SchemaValidator::SCHEMA_PREFIX.'page.json', 'page')) !== []) {
            return $violations;
        }

        $ids = [];
        $budget = BlockRegistry::MAX_BLOCKS;
        $bytes = BlockRegistry::MAX_BYTES;

        foreach ($blocks as $index => $block) {
            $found = $this->registry->check($block, 'page', "/$index", $budget, $bytes);

            array_push(
                $violations,
                ...$this->checkIds($block, "/$index", $ids),
                ...$ofBlocks === null ? $found : array_values(array_filter($found, $ofBlocks)),
            );
        }

        return $violations;
    }

    /**
     * @param  array<array-key, true>  $ids  the ids already used in the page
     * @return list<Violation>
     */
    private function checkIds(stdClass $node, string $path, array &$ids): array
    {
        $violations = [];

        if (isset($ids[$node->id])) {
            $violations[] = new Violation('page', $path.'/id', 'unique', 'Another block in this list has the same id.', $node->id);
        }

        $ids[$node->id] = true;

        foreach ($node->children as $index => $child) {
            array_push($violations, ...$this->checkIds($child, "$path/children/$index", $ids));
        }

        return $violations;
    }
}
