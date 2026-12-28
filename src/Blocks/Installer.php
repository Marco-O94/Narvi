<?php

namespace Narvi\Core\Blocks;

use Closure;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Narvi\Core\Pages\PageValidator;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;
use Throwable;

/**
 * Installs and removes blocks at runtime: the single gate for every way in.
 *
 * Composites, which are JSON, markup blocks, of which MarkupFilter keeps what it knows, and primitives, whose code the server never runs and a
 * browser only once an administrator approved it.
 */
final class Installer
{
    /** The file, among the installed blocks, that is locked during a change. */
    public const string LOCK = '.lock';

    private bool $isOpen = false;

    /** @var resource|null */
    private $lock = null;

    /** @var list<string> the scratch directories of the open change, which hold what it replaced */
    private array $scratch = [];

    /** @var list<array{string, string}> the moves of the open change, from and to */
    private array $moves = [];

    /**
     * @param  string  $shipped  the directory of the blocks that come with the code
     * @param  string  $installed  the directory of the blocks installed at runtime
     * @param  Closure(): iterable<string, list<stdClass>>  $stored  every stored list of blocks, by owner, such as "page /about"
     * @param  Closure(): void  $changed  called after the installed blocks change
     * @param  array<string, list<string>|null>  $modules  the directories of the composites of each module, by its namespace. Null when it is off
     * @param  (Closure(BlockRegistry): BlockRegistry)|null  $reviewed  gives each markup block and each primitive the answer of an administrator. Without it all of them wait
     * @param  (Closure(array<string, BlockDefinition|null>): void)|null  $replaced  called with the blocks that a change put in place, by type, or null for one that it removed. When it throws, the change is undone
     * @param  string|null  $tools  the directory with the source rules and node_modules, to check the code of a primitive with Node. Where they are not there its review checks it
     */
    public function __construct(
        private readonly string $shipped,
        private readonly string $installed,
        private readonly Closure $stored,
        private readonly Closure $changed,
        private readonly LoggerInterface $log,
        private readonly Filesystem $files = new Filesystem,
        private readonly array $modules = [],
        private readonly ?Closure $reviewed = null,
        private readonly ?Closure $replaced = null,
        private readonly ?string $tools = null,
    ) {}

    /**
     * Do something that changes blocks and must succeed as a whole, such as a transaction of the database. When it throws, the
     * blocks are again as they were. Until it ends nobody else can change them, and whoever finds the new ones waits.
     *
     * After a change of the blocks it must not read BlockRegistry::cached(), which would wait for this very change.
     *
     * shortcut: a process killed in between leaves the new blocks. Keep a journal beside them when that matters.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $change
     * @return TResult
     */
    public function together(Closure $change): mixed
    {
        $isOutermost = ! $this->isOpen;
        $before = count($this->moves);
        $this->isOpen = true;

        try {
            return $change();
        } catch (Throwable $exception) {
            if (count($this->moves) > $before) {
                $this->undo($before);
                ($this->changed)();
            }

            throw $exception;
        } finally {
            if ($isOutermost) {
                $this->close();
            }
        }
    }

    private function close(): void
    {
        array_map($this->files->deleteDirectory(...), $this->scratch);

        if ($this->lock !== null) {
            fclose($this->lock);
        }

        [$this->isOpen, $this->lock, $this->scratch, $this->moves] = [false, null, [], []];
    }

    /**
     * Whether there are files of an installed block of this type, also when they are not valid and the registry leaves it out.
     */
    public function holds(string $type): bool
    {
        return self::isType($type) && is_dir("$this->installed/$type");
    }

