<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockLoader;
use Narvi\Core\Blocks\InvalidBlock;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Modules\Modules;
use RuntimeException;
use stdClass;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[Signature('narvi:make:block
    {type : Block type, as namespace/name}
    {--kind=primitive : primitive (a React component), composite (a tree of other blocks) or markup (HTML, SVG and CSS, without script)}
    {--title= : Defaults to the name in words}
    {--description= : What the block is for; an agent chooses blocks by reading it}
    {--directory=blocks : Directory holding the blocks. Outside this repository a primitive does not pass narvi:verify, which needs the npm packages installed here}
    {--json : Print the result as JSON}')]
#[Description('Create a block that already passes narvi:verify, to edit from there')]
class MakeBlock extends Command
{
    private const string DESCRIPTION = 'TODO: rewrite this. Say what the block is for: an agent chooses blocks by reading it.';

    private const string COMPONENT = <<<'TSX'
        type Props = { text: string };

        export default function %s({ text }: Props) {
            return <p>{text}</p>;
        }

        TSX;

    public function handle(Modules $modules): int
    {
        try {
            $result = ['ok' => true, ...$this->create($modules)];
        } catch (Throwable $exception) {
            // Whatever goes wrong, an agent reading --json must get JSON.
            $result = ['ok' => false, 'error' => $exception->getMessage()];
        }

        if ($this->option('json')) {
            // Raw: the console would otherwise read "<...>" in a path as a style tag and drop it.
            $this->output->writeln((string) json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), OutputInterface::OUTPUT_RAW);
        } elseif (isset($result['error'])) {
            $this->error($result['error']);
        } else {
            $this->info("Created {$result['type']} in {$result['directory']}. Next:");

            foreach ($result['next'] as $step) {
                $this->line('  - '.$step);
            }
        }

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array{type: string, directory: string, files: list<string>, next: list<string>}
     */
    private function create(Modules $modules): array
    {
        $type = (string) $this->argument('type');
        $kind = (string) $this->option('kind');
        $directory = (string) $this->option('directory');

        // Checked before anything reads them as text: the rest assumes valid UTF-8.
        if (! mb_check_encoding($type.$kind.$directory, 'UTF-8') || preg_match('~^[a-z][a-z0-9-]*/[a-z][a-z0-9-]*$~D', $type) !== 1) {
            throw new RuntimeException('The type must be namespace/name, in lowercase letters, digits and hyphens.');
        }

        if (trim($directory, '/') === '') {
            throw new RuntimeException('Pass the directory that holds the blocks.');
        }

        $blocks = rtrim(Str::chopStart($directory, base_path().'/'), '/');
        $root = preg_match('~^(/|[a-z]:[\\\\/])~i', $blocks) === 1 ? $blocks : base_path($blocks);
        $name = Str::after($type, '/');

        if (! in_array($kind, ['primitive', 'composite', 'markup'], true)) {
            throw new RuntimeException("Unknown kind \"$kind\". Use primitive, composite or markup.");
        }

        if (realpath($root) === realpath(base_path('blocks')) && array_key_exists(Str::before($type, '/'), $modules->composites())) {
            throw new RuntimeException('That namespace belongs to a module. Create the block in the blocks/ directory of the module, or choose another namespace.');
        }

        [$content, $props] = match ($kind) {
            'primitive' => $this->primitive(),
            'markup' => $this->markup(),
            default => $this->composite($root, $blocks),
        };

        $manifest = $this->encode([
            'contract' => 1,
            'type' => $type,
            'version' => 1,
            'kind' => $kind,
            'title' => $this->option('title') ?: Str::limit(Str::headline($name), 60, ''),
            'description' => $this->option('description') ?: self::DESCRIPTION,
            ...$content,
        ]);

        // Also what keeps a type such as "../x" from becoming a path.
        $violations = (new SchemaValidator)->check(json_decode($manifest), SchemaValidator::SCHEMA_PREFIX.'block.json', BlockLoader::MANIFEST);

        if ($violations !== []) {
            throw new RuntimeException('Invalid block. '.implode(' ', array_map(
                fn (Violation $violation): string => ltrim($violation->path, '/').": $violation->message.",
                $violations,
            )));
        }

        if (file_exists("$root/$type") || is_link("$root/$type")) {
            throw new RuntimeException("$blocks/$type already exists. Edit it, or choose another type.");
        }

        $files = [
            BlockLoader::MANIFEST => $manifest."\n",
            BlockLoader::FIXTURES => $this->encode([['name' => 'default', 'props' => $props]])."\n",
        ];

        if ($kind === 'primitive') {
            // The suffix keeps the name clear of the globals of JavaScript, such as "Object".
            $files[BlockLoader::COMPONENT] = sprintf(self::COMPONENT, Str::studly($name).'Block');
        }

        File::makeDirectory("$root/$type", recursive: true);

        try {
            foreach ($files as $file => $source) {
                if (File::put("$root/$type/$file", $source) !== strlen($source)) {
                    throw new RuntimeException("Could not write $blocks/$type/$file.");
                }
            }
        } catch (Throwable $exception) {
            // Half a block would make the next attempt fail with "already exists".
            File::deleteDirectory("$root/$type");

            throw $exception;
        }

        return [
            'type' => $type,
            'directory' => "$blocks/$type",
            'files' => array_map(fn (string $file): string => "$blocks/$type/$file", array_keys($files)),
            'next' => [
                "Edit $blocks/$type/block.json: ".($this->option('description') ? '' : 'rewrite the description, ').'declare the props'.match ($kind) {
                    'primitive' => ' and the accepted children.',
                    'markup' => ' and write the markup and the style. A press is <button action="{{open}}"> with the prop "action" of core/button, an image that repeats is url({{paper}}) in the style, and blocks go in <slot></slot>: see "Markup blocks" in docs/blocks.md.',
                    default => ' and build the tree.',
                },
                ...($kind === 'primitive' ? ["Edit $blocks/$type/index.tsx: render those props."] : []),
                "Edit $blocks/$type/fixtures.json: one example per case worth testing.",
                'Run php artisan narvi:verify '.self::shell($blocks).' --json and fix every violation.',
            ],
        ];
    }

    /**
     * @return array{array<string, mixed>, stdClass} the rest of the manifest, and the fixture's props
     */
    private function primitive(): array
    {
        return [[
            'props' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['text'],
                'properties' => [
                    'text' => ['type' => 'string', 'role' => 'text', 'minLength' => 1, 'description' => 'The text to show.'],
                ],
            ],
            'children' => [],
        ], (object) ['text' => 'Hello']];
    }

    /**
     * The same text as a primitive starts with.
     *
     * @return array{array<string, mixed>, stdClass} the rest of the manifest, and the fixture's props
     */
    private function markup(): array
    {
        [$content, $props] = $this->primitive();

        return [[...$content, 'markup' => '<p class="text">{{text}}</p>', 'style' => '.text { color: var(--foreground); }'], $props];
    }

    /**
     * A composite that wraps one installed primitive and binds each of its props.
     *
     * @return array{array<string, mixed>, stdClass} the rest of the manifest, and the fixture's props
     */
    private function composite(string $root, string $blocks): array
    {
        $block = $this->firstPrimitive($root)
            ?? throw new RuntimeException("A composite is a tree of existing blocks, and $blocks has no valid primitive block yet. Create one first: php artisan narvi:make:block <namespace/name> --directory=".self::shell($blocks));

        // The fixture already passes with these children, so the same tree does too.
        $fixture = $block->fixtures[0];
        $names = array_keys(get_object_vars($block->props->properties));

        return [[
            'props' => $block->props,
            'children' => [],
            'tree' => [
                'type' => $block->type,
                'version' => $block->version,
                'props' => (object) array_combine($names, array_map(fn (string $name): array => ['$bind' => $name], $names)),
                'children' => array_map($this->template(...), $fixture->children ?? []),
            ],
        ], $fixture->props];
    }

    private function firstPrimitive(string $root): ?BlockDefinition
    {
        $directories = fn (string $path): array => is_dir($path)
            ? array_map(fn (string $entry): string => "$path/$entry", array_diff(scandir($path) ?: [], ['.', '..']))
            : [];

        // The blocks of Narvi first: a block that wraps one of a module fails once the module is removed.
        $namespaces = $directories($root);
        usort($namespaces, fn (string $a, string $b): int => (basename($b) === 'core') <=> (basename($a) === 'core'));

        foreach (array_merge([], ...array_map($directories, $namespaces)) as $path) {
            if (! is_dir($path)) {
                continue;
            }

            try {
                $block = (new BlockLoader)->load($path);
            } catch (InvalidBlock) {
                continue;
            }

            if ($block->kind === 'primitive' && str_ends_with($path, '/'.$block->type)) {
                return $block;
            }
        }

        return null;
    }

    /**
     * A block instance as a tree node, which has no id.
     */
    private function template(stdClass $instance): stdClass
    {
        $node = clone $instance;
        unset($node->id);
        $node->children = array_map($this->template(...), $instance->children);

        return $node;
    }

    /**
     * A path as it can be pasted into a shell.
     */
    private static function shell(string $path): string
    {
        return preg_match('~^[\w./-]+$~', $path) === 1 ? $path : escapeshellarg($path);
    }

    private function encode(mixed $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
