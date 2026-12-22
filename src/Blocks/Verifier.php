<?php

namespace Narvi\Core\Blocks;

use Illuminate\Filesystem\Filesystem;
use stdClass;
use Symfony\Component\Process\Process;

/**
 * The single gate for blocks: every check a block must pass before it is used.
 *
 * Checks that read files run first. Checks that execute the components (types, render,
 * accessibility) run last, only on blocks that passed, and only when asked to.
 */
final class Verifier
{
    /** Modules a component may import. Anything else is refused. */
    private const string IMPORTED = '~(?|^\s*(?:import|export)\b[^;\'"]*?\bfrom\s*[\'"]([^\'"]+)[\'"]|^\s*import\s*[\'"]([^\'"]+)[\'"])~m';

    private const string IMPORTS = '~^(react|react/jsx-runtime|lucide-react|clsx|class-variance-authority|@/components/ui/[\w-]+|@/lib/[\w-]+)$~';

    /** shortcut: text matching, so not a sandbox; a determined author can hide these. Parse the code if untrusted primitives are ever built. */
    private const array FORBIDDEN = [
        '~dangerouslySetInnerHTML|\b(inner|outer)HTML\b|\binsertAdjacentHTML\b~' => 'Raw HTML bypasses escaping. Render text and elements instead.',
        '~\beval\(|\bnew\s+Function\b~' => 'Running code from strings is not allowed.',
        '~\bfetch\(|\bXMLHttpRequest\b|\bWebSocket\b|\bEventSource\b|\bsendBeacon\b~' => 'A block renders its props. It does not load data, and sends only a form, with BlockForm from "@/lib/block-form".',
        '~<form\b|\bformAction\b|createElement\(\s*[\'"]form\b~' => 'Send data with BlockForm from "@/lib/block-form".',
        '~<img\b|createElement\(\s*[\'"]img\b~' => 'Show an image with BlockImage from "@/lib/block-image", which loads it at the right size.',
        // Whole tags only, so that no expression, spread or alias can choose where the data of visitors goes.
        '~(?:import\s*\{\s*BlockForm\s*\}|</BlockForm\s*>|<BlockForm\s+action="/[\w-][\w./-]*"(?:\s+className=(?:"[^"]*"|(\{(?:[^{}]++|(?1))*+\})))?\s*>)(*SKIP)(*FAIL)|<?\bBlockForm\b[^>\n]*~' => 'Write BlockForm as <BlockForm action="/path"> or <BlockForm action="/path" className=...>, with the path of a route of this site as plain text: never a prop, an expression or another site.',
        '~\bimport\(|\brequire\(~' => 'Import statically, at the top of the file. For a type, use "import type".',
        '~\b(local|session)Storage\b|\bindexedDB\b|\bdocument\.cookie\b~' => 'A block does not read or write browser storage.',
    ];

    public function __construct(
        private readonly string $project,
        private readonly BlockLoader $loader = new BlockLoader,
        private readonly Filesystem $files = new Filesystem,
        private readonly int $timeout = 180,
    ) {}

    /**
     * @param  string  $directory  holds one directory per namespace, each holding one directory per block
     * @param  bool  $execute  run the checks that execute component code (needs Node)
     * @param  BlockRegistry|null  $current  check the directory as blocks to install at runtime next to these
     * @param  list<string>  $composites  more block directories to check with it: those that modules keep in their package
     */
    public function verify(string $directory, bool $execute = true, ?BlockRegistry $current = null, array $composites = []): VerificationReport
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
                ...$this->checkComponent($definition),
            ]));
        }

        $skipped = [];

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
     * What one block says about other blocks: fixture children and, for composites, the tree.
     *
     * @return list<Violation>
     */
    private function checkReferences(BlockRegistry $registry, BlockDefinition $block): array
    {
        $violations = [];

        foreach ($block->fixtures as $index => $fixture) {
            foreach ($fixture->children ?? [] as $childIndex => $child) {
                array_push($violations, ...$registry->check($child, BlockLoader::FIXTURES, "/$index/children/$childIndex"));
            }
        }

        if ($block->tree === null) {
            return $violations;
        }

        if (($cycle = $registry->cycle($block->type)) !== []) {
            return [...$violations, new Violation(BlockLoader::MANIFEST, '/tree', 'cycle', 'This composite contains itself: '.implode(' > ', $cycle).'.')];
        }

        // A tree is only as valid as what it becomes, so it is checked once per fixture.
        $seen = [];

        foreach ($block->fixtures as $fixture) {
            // An instance may leave every optional prop out, whether or not a fixture does.
            $required = (object) array_intersect_key(get_object_vars($fixture->props), array_flip($block->props->required ?? []));

            foreach (["with fixture \"$fixture->name\"" => $fixture->props, "with fixture \"$fixture->name\" and no optional props" => $required] as $case => $props) {
                foreach ($registry->check($registry->tree($block, $props), BlockLoader::MANIFEST, '/tree') as $violation) {
                    if (! isset($seen[$violation->path.' '.$violation->rule])) {
                        $seen[$violation->path.' '.$violation->rule] = true;
                        $violations[] = new Violation($violation->file, $violation->path, $violation->rule, "$violation->message ($case)", $violation->found);
                    }
                }
            }
        }

        return $violations;
    }

    /**
     * Rules on a primitive's source, checked before anything runs it.
     *
     * @return list<Violation>
     */
    private function checkComponent(BlockDefinition $block): array
    {
        if ($block->kind !== 'primitive') {
            return [];
        }

        // Comments are prose: what they mention is not what the code does.
        $source = (string) preg_replace(['~/\*.*?\*/~s', '~(?<!:)//.*$~m'], '', (string) file_get_contents($block->directory.'/'.BlockLoader::COMPONENT));
        $violations = [];

        preg_match_all(self::IMPORTED, $source, $imports);

        foreach ($imports[1] as $module) {
            if (preg_match(self::IMPORTS, $module) !== 1) {
                $violations[] = new Violation(BlockLoader::COMPONENT, '', 'import', 'A block may import only react, lucide-react, clsx, class-variance-authority, @/components/ui/* and @/lib/*.', $module);
            }
        }

        foreach (self::FORBIDDEN as $pattern => $message) {
            if (preg_match($pattern, $source, $match) === 1) {
                $violations[] = new Violation(BlockLoader::COMPONENT, '', 'forbidden', $message, $match[0]);
            }
        }

        return $violations;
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
                        'tree' => $registry->expand((object) [
                            'type' => $type,
                            'props' => $fixture->props,
                            'children' => $fixture->children ?? [],
                        ]),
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
                [...array_keys(get_object_vars($block->props->properties)), 'children'],
            ));

            $lines[] = "export const accepts$index: ComponentType<".self::type($block->props)." & { children?: ReactNode }> = B$index;";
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

        foreach (explode("\n", $process->getOutput()) as $line) {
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
        $process = new Process($command, $this->project, $environment, timeout: null);
        $process->start();
        $deadline = microtime(true) + $this->timeout;

        while ($process->isRunning()) {
            if (microtime(true) > $deadline) {
                // The test runner's workers outlive it, and one stuck in a loop would spin forever.
                // shortcut: relies on pgrep, so POSIX only; on Windows the workers are left to the runner.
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

    private function relative(string $path): string
    {
        $real = realpath($path) ?: $path;
        $project = (realpath($this->project) ?: $this->project).'/';

        return str_starts_with($real, $project) ? substr($real, strlen($project)) : $path;
    }
}
