<?php

namespace App\Mcp\Tools;

use App\PageWarnings;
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
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Pages\PageValidator;

#[Name('validate_page')]
#[Description('Check the blocks of a page without saving anything. Returns ok and the violations found, which may not be all of them, because fixing one can reveal another: "path" is a JSON Pointer into the list you sent ("/0/children/1/props/level"), "rule" and "message" say what is wrong, "found" is the value there. Call it until ok is true, then call save_page. "warnings" lists, once ok is true, what is allowed and likely a mistake, such as a link to an anchor that no block has: look at each one. With "composites" it checks these blocks too, as save_page would install them: a violation there has "<type>/block.json" as its file. To change a page together with a composite it already uses, call save_page with dry_run instead, because this tool does not know which page you are changing.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ValidatePage extends NarviTool
{
    use TakesComposites;

    public function schema(JsonSchema $schema): array
    {
        return ['blocks' => $this->blocksSchema($schema)->required(), 'composites' => $this->compositesSchema($schema)];
    }

    public function run(Request $request, PageValidator $validator, BlockRegistry $registry, Installer $installer): ResponseFactory
    {
        $violations = $this->check($request, ['blocks' => ['present'], 'composites' => []]);
        [$install, , $refused] = $this->composites($request, $registry, $installer);

        if (($violations = [...$violations, ...$refused]) !== []) {
            return $this->refuse($violations);
        }

        $blocks = $request->get('blocks');
        $violations = $install === [] ? $validator->check($blocks) : $installer->install($install, dryRun: true, pending: ['page' => $blocks], inspect: function (BlockRegistry $future) use (&$registry): void {
            $registry = $future;
        });

        return Response::structured([
            'ok' => $violations === [],
            'violations' => $violations,
            'warnings' => $violations === [] ? PageWarnings::for($blocks, $registry) : [],
        ]);
    }
}
