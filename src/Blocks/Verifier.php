<?php

namespace Narvi\Core\Blocks;

use Illuminate\Filesystem\Filesystem;
use stdClass;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * The single gate for blocks: every check a block must pass before it is used.
 *
 * Checks that read files run first: the rules on the source of the components need Node, to parse them. Checks that
 * execute the components (types, render, accessibility) run last, only on blocks that passed, and only when asked to.
 */
final class Verifier
{
    /** Parses the components with TypeScript, and never runs them. */
    private const string SOURCE_RULES = 'resources/js/blocks/verify-source.mjs';

    /**
     * @param  string  $project  what the paths of the violations are relative to
     * @param  string|null  $tools  the directory with the source rules and node_modules, when it is another one
     */
    public function __construct(
        private readonly string $project,
        private readonly BlockLoader $loader = new BlockLoader,
        private readonly Filesystem $files = new Filesystem,
        private readonly int $timeout = 180,
        private readonly ?string $tools = null,
    ) {}

    /**
     * @param  string  $directory  holds one directory per namespace, each holding one directory per block
     * @param  bool  $execute  run the checks that execute component code, which need Node. Without them, a server without Node leaves the source rules out too
     * @param  BlockRegistry|null  $current  check the directory as blocks to install at runtime next to these
     * @param  list<string>  $composites  more block directories to check with it: those that modules keep in their package
     * @param  list<string>|null  $sources  the sources that answer, as <module>/<name>. Null does not look
     */
    public function verify(string $directory, bool $execute = true, ?BlockRegistry $current = null, array $composites = [], ?array $sources = null): VerificationReport
    {
        $violations = [];
        $definitions = [];
        $directories = [];

        if (! is_dir($directory)) {
            return new VerificationReport([], [new Violation($directory, '', 'directory', 'The directory does not exist.')]);
        }

        foreach ([...$this->blockDirectories($directory, $violations), ...$composites] as $path) {
            $namespace = basename(dirname($path));
            $expected = $namespace.'/'.basename($path);

            if (isset($directories[$expected])) {
                $violations[] = new Violation($this->relative($path), '', 'shipped', "The same block is in {$directories[$expected]}, which hides this one. Remove one of the two.", $expected);

                continue;
            }

            $directories[$expected] = $this->relative($path);

            try {
                $definition = $this->loader->load($path, $namespace, installed: $current !== null);
            } catch (InvalidBlock $exception) {
                array_push($violations, ...$this->within($directories[$expected], $exception->violations));

                continue;
            }

            if ($definition->type !== $expected) {
                $violations[] = new Violation($directories[$expected].'/'.BlockLoader::MANIFEST, '/type', 'directory', "The directory says this block is \"$expected\".", $definition->type);

                continue;
            }

            $definitions[$expected] = $definition;
        }

        $existing = $current->blocks ?? [];
        $registry = new BlockRegistry([...$existing, ...$definitions]);

        // Replacing a block can break the composites that use it.
        $dependents = array_filter($existing, fn (BlockDefinition $block): bool => ! isset($definitions[$block->type])
            && array_any(array_keys($definitions), fn (string $type): bool => isset($existing[$type]) && $registry->uses($block->type, $type)));

        foreach ($dependents as $type => $dependent) {
            $directories[$type] = $type;
        }

        foreach ([...$definitions, ...$dependents] as $type => $definition) {
            array_push($violations, ...$this->within($directories[$type], [
                // A block that failed its own checks is already reported: not also as missing.
                ...array_filter(
                    $this->checkReferences($registry, $definition),
                    fn (Violation $violation): bool => $violation->rule !== 'reference' || ! isset($directories[$violation->found]),
                ),
            ]));
        }

        foreach ($sources === null ? [] : $definitions as $type => $definition) {
            if ($definition->data !== null && ! in_array($definition->data->source, $sources, true)) {
                $violations[] = new Violation($directories[$type].'/'.BlockLoader::MANIFEST, '/data/source', 'source', 'No installed module answers this source, so visitors would not see the block. Registered: '.(implode(', ', $sources) ?: 'none').'.', $definition->data->source);
            }
        }

        $skipped = [];
        $primitives = array_filter($definitions, fn (BlockDefinition $block): bool => $block->kind === 'primitive');

        if ($primitives !== []) {
            $missing = ! self::readsSource($this->tools());

            if ($missing && ! $execute) {
                $skipped[] = 'Component source: it needs Node and the Node dependencies.';
            } else {
                array_push($violations, ...($missing
                    ? [new Violation('package.json', '', 'tooling', 'Node or its dependencies are missing. Install Node, then run "npm install".')]
                    : $this->checkSource($primitives, $directories)));
            }
        }

        if ($violations !== []) {
            $skipped[] = 'Types, render and accessibility: fix the violations above first.';
        } elseif ($definitions === []) {
            // Nothing to execute.
        } elseif (! $execute) {
            $skipped[] = 'Types, render and accessibility: not requested.';
        } else {
            $violations = $this->execute($registry, $directories);
        }

        return new VerificationReport(array_values($directories), $violations, $skipped);
    }

