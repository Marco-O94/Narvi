<?php

namespace Narvi\Core\Blocks;

use stdClass;

/**
 * A block that passed every contract check.
 */
final readonly class BlockDefinition
{
    /**
     * @param  'primitive'|'composite'|'markup'  $kind
     * @param  stdClass  $props  JSON Schema of the block's props
     * @param  list<string>  $children  accepted child types; ['*'] accepts any
     * @param  list<stdClass>  $fixtures
     * @param  stdClass|null  $tree  only for composite blocks
     * @param  stdClass|null  $data  what the server adds on each view: "source", the function of a module, and "schema", what it gives. Only for primitive blocks
     * @param  list<string>  $actions  what an action of another block can make it do, from Actions::ALL. Only for primitive blocks
     * @param  stdClass|null  $written  what the author wrote, to read: "markup" and "style" of a markup block, "code" of a primitive that was installed at runtime
     * @param  stdClass|null  $drawing  only for markup blocks: "nodes" and "style", what MarkupFilter made of them, for the browser
     * @param  bool  $installed  installed at runtime, instead of shipped with the code
     * @param  string|null  $hash  only for markup blocks and for primitives that were installed at runtime: of all that their files say, so that an approval is for exactly that
     * @param  'waiting'|'approved'|'refused'|null  $review  what an administrator said of a markup block or a primitive that was installed at runtime. Null for every other block, which needs no approval
     * @param  stdClass|null  $fallback  only for primitive blocks: a tree as that of a composite, for visitors while the code of one that was installed at runtime does not run
     * @param  string|null  $built  only for primitives that were installed at runtime: the address of the file that runs them. Without it their code runs nowhere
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
        public ?stdClass $written = null,
        public ?stdClass $drawing = null,
        public ?string $hash = null,
        public ?string $review = null,
        public ?stdClass $fallback = null,
        public ?string $built = null,
    ) {}

    /**
     * The block with the answer of an administrator, or with none yet.
     *
     * @param  'waiting'|'approved'|'refused'|null  $review  null as if it needed none
     */
    public function reviewed(?string $review, ?string $built = null): self
    {
        return clone ($this, ['review' => $review, 'built' => $this->isSent() ? $built : null]);
    }

    /**
     * Whether no visitor may see it: no administrator approved it, or its code came in at runtime and there is no file to run.
     */
    public function isHeld(): bool
    {
        return ! in_array($this->review, [null, 'approved'], true)
            || ($this->review !== null && $this->isSent() && $this->built === null);
    }

    /**
     * Whether its code came in at runtime, and not with the build.
     */
    public function isSent(): bool
    {
        return $this->installed && $this->kind === 'primitive';
    }

    /**
     * The tree of other blocks that it holds: what a composite is, or what stands in for a primitive.
     */
    public function inner(): ?stdClass
    {
        return $this->tree ?? $this->fallback;
    }

    /**
     * Whether its fallback says where the blocks go that a page puts inside the block.
     */
    public function showsInside(): bool
    {
        return $this->fallback !== null && BlockRegistry::places($this->fallback) !== [];
    }

    /**
     * @return 'shipped'|'installed'
     */
    public function source(): string
    {
        return $this->installed ? 'installed' : 'shipped';
    }
}
