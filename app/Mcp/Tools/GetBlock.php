<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Violation;

#[Name('get_block')]
#[Description('Read one block in full: the JSON Schema of its props, the child types it accepts, its source ("shipped" with the code, or "installed" at runtime), and fixtures, which are examples of valid props and children. For a composite block, "tree" is what it expands to: read it to know what the block shows, and never copy it into a page.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetBlock extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->required()->description('A type from list_blocks, such as "core/heading".'),
        ];
    }

    public function run(Request $request, BlockRegistry $registry): ResponseFactory
    {
        if (($violations = $this->check($request, ['type' => ['required', 'string']])) !== []) {
            return $this->refuse($violations);
        }

        $type = $request->get('type');
        $block = $registry->blocks[$type] ?? null;

        if ($block === null) {
            return $this->refuse([
                new Violation('arguments', '/type', 'reference', 'No block of this type is installed. Installed: '.implode(', ', array_keys($registry->blocks)).'.', $type),
            ]);
        }

        return Response::structured([
            'type' => $block->type,
            'version' => $block->version,
            'kind' => $block->kind,
            'source' => $block->source(),
            'title' => $block->title,
            'description' => $block->description,
            'props' => $block->props,
            'children' => $block->children,
            'fixtures' => $block->fixtures,
            ...$block->tree === null ? [] : ['tree' => $block->tree],
        ]);
    }
}