    /**
     * The block directories, two levels down: <namespace>/<name>.
     *
     * @param  list<Violation>  $violations
     * @return list<string>
     */
    private function blockDirectories(string $directory, array &$violations): array
    {
        $misplaced = fn (string $path): Violation => new Violation($this->relative($path), '', 'directory', 'A block lives at <directory>/<namespace>/<name>/. Pass the directory that holds the namespaces.');
        $entries = fn (string $path): array => array_values(array_filter(
            array_diff(scandir($path) ?: [], ['.', '..']),
            fn (string $entry): bool => is_dir($path.'/'.$entry),
        ));

        if (is_file($directory.'/'.BlockLoader::MANIFEST)) {
            $violations[] = $misplaced($directory);
        }

        $found = [];

        foreach ($entries($directory) as $namespace) {
            if (is_file("$directory/$namespace/".BlockLoader::MANIFEST)) {
                $violations[] = $misplaced("$directory/$namespace");
            }

            foreach ($entries("$directory/$namespace") as $name) {
                $found[] = "$directory/$namespace/$name";
            }
        }

        return $found;
    }

    /**
     * What one block says about other blocks: fixture children, the tree of a composite and the fallback of a primitive.
     *
     * @return list<Violation>
     */
    private function checkReferences(BlockRegistry $registry, BlockDefinition $block): array
    {
        $violations = [];

        foreach ($block->fixtures as $index => $fixture) {
            // A markup block has a part for each press.
            if ($block->tree === null && $block->drawing === null) {
                array_push($violations, ...Actions::ofProps($fixture->props, $block->props, BlockLoader::FIXTURES, "/$index/props"));
            }

            foreach ($fixture->children ?? [] as $childIndex => $child) {
                array_push($violations, ...$registry->check($child, BlockLoader::FIXTURES, "/$index/children/$childIndex"));
            }
        }

        if ($block->inner() === null) {
            return $violations;
        }

        $place = $block->tree === null ? '/fallback' : '/tree';

        if (($cycle = $registry->cycle($block->type)) !== []) {
            return [...$violations, new Violation(BlockLoader::MANIFEST, $place, 'cycle', 'This block contains itself: '.implode(' > ', $cycle).'.')];
        }

        foreach ($block->fallback === null ? [] : BlockRegistry::places($block->fallback) as $path => $around) {
            $holder = $registry->blocks[array_last($around)] ?? null;

            if ($holder !== null && ! in_array('*', $holder->children, true) && array_diff($block->children, $holder->children) !== []) {
                $violations[] = new Violation(BlockLoader::MANIFEST, "/fallback$path", 'children', "\"$holder->type\" does not accept each block that this one can hold. Accepted there: ".json_encode($holder->children, JSON_UNESCAPED_SLASHES).', and here: '.json_encode($block->children, JSON_UNESCAPED_SLASHES).'. Put {"$bind": "children"} in a block that does, such as a core/stack.');
            }
        }

        // A tree is only as valid as what it becomes, so it is checked once per fixture.
        $seen = [];

        foreach ($block->fixtures as $fixture) {
            // An instance may leave every optional prop out, whether or not a fixture does.
            $required = (object) array_intersect_key(get_object_vars($fixture->props), array_flip($block->props->required ?? []));

            foreach (["with fixture \"$fixture->name\"" => $fixture->props, "with fixture \"$fixture->name\" and no optional props" => $required] as $case => $props) {
                $found = $registry->check($registry->tree($block, $props), BlockLoader::MANIFEST, $place);

                if ($found === []) {
                    $instance = $block->tree === null
                        ? $registry->tree($block, $props, '')
                        : (object) ['id' => '', 'type' => $block->type, 'version' => $block->version, 'props' => $props, 'children' => []];
                    $found = array_map(
                        fn (Violation $violation): Violation => new Violation($violation->file, $place, $violation->rule, $violation->message, $violation->found),
                        (new Actions($registry))->check([$instance], BlockLoader::MANIFEST, onlyInside: true),
                    );
                }

                foreach ($found as $violation) {
                    if (! isset($seen[$violation->path.' '.$violation->rule])) {
                        $seen[$violation->path.' '.$violation->rule] = true;
                        $violations[] = new Violation($violation->file, $violation->path, $violation->rule, "$violation->message ($case)", $violation->found);
                    }
                }
            }
        }

        // The page puts the block in a section, which is no place for another.
        if ($violations === [] && $block->tree === null && $registry->expand($registry->tree($block, $block->fixtures[0]->props))->type === 'core/section') {
            $violations[] = new Violation(BlockLoader::MANIFEST, '/fallback/type', 'section', 'A fallback stands inside the section that the page gives the block, so it cannot start with one. Start it with a core/stack or a core/box.', $block->fallback?->type);
        }

        return $violations;
    }