    /**
     * Install blocks together, replacing those already installed. Unless the answer is [], nothing changed.
     *
     * @param  array<string, array<string, string>>  $blocks  by type, the content of block.json, of fixtures.json and, for a primitive, of index.tsx
     * @param  array<string, mixed>  $pending  lists of blocks that the same change stores, by owner as in $stored. They are checked with the new blocks, in place of what that owner has now
     * @param  (Closure(BlockRegistry): list<Violation>)|null  $commit  stores them, with the blocks there are now. Called under the lock, after every check and before any file moves. Violations or an exception stop the change. Not called on a dry run
     * @param  (Closure(BlockRegistry): list<Violation>)|null  $inspect  given the blocks as they will be, once every check has passed, also on a dry run. Violations stop the change
     * @param  list<string>  $drafts  the owners in $pending whose blocks nobody sees yet, so they may be unfinished
     * @return list<Violation> with <type>/<file>, or the owner of the stored blocks, as the file
     */
    public function install(array $blocks, bool $dryRun = false, array $pending = [], ?Closure $commit = null, ?Closure $inspect = null, array $drafts = []): array
    {
        $violations = [];

        foreach (array_keys($blocks) as $type) {
            // The type becomes a path below.
            if (! self::isType($type)) {
                $violations[] = new Violation(BlockLoader::MANIFEST, '/type', 'pattern', 'The type must be namespace/name, in lowercase letters, digits and hyphens, 100 characters at most.', $type);
            } elseif (is_dir("$this->shipped/$type")) {
                $violations[] = new Violation($type.'/'.BlockLoader::MANIFEST, '/type', 'shipped', 'A block of this type ships with the code and cannot be replaced. Choose another type.', $type);
            }
        }

        if ($violations !== []) {
            return $violations;
        }

        return $this->locked(function (string $staging) use ($blocks, $dryRun, $pending, $commit, $inspect, $drafts): array {
            foreach ($blocks as $type => $contents) {
                $this->files->makeDirectory("$staging/$type", recursive: true);

                foreach ([BlockLoader::MANIFEST, BlockLoader::FIXTURES, BlockLoader::COMPONENT] as $file) {
                    if (isset($contents[$file]) && $this->files->put("$staging/$type/$file", $contents[$file]) !== strlen($contents[$file])) {
                        throw new RuntimeException("Could not write $type/$file.");
                    }
                }
            }

            $current = $this->registry();
            $staged = [];
            $violations = (new Verifier($staging, new BlockLoader(reserved: array_keys($this->modules)), timeout: 20, tools: $this->tools))->verify($staging, execute: false, current: $current)->violations;

            if ($violations === []) {
                // As installed ones, next to no block of the repository or of a module.
                $staged = BlockRegistry::fromDirectory("$staging/.none", $this->log, $staging, array_map(fn (): null => null, $this->modules))->blocks;
                $future = $this->review(new BlockRegistry([...$current->blocks, ...$staged]));
                $after = new PageValidator($future);

                foreach ($pending as $owner => $nodes) {
                    array_push($violations, ...in_array($owner, $drafts, true) ? $after->storable($nodes) : $after->check($nodes));
                }

                if ($violations === [] && array_intersect_key($staged, $current->blocks) !== []) {
                    $violations = $this->brokenBlocks(new PageValidator($current), $after, $pending);
                }

                if ($violations === [] && $inspect !== null) {
                    $violations = $inspect($future);
                }
            }

            if ($violations === [] && ! $dryRun && $commit !== null) {
                $violations = $commit($current);
            }

            if ($violations === [] && ! $dryRun) {
                $this->publish($staging, array_keys($blocks));
                $this->replaced === null || ($this->replaced)($staged);
                ($this->changed)();
            }

            return $violations;
        });
    }

    /**
     * Remove an installed block. Unless the answer is [], nothing changed.
     *
     * @return list<Violation>
     */
    public function remove(string $type, bool $dryRun = false): array
    {
        if (! self::isType($type)) {
            return [$this->notInstalled($type)];
        }

        return $this->locked(function (string $staging) use ($type, $dryRun): array {
            if (! is_dir("$this->installed/$type")) {
                return [$this->notInstalled($type)];
            }

            // A copy hidden by a block that now ships with the code, or left in the namespace of a module, is used by nobody.
            $violations = is_dir("$this->shipped/$type") || array_key_exists(dirname($type), $this->modules) ? [] : $this->usages($type);

            if ($violations === [] && ! $dryRun) {
                $this->move("$this->installed/$type", "$staging/$type");
                $this->replaced === null || ($this->replaced)([$type => null]);
                ($this->changed)();
            }

            return $violations;
        });
    }

    /**
     * What is wrong now with the installed blocks, and with everything stored that uses blocks.
     *
     * @return array<string, string> a message by owner, place and rule
     */
    public function problems(): array
    {
        $registry = $this->registry();
        $validator = new PageValidator($registry);
        $problems = [];

        foreach (glob("$this->installed/*/*", GLOB_ONLYDIR) ?: [] as $directory) {
            $type = basename(dirname($directory)).'/'.basename($directory);

            if (! isset($registry->blocks[$type])) {
                $problems["installed block $type"] = 'The block is not valid, so it is left out. The log of the site says why.';
            }
        }

        foreach (($this->stored)() as $owner => $nodes) {
            foreach ($validator->check($nodes) as $violation) {
                $problems["$owner $violation->path [$violation->rule]"] = $violation->message;
            }
        }

        return $problems;
    }

    private function registry(): BlockRegistry
    {
        return $this->review(BlockRegistry::fromDirectory($this->shipped, $this->log, $this->installed, $this->modules));
    }

    private function review(BlockRegistry $registry): BlockRegistry
    {
        return $this->reviewed === null ? $registry : ($this->reviewed)($registry);
    }

    private static function isType(string $type): bool
    {
        return (new SchemaValidator)->check($type, SchemaValidator::SCHEMA_PREFIX.'node.json#/$defs/type', '') === [];
    }

    private function notInstalled(string $type): Violation
    {
        return new Violation('arguments', '/type', 'exists', 'No block of this type was installed at runtime. The blocks that ship with the code are removed from the repository.', $type);
    }

