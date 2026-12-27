<?php

namespace App\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;

#[Name('list_blocks')]
#[Description('List every installed block: type, version, kind, title, when to use it, the child types it accepts ("*" is any block, an empty list is none), and its source: "shipped" with the code, or "installed" at runtime. "review" is there for a markup block and a block with code that were sent to the site: visitors see it only when it is "approved", which an administrator does in the admin panel. "waiting" has no answer yet, and "refused" was turned down: get_block says more. A block with "data" shows what the site knows at each view, such as the newest products: its props only ask for it. "actions" is what a press on another block of the page can make it do, with the prop "action" of that one. Start here, then call get_block for the props of the ones you need.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListBlocks extends NarviTool
{
    public function run(Request $request, BlockRegistry $registry): ResponseFactory
    {
        if (($violations = $this->check($request, [])) !== []) {
            return $this->refuse($violations);
        }

        return Response::structured(['blocks' => array_map(fn (BlockDefinition $block): array => [
            'type' => $block->type,
            'version' => $block->version,
            'kind' => $block->kind,
            'source' => $block->source(),
            ...$block->review === null ? [] : ['review' => $block->review],
            'title' => $block->title,
            'description' => $block->description,
            'children' => $block->children,
            ...$block->actions === [] ? [] : ['actions' => $block->actions],
            ...$block->data === null ? [] : ['data' => $block->data->source],
        ], array_values($registry->blocks))]);
    }
}