    /**
     * Rules on the source of the primitives, checked before anything runs them.
     *
     * @param  array<string, BlockDefinition>  $primitives
     * @param  array<string, string>  $directories  relative block directory by type
     * @return list<Violation>
     */
    private function checkSource(array $primitives, array $directories): array
    {
        $files = [];

        foreach ($primitives as $type => $block) {
            $files[$block->directory.'/'.BlockLoader::COMPONENT] = $directories[$type].'/'.BlockLoader::COMPONENT;
        }

        $process = $this->run(['node', $this->tools().'/'.self::SOURCE_RULES, ...array_keys($files)]);
        $found = $process?->isSuccessful() ? json_decode($process->getOutput()) : null;

        // No answer is not a pass.
        if (! is_array($found)) {
            return [new Violation(self::SOURCE_RULES, '', 'tooling', 'The components could not be parsed. '.mb_substr(trim((string) $process?->getErrorOutput()), -2000))];
        }

        return array_values(array_map(
            fn (stdClass $violation): Violation => new Violation($files[$violation->file], $violation->path, $violation->rule, $violation->message, $violation->found),
            $found,
        ));
    }

    /**
     * Type-check every primitive against its props schema, then render every fixture and audit it.
     *
     * @param  array<string, string>  $directories  relative block directory by type
     * @return list<Violation>
     */
    private function execute(BlockRegistry $registry, array $directories): array
    {
        if (! is_file($this->project.'/node_modules/.bin/vp')) {
            return [new Violation('package.json', '', 'tooling', 'Node dependencies are missing. Run "npm install".')];
        }

        $work = $this->project.'/storage/framework/cache/narvi-verify/'.bin2hex(random_bytes(6));
        $this->files->makeDirectory($work, recursive: true);

        try {
            $primitives = array_values(array_filter($registry->blocks, fn (BlockDefinition $block): bool => $block->kind === 'primitive'));

            $this->files->put($work.'/registry.ts', $this->registrySource($primitives));
            $this->files->put($work.'/tsconfig.json', (string) json_encode([
                'extends' => $this->project.'/tsconfig.json',
                'include' => ['./registry.ts', $this->project.'/resources/js/**/*.d.ts'],
            ]));

            $cases = [];

            foreach ($registry->blocks as $type => $block) {
                foreach ($block->fixtures as $index => $fixture) {
                    $cases[] = [
                        'file' => $directories[$type].'/'.BlockLoader::FIXTURES,
                        'path' => "/$index",
                        'tree' => $registry->example((object) [
                            'type' => $type,
                            'props' => $fixture->props,
                            'children' => $fixture->children ?? [],
                        ], $fixture->data ?? null),
                    ];
                }
            }

            $this->files->put($work.'/cases.json', json_encode([
                'components' => array_map(fn (BlockDefinition $block): array => [
                    'type' => $block->type,
                    'module' => $block->directory.'/'.BlockLoader::COMPONENT,
                    'file' => $directories[$block->type].'/'.BlockLoader::COMPONENT,
                ], $primitives),
                'cases' => $cases,
            ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE, 512));

            return [
                ...$this->checkTypes($work, $primitives, $directories),
                ...$this->checkRender($work),
            ];
        } finally {
            $this->files->deleteDirectory($work);
        }
    }

    /**
     * One module importing every primitive, typed by the props its schema promises.
     *
     * @param  list<BlockDefinition>  $primitives
     */
    private function registrySource(array $primitives): string
    {
        $lines = ["import type { ComponentProps, ComponentType, ReactNode } from 'react';"];

        foreach ($primitives as $index => $block) {
            $lines[] = "import B$index from ".json_encode($block->directory.'/index').';';
        }

        foreach ($primitives as $index => $block) {
            $names = implode(' | ', array_map(
                fn (int|string $name): string => (string) json_encode((string) $name),
                [...array_keys(get_object_vars($block->props->properties)), 'children', ...$block->data === null ? [] : ['data']],
            ));

            $data = $block->data === null ? '' : ' & { data: '.self::type($block->data->schema).' }';
            $lines[] = "export const accepts$index: ComponentType<".self::type($block->props)."$data & { children?: ReactNode }> = B$index;";
            $lines[] = "export const declared$index: [Exclude<keyof ComponentProps<typeof B$index>, $names>] extends [never] ? true : false = true;";

            if ($block->children !== []) {
                $lines[] = "export const nests$index: 'children' extends keyof ComponentProps<typeof B$index> ? true : false = true;";
            }
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * The TypeScript type of the values a props schema accepts.
     */
    public static function type(stdClass $schema): string
    {
        if (property_exists($schema, 'const')) {
            return (string) json_encode($schema->const);
        }

        if (isset($schema->enum)) {
            return implode(' | ', array_map(fn (mixed $value): string => (string) json_encode($value), $schema->enum));
        }

        $types = array_map(fn (string $type): string => match ($type) {
            'string' => 'string',
            'number', 'integer' => 'number',
            'boolean' => 'boolean',
            'null' => 'null',
            'array' => 'Array<'.self::type($schema->items).'>',
            'object' => '{ '.implode(' ', array_map(
                fn (string $name): string => json_encode($name).(in_array($name, $schema->required ?? [], true) ? '' : '?').': '.self::type($schema->properties->{$name}).';',
                array_map(strval(...), array_keys(get_object_vars($schema->properties))),
            )).' }',
            default => 'unknown',
        }, (array) ($schema->type ?? []));

        return $types === [] ? 'unknown' : implode(' | ', $types);
    }

    /**
     * @param  list<BlockDefinition>  $primitives
     * @param  array<string, string>  $directories
     * @return list<Violation>
     */
    private function checkTypes(string $work, array $primitives, array $directories): array
    {
        $process = $this->run([$this->project.'/node_modules/.bin/tsc', '--noEmit', '--pretty', 'false', '-p', $work.'/tsconfig.json']);

        if ($process === null) {
            return [new Violation('tsconfig.json', '', 'types', sprintf('The type check did not finish in %d seconds.', $this->timeout))];
        }

        if ($process->isSuccessful()) {
            return [];
        }

        $registry = explode("\n", $this->files->get($work.'/registry.ts'));
        $violations = [];

        foreach (preg_split('~\R~', $process->getOutput()) ?: [] as $line) {
            if (preg_match('~^(.+?)\((\d+),\d+\): error TS\d+: (.*)$~', $line, $match) !== 1) {
                // tsc explains an error on indented lines below it.
                if ($violations !== [] && str_starts_with($line, ' ')) {
                    $last = array_pop($violations);
                    $violations[] = new Violation($last->file, $last->path, $last->rule, $last->message.' '.trim($line));
                }

                continue;
            }

            $file = str_starts_with($match[1], '/') ? $match[1] : $this->project.'/'.$match[1];

            if (realpath($file) === realpath($work.'/registry.ts') && preg_match('~^(?:import B|export const ([a-z]+))(\d+)\b~', $registry[(int) $match[2] - 1] ?? '', $line) === 1) {
                // Every line of the registry is about one block: report it there, saying what the line tests.
                $file = $this->project.'/'.$directories[$primitives[(int) $line[2]]->type].'/'.BlockLoader::COMPONENT;
                $match[3] = match ($line[1]) {
                    'accepts' => 'The component does not accept the props its schema declares. '.$match[3],
                    'declared' => 'The component takes a prop its schema does not declare, so it would never receive it.',
                    'nests' => 'The block accepts child blocks, but the component has no "children" prop to render them.',
                    default => 'The component must be the default export of index.tsx. '.$match[3],
                };
            }

            $violations[] = new Violation($this->relative($file), '', 'types', $match[3]);
        }

        return $violations !== [] ? $violations : [new Violation('tsconfig.json', '', 'types', trim($process->getOutput().$process->getErrorOutput()))];
    }

    /**
     * @return list<Violation>
     */
    private function checkRender(string $work): array
    {
        $process = $this->run([$this->project.'/node_modules/.bin/vp', 'test', 'run', 'resources/js/blocks/verify.test.tsx'], ['NARVI_VERIFY_DIR' => $work]);

        if ($process === null) {
            return [new Violation('resources/js/blocks/verify.test.tsx', '', 'render', sprintf('Rendering did not finish in %d seconds. A component probably loops forever.', $this->timeout))];
        }

        if (! is_file($work.'/results.json')) {
            return [new Violation('resources/js/blocks/verify.test.tsx', '', 'render', 'The render check did not finish: '.mb_substr(trim($process->getOutput().$process->getErrorOutput()), -2000))];
        }

        return array_values(array_map(
            fn (stdClass $result): Violation => new Violation($result->file, $result->path, $result->rule, $result->message, $result->found ?? null),
            json_decode($this->files->get($work.'/results.json'), flags: JSON_THROW_ON_ERROR),
        ));
    }

    /**
     * Run a tool to its end, or return null after stopping it and everything it started.
     *
     * @param  list<string>  $command
     * @param  array<string, string>  $environment
     */
    private function run(array $command, array $environment = []): ?Process
    {
        // Timed here, not by Process: it stops the tool first, and its workers then belong to nobody.
        $process = new Process($command, $this->tools(), $environment, timeout: null);
        $process->start();
        $deadline = microtime(true) + $this->timeout;

        while ($process->isRunning()) {
            if (microtime(true) > $deadline) {
                // The test runner's workers outlive it, and one stuck in a loop would spin forever.
                // Symfony ends them itself on Windows, so this needs only pgrep.
                $this->kill((int) $process->getPid());
                $process->stop(0);

                return null;
            }

            usleep(50_000);
        }

        return $process;
    }

    private function kill(int $pid): void
    {
        if ($pid <= 0 || ! function_exists('posix_kill')) {
            return;
        }

        foreach (preg_split('~\s+~', trim((string) shell_exec('pgrep -P '.$pid.' 2>/dev/null')), flags: PREG_SPLIT_NO_EMPTY) ?: [] as $child) {
            $this->kill((int) $child);
        }

        posix_kill($pid, 9);
    }

    /**
     * @param  list<Violation>  $violations
     * @return list<Violation>
     */
    private function within(string $directory, array $violations): array
    {
        return array_map(
            fn (Violation $violation): Violation => new Violation($directory.'/'.$violation->file, $violation->path, $violation->rule, $violation->message, $violation->found),
            $violations,
        );
    }

    /**
     * Whether there is Node with what the source rules need, in a directory that holds them.
     */
    public static function readsSource(string $tools): bool
    {
        return (new ExecutableFinder)->find('node') !== null && is_dir("$tools/node_modules/typescript");
    }

    private function tools(): string
    {
        return $this->tools ?? $this->project;
    }

    private function relative(string $path): string
    {
        $real = realpath($path) ?: $path;
        $project = (realpath($this->project) ?: $this->project).DIRECTORY_SEPARATOR;

        return str_starts_with($real, $project) ? str_replace(DIRECTORY_SEPARATOR, '/', substr($real, strlen($project))) : $path;
    }
}
