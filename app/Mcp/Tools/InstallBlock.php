<?php

namespace App\Mcp\Tools;

use App\Mcp\Administration;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Core\Blocks\BlockLoader;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Blocks\Violation;

#[Name('install_block')]
#[Description('Install a composite block, or replace one with source "installed": a JSON tree of blocks that are already installed, usable in pages at once, without a build. Only kind "composite" is accepted, outside the "core" namespace and those of the modules, and a block with source "shipped" cannot be replaced. Replacing a block changes every page that uses it at once, and is refused when it would make a stored page, the header or footer of the site, or another block not valid. Every fixture is checked against the tree.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class InstallBlock extends NarviTool implements Administration
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'block' => $schema->object()->required()
                ->description('The content of block.json: contract (1), type such as "site/intro", version (1), kind ("composite"), title, description, props (JSON Schema), children ([]) and tree. In the tree, a prop value of {"$bind": "name"} takes the value of the prop "name" of this block. get_block shows the props the blocks of the tree take.'),
            'fixtures' => $schema->array()->required()->min(1)->max(50)->items($schema->object())
                ->description('The content of fixtures.json: examples of valid props, each {"name": "default", "props": {...}}. Cover the shortest and the fullest content.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    public function run(Request $request, Installer $installer, BlockRegistry $registry): ResponseFactory
    {
        $violations = $this->check($request, [
            'block' => ['required'],
            'fixtures' => ['present'],
            'dry_run' => ['boolean:strict'],
        ]);

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $block = $request->get('block');
        $type = $block->type ?? null;
        $dryRun = $request->get('dry_run', false);

        if (! is_string($type)) {
            return $this->refuse([new Violation('arguments', '/block', 'argument', 'The block must be an object with a text "type", such as "site/intro".')]);
        }

        $files = [];

        foreach ([BlockLoader::MANIFEST => 'block', BlockLoader::FIXTURES => 'fixtures'] as $file => $argument) {
            $json = json_encode($request->get($argument), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            if ($json === false) {
                return $this->refuse([new Violation('arguments', "/$argument", 'argument', "The $argument cannot be stored as JSON. Remove numbers too large to represent, such as 1e999.")]);
            }

            $files[$file] = $json;
        }

        $violations = $installer->install([$type => $files], $dryRun);

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        return Response::structured([
            'ok' => true,
            'dry_run' => $dryRun,
            'action' => isset($registry->blocks[$type]) ? 'replace' : 'install',
            'type' => $type,
        ]);
    }
}
