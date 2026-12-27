<?php

namespace Narvi\Core\Blocks;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Psr\Log\LoggerInterface;
use stdClass;
use Throwable;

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

    private const string CACHE_KEY = 'narvi.blocks';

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
     * @param  array<string, list<string>|null>  $modules  the directories of the composites of each module, by its namespace. Null leaves out all its blocks
     */
    public static function fromDirectory(string $directory, LoggerInterface $log, ?string $installed = null, array $modules = []): self
    {
        $loader = new BlockLoader(reserved: array_keys($modules));
        $blocks = [];
        [$shipped, $fromModules, $added] = self::directories($directory, $installed, $modules);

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
     * The same as fromDirectory(), without checking the blocks again until a file changes.
     *
     * The files are read each time and only their content decides, so nothing has to clear this cache: not a deploy, not
     * the Installer, and no worker can be left with an old copy.
     *
     * @param  array<string, list<string>|null>  $modules
     */
    public static function cached(Repository $cache, string $directory, LoggerInterface $log, ?string $installed = null, array $modules = []): self
    {
        $registry = null;

        try {
            $fingerprint = self::fingerprint($directory, $installed, $modules);
            $stored = $cache->get(self::CACHE_KEY);

            if (is_array($stored) && ($stored['fingerprint'] ?? null) === $fingerprint) {
                // Serialized here, because the cache of Laravel gives back no objects.
                $blocks = @unserialize($stored['blocks'], ['allowed_classes' => [BlockDefinition::class, stdClass::class]]);

                if (is_array($blocks)) {
                    return new self($blocks);
                }
            }

            // The Installer moves the blocks of a change one at a time while it holds this lock: wait for the last one.
            $lock = $installed === null ? false : @fopen($installed.'/'.Installer::LOCK, 'r');

            if ($lock !== false && flock($lock, LOCK_SH)) {
                $fingerprint = self::fingerprint($directory, $installed, $modules);
            }

            $registry = self::fromDirectory($directory, $log, $installed, $modules);

            // A shipped file that changed while the blocks were read would leave a mix of old and new under this fingerprint.
            if (self::fingerprint($directory, $installed, $modules) === $fingerprint) {
                $cache->forever(self::CACHE_KEY, ['fingerprint' => $fingerprint, 'blocks' => serialize($registry->blocks)]);
            }
        } catch (Throwable $exception) {
            $log->warning('The cache of the blocks does not work, so they are checked again on each request.', ['exception' => $exception]);
        }

        return $registry ?? self::fromDirectory($directory, $log, $installed, $modules);
    }

    /**
     * Changes with any file that fromDirectory() depends on, the schemas and the code that checks the blocks included.
     *
     * @param  array<string, list<string>|null>  $modules
     */
    private static function fingerprint(string $directory, ?string $installed, array $modules): string
    {
        $context = hash_init('xxh128');
        hash_update($context, implode(' ', array_keys($modules)));

        $paths = [...(glob(__DIR__.'/*.php') ?: []), ...(glob(dirname(__DIR__, 2).'/schemas/*.json') ?: [])];

        foreach (array_merge(...self::directories($directory, $installed, $modules)) as $block) {
            $paths[] = $block;

            foreach (array_diff(@scandir($block) ?: [], ['.', '..']) as $entry) {
                $paths[] = "$block/$entry";
            }
        }

        foreach ($paths as $path) {
            // Silent, because the Installer may move a block away at this moment.
            hash_update($context, "\0$path\0".(is_link($path) ? 'link' : (string) @filetype($path))."\0");

            // The content and not the time of the change, which has a resolution of one second.
            if (is_file($path)) {
                @hash_update_file($context, $path);
            }
        }

        return hash_final($context);
    }

    /**
     * @param  array<string, list<string>|null>  $modules
     * @return array{list<string>, list<string>, list<string>} the directories of the shipped blocks, of those of the modules and of the installed ones
     */
    private static function directories(string $directory, ?string $installed, array $modules): array
    {
        return [
            array_values(array_filter(
                glob($directory.'/*/*', GLOB_ONLYDIR) ?: [],
                fn (string $block): bool => ! array_key_exists($namespace = basename(dirname($block)), $modules) || $modules[$namespace] !== null,
            )),
            array_merge([], ...array_values(array_filter($modules))),
            $installed === null ? [] : (glob($installed.'/*/*', GLOB_ONLYDIR) ?: []),
        ];
    }

    /**
     * The same blocks, with what $answer says of each one that needs an approval. Until then each of those waits.
     *
     * @param  Closure(BlockDefinition): ('waiting'|'approved'|'refused'|null)  $answer
     * @param  array<string, string>  $built  by type, the address of the file that runs a primitive that came in at runtime. One without stays held, whatever the answer
     */
    public function reviewed(Closure $answer, array $built = []): self
    {
        return new self(array_map(fn (BlockDefinition $block): BlockDefinition => $block->review === null ? $block : $block->reviewed($answer($block), $built[$block->type] ?? null), $this->blocks), $this->schemas);
    }

    /**
     * The same blocks as if none needed an approval: for who translates them, and for the preview of an administrator. Never for visitors. No code
     * that came in at runtime runs from these.
     */
    public function revealed(): self
    {
        return $this->reviewed(fn (): null => null);
    }

    /**
     * How many blocks an administrator has to approve or refuse.
     */
    public function waiting(): int
    {
        return count(array_filter($this->blocks, fn (BlockDefinition $block): bool => $block->review === 'waiting'));
    }

    /**
     * What the builder of the admin panel needs to know about each block that an author can use, and about each one with code that came in at
     * runtime and is held: a page may use it already, and its fallback stands there.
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
            'tree' => $block->tree,
            ...$block->drawing === null ? [] : ['drawing' => $block->drawing],
            ...$block->data === null ? [] : ['data' => $block->data->source],
            ...$block->actions === [] ? [] : ['actions' => $block->actions],
            // Only where the build has no component for it: the builder runs the file that visitors get, or shows the fallback.
            ...$block->isSent() ? ['fallback' => $block->fallback, 'held' => $block->isHeld(), 'file' => $block->isHeld() ? null : $block->built] : [],
        ], array_values(array_filter($this->blocks, fn (BlockDefinition $block): bool => $block->isSent() || ! $block->isHeld())));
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
        // A draft may keep a block that is not installed, so what is inside that one is counted too.
        $violations = $block === null
            ? [new Violation($file, $path.'/type', 'reference', 'No block of this type is installed, or its module is off.', $node->type)]
            : $this->schemas->check($node->props, $block->props, $file, $path.'/props');

        // Loose, because 1.0 is a valid integer in JSON Schema and a float in PHP.
        if ($block !== null && $node->version != $block->version) {
            $violations[] = new Violation($file, $path.'/version', 'version', "The installed version of \"$block->type\" is $block->version.", $node->version);
        }

        // Of a composite the blocks of its tree are checked below: it can give a link to one and an action to another. A markup block has a part for each.
        if ($block !== null && $block->tree === null && $block->drawing === null && $violations === []) {
            $violations = Actions::ofProps($node->props, $block->props, $file, $path.'/props');
        }

        // Of a markup block each use sends its drawing too.
        $size = strlen((string) json_encode($node->props)) + ($block?->drawing === null ? 0 : strlen((string) json_encode($block->drawing)));

        // A composite never reaches the browser, so it counts as what it becomes, unless something is wrong and it is not expanded.
        if (($block?->tree === null || $violations !== [] || $node->children !== []) && ($bytes -= $size) < 0) {
            $stopped = true;

            return [new Violation($file, $path, 'size', sprintf(
                'Once composites are expanded the props are more than %d bytes of JSON up to here. A composite repeats a prop each time its tree binds it.',
                self::MAX_BYTES,
            ))];
        }

        // In a fallback they stand deeper than in the block.
        $below = $depth + 1 + ($node->children === [] ? 0 : $this->depthInside($node->type));

        foreach ($node->children as $index => $child) {
            if (self::isPlace($child)) {
                // Verifier says whether the blocks that go here fit, and those of a page are checked as its own.
                array_push($violations, ...self::checkPlace($child, $block?->drawing, $file, "$path/children/$index/slot"));

                continue;
            }

            if ($block !== null && ! in_array('*', $block->children, true) && ! in_array($child->type, $block->children, true)) {
                $violations[] = new Violation(
                    $file,
                    "$path/children/$index/type",
                    'children',
                    "\"$block->type\" does not accept that child type. Accepted: ".json_encode($block->children).'.',
                    $child->type,
                );
            }

            array_push($violations, ...self::checkPlace($child, $block?->drawing, $file, "$path/children/$index/slot"));
            array_push($violations, ...$this->checkNode($child, $file, "$path/children/$index", $budget, $bytes, $stopped, $below));
        }

        // A composite is only as valid as the tree these props turn it into, and so is a fallback.
        if ($block?->inner() !== null && $violations === []) {
            foreach ($this->checkNode($this->tree($block, $node->props), $file, $block->tree === null ? '/fallback' : '/tree', $budget, $bytes, $stopped, $depth + 1) as $inner) {
                $violations[] = new Violation($file, $path, $inner->rule, "Once \"$block->type\" is expanded, at $inner->path: $inner->message", $inner->found);
            }
        }

        return $violations;
    }

    /**
     * Whether a node of a fallback is the place of the blocks that a page puts inside the block, and no block: {"$bind": "children"}.
     */
    public static function isPlace(stdClass $node): bool
    {
        return isset($node->{'$bind'});
    }

    /**
     * The blocks right under a node of a tree, without that place. Each keeps its index.
     *
     * @return array<int, stdClass>
     */
    public static function blocksIn(stdClass $node): array
    {
        return array_filter($node->children, fn (stdClass $child): bool => ! self::isPlace($child));
    }

    /**
     * Each place in a tree for the blocks inside, by its path in it, with the types of the blocks around it, the outermost first.
     *
     * @return array<string, non-empty-list<string>>
     */
    public static function places(stdClass $tree): array
    {
        $places = [];

        foreach ($tree->children as $index => $child) {
            foreach (self::isPlace($child) ? ['' => []] : self::places($child) as $path => $types) {
                $places["/children/$index$path"] = [$tree->type, ...$types];
            }
        }

        return $places;
    }

    /**
     * How many blocks its fallback puts around the blocks inside a block of this type.
     *
     * @param  array<string, int>  $known  by type. A fallback that contains itself is reported by cycle()
     */
    private function depthInside(string $type, array &$known = []): int
    {
        if (! isset($known[$type])) {
            $known[$type] = 0;
            $fallback = ($this->blocks[$type] ?? null)?->fallback;
            $depth = 0;

            foreach ($fallback === null ? [] : array_first(self::places($fallback)) ?? [] as $around) {
                $depth += 1 + $this->depthInside($around, $known);
            }

            $known[$type] = $depth;
        }

        return $known[$type];
    }

    /**
     * The place that a block names in the one around it.
     *
     * @param  stdClass|null  $drawing  of the block around it
     * @return list<Violation>
     */
    public static function checkPlace(stdClass $child, ?stdClass $drawing, string $file, string $path): array
    {
        $slots = $drawing->slots ?? [];

        return ! isset($child->slot) || in_array($child->slot, $slots, true) ? [] : [new Violation($file, $path, 'slot', $slots === []
            ? 'The block around this one has no places with a name. Leave "slot" out.'
            : 'The block around this one has no place with this name. It has: '.implode(', ', array_filter($slots)).'. Without "slot" a block goes in the place without a name, or else in the first.', $child->slot)];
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
     * Whether a composite, or the fallback of a primitive, contains a block of the other type, directly or through others.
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
        $tree = ($this->blocks[$from] ?? null)?->inner();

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
     * Replace every composite under an instance by its tree, leaving primitives and markup blocks, each with its drawing.
     *
     * Call it only on instances that passed check(), but for blocks that are not there: each becomes what answer() leaves of
     * a block without an answer. So does one that no administrator approved, with nothing of it left: its fallback stands there, when it has one. Only the
     * blocks that an action can have as its target keep their id.
     *
     * @param  bool  $runs  for a public page and for the header and the footer in the builder: say which file runs a primitive that came in at runtime. Any other reader gets "fallback" and never the code
     */
    public function expand(stdClass $node, bool $runs = false): stdClass
    {
        if (self::isPlace($node)) {
            // The browser puts the blocks inside here, so that a page has them once. For whoever reads the tree it is a block that shows nothing.
            return (object) [...(array) $node, 'type' => '', 'props' => new stdClass, 'children' => [], 'data' => null];
        }

        $block = $this->blocks[$node->type] ?? null;

        if ($block?->isHeld() && $block->fallback !== null) {
            return $this->expand($this->inPlaceOf($node, $block), $runs);
        }

        if ($block === null || $block->isHeld()) {
            // No block has an empty type, so whoever reads the tree finds nothing of one that is held, not even its name.
            return (object) ['type' => $block === null ? $node->type : '', 'props' => new stdClass, 'children' => [], 'data' => null];
        }

        if ($block->tree !== null) {
            return $this->expand($this->inPlaceOf($node, $block), $runs);
        }

        // The header and the footer are expanded twice, and translated in between.
        $fallback = $node->fallback ?? ($block->isSent() && $block->fallback !== null ? $this->tree($block, $node->props, $node->id ?? '') : null);

        return (object) [
            ...$block->actions !== [] && isset($node->id) ? ['id' => $node->id] : [],
            ...isset($node->slot) ? ['slot' => $node->slot] : [],
            'type' => $node->type,
            'props' => $node->props,
            'children' => array_map(fn (stdClass $child): stdClass => $this->expand($child, $runs), $node->children),
            ...$block->drawing === null ? [] : ['drawing' => $block->drawing],
            ...$block->isSent() ? ['fallback' => $fallback === null ? null : $this->expand($fallback, $runs)] : [],
            ...$runs && $block->built !== null ? ['file' => $block->built] : [],
        ];
    }

    /**
     * The tree that stands for an instance of a composite, or for one with code that is held, in the same place of the block around it.
     */
    private function inPlaceOf(stdClass $node, BlockDefinition $block): stdClass
    {
        $tree = $this->tree($block, $node->props, $node->id ?? '', $node->children);
        unset($tree->slot);

        return isset($node->slot) ? (object) [...(array) $tree, 'slot' => $node->slot] : $tree;
    }

    /**
     * Put the answer of its source next to the props of each block that has one. Null leaves out what the block shows and keeps
     * its place, which the block around it may count on.
     *
     * @param  stdClass  $node  from expand(). It is changed
     * @param  Closure(BlockDefinition, stdClass): ?stdClass  $answer
     */
    public function answer(stdClass $node, Closure $answer): stdClass
    {
        $block = $this->blocks[$node->type] ?? null;

        if ($block?->data !== null && ($node->data = $answer($block, $node->props)) === null) {
            [$node->props, $node->children] = [new stdClass, []];
        }

        foreach ([...$node->children, ...isset($node->fallback) ? [$node->fallback] : []] as $inner) {
            $this->answer($inner, $answer);
        }

        return $node;
    }

    /**
     * An instance as expand() gives it, with an example of what each source answers.
     *
     * @param  stdClass|null  $data  the one for the instance itself. By default that of the first fixture, as for the blocks inside
     */
    public function example(stdClass $node, ?stdClass $data = null): stdClass
    {
        $example = $this->answer($this->expand($node), fn (BlockDefinition $block): stdClass => $block->fixtures[0]->data);

        if ($data !== null) {
            $example->data = $data;
        }

        return $example;
    }

    /**
     * The tree of a composite, or the fallback of a primitive, with its bindings replaced by the given props, or by the default of a prop that is left out: a composite
     * has no component that could fall back to it.
     *
     * @param  string|null  $scope  the id of the instance, to give the blocks of the tree ids of their own
     * @param  list<stdClass>|null  $children  the blocks inside the instance, for the place that a fallback has for them. Null leaves the place
     */
    public function tree(BlockDefinition $block, stdClass $props, ?string $scope = null, ?array $children = null): stdClass
    {
        $defaults = array_map(
            fn (stdClass $prop): mixed => $prop->default,
            array_filter(get_object_vars($block->props->properties ?? new stdClass), fn (stdClass $prop): bool => property_exists($prop, 'default')),
        );

        $tree = $block->inner();

        $resolved = self::resolve($scope === null || $tree === null ? $tree : Actions::scoped($tree, $scope), (object) [...$defaults, ...get_object_vars($props)]);

        return $children === null ? $resolved : self::filled($resolved, $children);
    }

    /**
     * A tree with these blocks in the place for them. They keep their ids, which are of the page.
     *
     * @param  list<stdClass>  $children
     */
    private static function filled(stdClass $node, array $children): stdClass
    {
        $filled = array_map(fn (stdClass $child): array => match (true) {
            ! self::isPlace($child) => [self::filled($child, $children)],
            isset($child->slot) => array_map(fn (stdClass $inside): stdClass => (object) [...(array) $inside, 'slot' => $child->slot], $children),
            default => $children,
        }, $node->children);

        return (object) [...(array) $node, 'children' => array_merge([], ...$filled)];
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
            // No prop can have this name: it is the place of the blocks inside.
            if ($value->{'$bind'} === 'children') {
                return $value;
            }

            return $props->{$value->{'$bind'}};
        }

        $resolved = new stdClass;

        foreach (get_object_vars($value) as $key => $item) {
            // Binding an optional prop that the instance omits, and that has no default, leaves the key out, as if never written.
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
            && $value->{'$bind'} !== 'children'
            && ! property_exists($props, $value->{'$bind'});
    }

    /**
     * @return list<string>
     */
    private static function types(stdClass $node): array
    {
        return [$node->type, ...array_merge([], ...array_map(self::types(...), array_values(self::blocksIn($node))))];
    }
}
