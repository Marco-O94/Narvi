<?php

namespace Narvi\Core\Blocks;

use Closure;
use Illuminate\Filesystem\Filesystem;
use Narvi\Core\Pages\PageValidator;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;
use Throwable;

/**
 * Installs and removes blocks at runtime: the single gate for every way in.
 *
 * Only composites, which are JSON. Nothing in them is ever run.
 */
final readonly class Installer
{
    /** The file, among the installed blocks, that is locked during a change. */
    public const string LOCK = '.lock';

    /**
     * @param  string  $shipped  the directory of the blocks that come with the code
     * @param  string  $installed  the directory of the blocks installed at runtime
     * @param  Closure(): iterable<string, list<stdClass>>  $stored  every stored list of blocks, by owner, such as "page /about"
     * @param  Closure(): void  $changed  called after the installed blocks change
     * @param  array<string, list<string>>  $modules  the directories of the composites of each module, by its namespace
     */
    public function __construct(
        private string $shipped,
        private string $installed,
        private Closure $stored,
        private Closure $changed,
        private LoggerInterface $log,
        private Filesystem $files = new Filesystem,
        private array $modules = [],
    ) {}

    /**
     * Install blocks together, replacing those already installed. Unless the answer is [], nothing changed.
     *
     * @param  array<string, array<string, string>>  $blocks  by type, the content of block.json and fixtures.json
     * @return list<Violation> with <type>/<file>, or the owner of the stored blocks, as the file
     */
    public function install(array $blocks, bool $dryRun = false): array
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

        return $this->locked(function (string $staging) use ($blocks, $dryRun): array {
            foreach ($blocks as $type => $contents) {
                $this->files->makeDirectory("$staging/$type", recursive: true);

                foreach ([BlockLoader::MANIFEST, BlockLoader::FIXTURES] as $file) {
                    if (isset($contents[$file]) && $this->files->put("$staging/$type/$file", $contents[$file]) !== strlen($contents[$file])) {
                        throw new RuntimeException("Could not write $type/$file.");
                    }
                }
            }

            $current = $this->registry();
            $violations = (new Verifier($staging, new BlockLoader(reserved: array_keys($this->modules))))->verify($staging, execute: false, current: $current)->violations;

            if ($violations === []) {
                $violations = $this->brokenBlocks($current, BlockRegistry::fromDirectory($staging, $this->log)->blocks);
            }

            if ($violations === [] && ! $dryRun) {
                $this->publish($staging, array_keys($blocks));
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
            $violations = is_dir("$this->shipped/$type") || isset($this->modules[dirname($type)]) ? [] : $this->usages($type);

            if ($violations === [] && ! $dryRun) {
                $this->move("$this->installed/$type", "$staging/$type");
                ($this->changed)();
            }

            return $violations;
        });
    }

    private function registry(): BlockRegistry
    {
        return BlockRegistry::fromDirectory($this->shipped, $this->log, $this->installed, $this->modules);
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
        // Forced, because another process may create it at the same moment.
        $this->files->makeDirectory($this->installed, recursive: true, force: true);
        $lock = fopen($this->installed.'/'.self::LOCK, 'c');

        if ($lock === false || ! flock($lock, LOCK_EX)) {
            throw new RuntimeException("Could not lock [$this->installed].");
        }

        // The registry skips names that start with a dot.
        $staging = "$this->installed/.staging-".bin2hex(random_bytes(6));
        $this->files->makeDirectory($staging);

        try {
            return $change($staging);
        } finally {
            $this->files->deleteDirectory($staging);
            fclose($lock);
        }
    }

    /**
     * Move the staged blocks into place: all of them, or none when one fails.
     *
     * @param  list<string>  $types
     */
    private function publish(string $staging, array $types): void
    {
        $done = [];

        try {
            foreach ($types as $type) {
                if (is_dir("$this->installed/$type")) {
                    $this->move("$this->installed/$type", "$staging/.old/$type");
                    $done[] = ["$staging/.old/$type", "$this->installed/$type"];
                }

                $this->move("$staging/$type", "$this->installed/$type");
                $done[] = ["$this->installed/$type", "$staging/$type"];
            }
        } catch (Throwable $exception) {
            foreach (array_reverse($done) as [$from, $to]) {
                $this->move($from, $to);
            }

            throw $exception;
        }
    }

    private function move(string $from, string $to): void
    {
        $this->files->ensureDirectoryExists(dirname($to));

        if (! rename($from, $to)) {
            throw new RuntimeException("Could not move [$from] to [$to].");
        }
    }

    /**
     * What replacing blocks would break in what was stored with the previous ones.
     *
     * @param  array<string, BlockDefinition>  $blocks
     * @return list<Violation>
     */
    private function brokenBlocks(BlockRegistry $current, array $blocks): array
    {
        if (array_intersect_key($blocks, $current->blocks) === []) {
            return [];
        }

        $before = new PageValidator($current);
        $after = new PageValidator(new BlockRegistry([...$current->blocks, ...$blocks]));
        $violations = [];

        foreach (($this->stored)() as $owner => $nodes) {
            if (($found = $after->check($nodes)) === []) {
                continue;
            }

            $known = $before->check($nodes);

            foreach ($found as $violation) {
                if (! in_array($violation, $known)) {
                    $violations[] = new Violation($owner, $violation->path, $violation->rule, "The $owner would no longer be valid: $violation->message", $violation->found);
                }
            }
        }

        return $violations;
    }

    /**
     * Where a block is used: in the tree of another block, in a stored page, or in the header or footer.
     *
     * @return list<Violation>
     */
    private function usages(string $type): array
    {
        $violations = [];

        foreach ($this->registry()->blocks as $block) {
            if ($block->tree !== null && $block->type !== $type) {
                foreach (self::find($type, $block->tree, '/tree') as $path) {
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
        $found = $node->type === $type ? ["$path/type"] : [];

        foreach ($node->children as $index => $child) {
            array_push($found, ...self::find($type, $child, "$path/children/$index"));
        }

        return $found;
    }
}