    /**
     * Do one change at a time, with a scratch directory on the same disk, so that moving out of it is a rename.
     *
     * shortcut: a page saved during the change is not seen. The public site leaves out a block that is missing.
     *
     * @param  Closure(string): list<Violation>  $change
     * @return list<Violation>
     */
    private function locked(Closure $change): array
    {
        return $this->together(function () use ($change): array {
            if ($this->lock === null) {
                // Forced, because another process may create it at the same moment.
                $this->files->makeDirectory($this->installed, recursive: true, force: true);
                $lock = fopen($this->installed.'/'.self::LOCK, 'c');

                if ($lock === false || ! flock($lock, LOCK_EX)) {
                    throw new RuntimeException("Could not lock [$this->installed].");
                }

                $this->lock = $lock;
            }

            // The registry skips names that start with a dot.
            $staging = $this->scratch[] = "$this->installed/.staging-".bin2hex(random_bytes(6));
            $this->files->makeDirectory($staging);

            return $change($staging);
        });
    }

    /**
     * Move the staged blocks into place: all of them, or none, because together() takes them back when one fails.
     *
     * @param  list<string>  $types
     */
    private function publish(string $staging, array $types): void
    {
        foreach ($types as $type) {
            if (is_dir("$this->installed/$type")) {
                $this->move("$this->installed/$type", "$staging/.old/$type");
            }

            $this->move("$staging/$type", "$this->installed/$type");
        }
    }

    /**
     * Take back the moves of the open change, the last one first, until only this many are left.
     */
    private function undo(int $keep): void
    {
        // Forgotten until it is done: they hold the only copy of what was replaced, so a move that fails must not delete them.
        [$scratch, $this->scratch] = [$this->scratch, []];

        while (count($this->moves) > $keep) {
            [$from, $to] = $this->moves[count($this->moves) - 1];
            $this->rename($to, $from);
            array_pop($this->moves);
        }

        $this->scratch = $scratch;
    }

    private function move(string $from, string $to): void
    {
        $this->rename($from, $to);
        $this->moves[] = [$from, $to];
    }

    private function rename(string $from, string $to): void
    {
        $this->files->ensureDirectoryExists(dirname($to));

        if (! rename($from, $to)) {
            throw new RuntimeException("Could not move [$from] to [$to].");
        }
    }

    /**
     * What replacing blocks would break in what was stored with the previous ones.
     *
     * @param  array<string, mixed>  $pending  the owners whose blocks are replaced too
     * @return list<Violation>
     */
    private function brokenBlocks(PageValidator $before, PageValidator $after, array $pending): array
    {
        $violations = [];

        foreach (($this->stored)() as $owner => $nodes) {
            if (array_key_exists($owner, $pending) || ($found = $after->check($nodes)) === []) {
                continue;
            }

            // Not by the message, which can list what else is on the page.
            $known = array_map(fn (Violation $violation): string => "$violation->rule $violation->path", $before->check($nodes));

            foreach ($found as $violation) {
                // What an action leads to is checked only once nothing else is wrong, so a draft that was not valid may have had this one.
                if (! in_array("$violation->rule $violation->path", $known, true) && ($known === [] || $violation->rule !== 'action')) {
                    $violations[] = new Violation($owner, $violation->path, $violation->rule, "The $owner would no longer be valid: $violation->message", $violation->found);
                }
            }
        }

        return $violations;
    }

    /**
     * Where a block is used: in the tree of another block, in a stored page, or in the header, the footer or a template of the site.
     *
     * @param  string  $type  or "<namespace>/*" for every block of that namespace
     * @return list<Violation>
     */
    public function usages(string $type): array
    {
        $violations = [];

        foreach ($this->registry()->blocks as $block) {
            if ($block->inner() !== null && ! Str::is($type, $block->type)) {
                foreach (self::find($type, $block->inner(), $block->tree === null ? '/fallback' : '/tree') as $path) {
                    $violations[] = new Violation($block->type.'/'.BlockLoader::MANIFEST, $path, 'in_use', "The block \"$block->type\" uses this block.", $type);
                }
            }
        }

        foreach (($this->stored)() as $owner => $nodes) {
            foreach ($nodes as $index => $node) {
                foreach (self::find($type, $node, "/$index") as $path) {
                    $violations[] = new Violation($owner, $path, 'in_use', "The $owner uses this block.", $type);
                }
            }
        }

        return $violations;
    }

    /**
     * @return list<string> a JSON Pointer to every use of the type
     */
    private static function find(string $type, stdClass $node, string $path): array
    {
        $found = Str::is($type, $node->type) ? ["$path/type"] : [];

        foreach (BlockRegistry::blocksIn($node) as $index => $child) {
            array_push($found, ...self::find($type, $child, "$path/children/$index"));
        }

        return $found;
    }
}
