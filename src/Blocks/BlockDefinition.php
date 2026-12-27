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
     * @param  stdClass|null  $data  what the server adds on each view: "source", the function of a module, and "schema", what it gives. Only for primitive blocks
     * @param  list<string>  $actions  what an action of another block can make it do, from Actions::ALL. Only for primitive blocks
     * @param  bool  $installed  installed at runtime, instead of shipped with the code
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
        public bool $installed = false,
        public ?stdClass $data = null,
        public array $actions = [],
    ) {}

    /**
     * @return 'shipped'|'installed'
     */
    public function source(): string
    {
        return $this->installed ? 'installed' : 'shipped';
    }
}
