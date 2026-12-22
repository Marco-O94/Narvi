<?php

namespace Narvi\Core\Blocks;

use Psr\Log\LoggerInterface;
use stdClass;

/**
 * The blocks installed together, and the checks that need more than one block.
 */
final readonly class BlockRegistry
{
    /** How many blocks an instance, or all those of a page together, may become once composites are expanded. */
    public const int MAX_BLOCKS = 5000;

    /** How much JSON the props of those blocks may be: a composite can repeat one long text many times. */
    public const int MAX_BYTES = 1_048_576;

    /** How deep blocks may nest once composites are expanded. */
    public const int MAX_DEPTH = 64;

    /**
     * @param  array<string, BlockDefinition>  $blocks  keyed by type
     */
    public function __construct(
        public array $blocks,
        private SchemaValidator $schemas = new SchemaValidator,
    ) {}

    /**
     * The blocks installed in a directory, one per <namespace>/<name>/.
     *
     * An invalid block is logged and left out, so it cannot take down the pages that do not use it.
     *
     * @param  string|null  $installed  a second directory, of the blocks installed at runtime
     * @param  array<string, list<string>>  $modules  the directories of the composites of each module, by its namespace
     */
    public static function fromDirectory(string $directory, LoggerInterface $log, ?string $installed = null, array $modules = []): self
    {
        $loader = new BlockLoader(reserved: array_keys($modules));
        $blocks = [];

        $shipped = glob($directory.'/*/*', GLOB_ONLYDIR) ?: [];
        $fromModules = array_merge([], ...array_values($modules));
        $added = $installed === null ? [] : (glob($installed.'/*/*', GLOB_ONLYDIR) ?: []);

        foreach ([...$shipped, ...$fromModules, ...$added] as $index => $path) {
            $namespace = basename(dirname($path));
            $type = $namespace.'/'.basename($path);
            $isInstalled = $index >= count($shipped) + count($fromModules);

            try {
                // The directory and not the loaded block: a shipped block that is broken is not up for replacement.
                if ($index >= count($shipped) && is_dir("$directory/$type")) {
                    throw new InvalidBlock($path, [new Violation(BlockLoader::MANIFEST, '/type', 'shipped', 'A block of this type ships with the code.', $type)]);
                }

                $block = $loader->load($path, $namespace, $isInstalled);

                if ($block->type !== $type) {
                    throw new InvalidBlock($path, [new Violation(BlockLoader::MANIFEST, '/type', 'directory', 'The type does not match the directory.', $block->type)]);
                }

                $blocks[$block->type] = $block;
            } catch (InvalidBlock $exception) {
                $log->error($exception->getMessage(), ['violations' => $exception->violations]);
            }
        }

        return new self($blocks);
    }

    /**
     * What the block editor of the admin panel needs to know about each block.
     *
     * @return list<array<string, mixed>>
     */
    public function catalogue(): array
    {
        return array_map(fn (BlockDefinition $block): array => [
            'type' => $block->type,
            'version' => $block->version,
            'kind' => $block->kind,
            'title' => $block->title,
            'description' => $block->description,
            'props' => $block->props,
            'children' => $block->children,
        ], array_values($this->blocks));
    }

    /**
     * Check a block instance and everything under it, composites expanded, against the installed blocks.
     *
     * @param  int  $budget  how many blocks are left: pass the same variable for instances that share one limit
     * @param  int  $bytes  how many bytes of props are left, shared the same way
     * @return list<Violation>
     */
    public function check(stdClass $node, string $file, string $path, int &$budget = self::MAX_BLOCKS, int &$bytes = self::MAX_BYTES): array
    {
        $stopped = false;

        return $this->checkNode($node, $file, $path, $budget, $bytes, $stopped, 0);
    }

    /**
     * @return list<Violation>
     */
    private function checkNode(stdClass $node, string $file, string $path, int &$budget, int &$bytes, bool &$stopped, int $depth): array
    {
        if ($stopped) {
            return [];
        }

        if ($budget-- <= 0 || $depth > self::MAX_DEPTH) {
            // Reported once: everything still to visit would say the same.
            $stopped = true;

            return [new Violation($file, $path, 'size', sprintf(
                'Once composites are expanded there are more than %d blocks up to here, or they are nested deeper than %d levels. A composite that contains itself also ends here.',
                self::MAX_BLOCKS,
                self::MAX_DEPTH,
            ))];
        }

        $block = $this->blocks[$node->type] ?? null;

        if ($block === null) {
            return [new Violation($file, $path.'/type', 'reference', 'No block of this type is installed.', $node->type)];
        }

        // Only primitives stay once expanded, so only their props reach the browser.
        if ($block->tree === null && ($bytes -= strlen((string) json_encode($node->props))) < 0) {
            $stopped = true;

            return [new Violation($file, $path, 'size', sprintf(
                'Once composites are expanded the props are more than %d bytes of JSON up to here. A composite repeats a prop each time its tree binds it.',
                self::MAX_BYTES,
            ))];
        }

        $violations = $this->schemas->check($node->props, $block->props, $file, $path.'/props');

        // Loose, because 1.0 is a valid integer in JSON Schema and a float in PHP.
        if ($node->version != $block->version) {
            $violations[] = new Violation($file, $path.'/version', 'version', "The installed version of \"$block->type\" is $block->version.", $node->version);
        }

        foreach ($node->children as $index => $child) {
            if (! in_array('*', $block->children, true) && ! in_array($child->type, $block->children, true)) {
                $violations[] = new Violation(
                    $file,
                    "$path/children/$index/type",
                    'children',
                    "\"$block->type\" does not accept that child type. Accepted: ".json_encode($block->children).'.',
                    $child->type,
                );
            }

            array_push($violations, ...$this->checkNode($child, $file, "$path/children/$index", $budget, $bytes, $stopped, $depth + 1));
        }

        // A composite is only as valid as the tree these props turn it into.
        if ($block->tree !== null && $violations === []) {
            foreach ($this->checkNode($this->tree($block, $node->props), $file, '/tree', $budget, $bytes, $stopped, $depth + 1) as $inner) {
                $violations[] = new Violation($file, $path, $inner->rule, "Once \"$block->type\" is expanded, at $inner->path: $inner->message", $inner->found);
            }
        }

        return $violations;
    }

    /**
     * The composites leading from the given block back to itself, or [] when it does not contain itself.
     *
     * @return list<string>
     */
    public function cycle(string $type): array
    {
        $seen = [];

        return $this->route($type, $type, $seen) ?? [];
    }

    /**
     * Whether a composite contains a block of the other type, directly or through other composites.
     */
    public function uses(string $type, string $other): bool
    {
        $seen = [];

        return $this->route($type, $other, $seen) !== null;
    }

    /**
     * @param  array<string, true>  $seen
     * @return list<string>|null
     */
    private function route(string $from, string $target, array &$seen): ?array
    {
        $tree = ($this->blocks[$from] ?? null)?->tree;

        foreach ($tree === null ? [] : array_unique(self::types($tree)) as $used) {
            if ($used === $target) {
                return [$from, $target];
            }

            if (isset($seen[$used])) {
                continue;
            }

            $seen[$used] = true;

            if (($route = $this->route($used, $target, $seen)) !== null) {
                return [$from, ...$route];
            }
        }

        return null;
    }

    /**
     * Replace every composite under an instance by its tree, leaving primitives only.
     *
     * Call it only on instances that passed check().
     */
    public function expand(stdClass $node): stdClass
    {
        $block = $this->blocks[$node->type];

        if ($block->tree !== null) {
            return $this->expand($this->tree($block, $node->props));
        }

        return (object) [
            'type' => $node->type,
            'props' => $node->props,
            'children' => array_map($this->expand(...), $node->children),
        ];
    }

    /**
     * A composite's tree with its bindings replaced by the given props.
     */
    public function tree(BlockDefinition $composite, stdClass $props): stdClass
    {
        return self::resolve($composite->tree, $props);
    }

    private static function resolve(mixed $value, stdClass $props): mixed
    {
        if (is_array($value)) {
            return array_values(array_map(
                fn (mixed $item): mixed => self::resolve($item, $props),
                array_filter($value, fn (mixed $item): bool => ! self::isUnbound($item, $props)),
            ));
        }

        if (! $value instanceof stdClass) {
            return $value;
        }

        if (property_exists($value, '$bind')) {
            return $props->{$value->{'$bind'}};
        }

        $resolved = new stdClass;

        foreach (get_object_vars($value) as $key => $item) {
            // Binding an optional prop the instance omits leaves the key out, as if never written.
            if (! self::isUnbound($item, $props)) {
                $resolved->{$key} = self::resolve($item, $props);
            }
        }

        return $resolved;
    }

    private static function isUnbound(mixed $value, stdClass $props): bool
    {
        return $value instanceof stdClass
            && property_exists($value, '$bind')
            && ! property_exists($props, $value->{'$bind'});
    }

    /**
     * @return list<string>
     */
    private static function types(stdClass $node): array
    {
        return [$node->type, ...array_merge([], ...array_map(self::types(...), $node->children))];
    }
}
