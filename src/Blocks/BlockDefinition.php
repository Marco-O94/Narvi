<?php

namespace Narvi\Core\Blocks;

use stdClass;

/**
 * A block that passed every contract check.
 */
final readonly class BlockDefinition
{
    /**
     * @param  'primitive'|'composite'  $kind
     * @param  stdClass  $props  JSON Schema of the block's props
     * @param  list<string>  $children  accepted child types; ['*'] accepts any
     * @param  list<stdClass>  $fixtures
     * @param  stdClass|null  $tree  only for composite blocks
     */
    public function __construct(
        public string $type,
        public int $version,
        public string $kind,
        public string $title,
        public string $description,
        public stdClass $props,
        public array $children,
        public array $fixtures,
        public ?stdClass $tree,
        public string $directory,
    ) {}
}
