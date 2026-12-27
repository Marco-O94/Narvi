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
#[Description('Check the blocks of a page without saving anything. Returns ok and the violations found, which may not be all of them, because fixing one can reveal another: "path" is a JSON Pointer into the list you sent ("/0/children/1/props/level"), "rule" and "message" say what is wrong, "found" is the value there. When ok is true the page can be published: call it until then, and call save_page, which also saves an unfinished draft. "filled" lists what blocks sent without an id, a version or children would get. "wrapped" lists the ids of the core/section that save_page adds around the blocks at the top of the page that are not sections. "warnings" lists, once ok is true, what is allowed and likely a mistake, such as a link to an anchor that no block has: look at each one. With "composites" it checks these blocks too, as save_page would install them: a violation there has "<type>/block.json" as its file. To change a page together with a composite it already uses, call save_page with dry_run instead, because this tool does not know which page you are changing.')]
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
        $filled = [...self::complete($request->get('blocks'), '/blocks'), ...$this->completeComposites($request)];
        $violations = $this->check($request, ['blocks' => ['present'], 'composites' => []]);
        [$install, , $refused] = $this->composites($request, $registry, $installer);

        if (($violations = [...$violations, ...$refused]) !== []) {
            return $this->refuse($violations);
        }

        $blocks = $request->get('blocks');
        $wrapped = [];
        $warnings = [];
        $inspect = function (BlockRegistry $future) use ($blocks, $install, $registry, &$wrapped, &$warnings): array {
            [, $wrapped, $violations] = (new PageValidator($future))->inSections($blocks);
            $warnings = $violations === [] ? [...PageWarnings::for($blocks, $future), ...self::lost(array_keys($install), $future, $registry)] : [];

            return $violations;
        };
        $violations = $install === []
            ? $validator->check($blocks) ?: $inspect($registry)
            : $installer->install($install, dryRun: true, pending: ['page' => $blocks], inspect: $inspect);

        return Response::structured([
            'ok' => $violations === [],
            'violations' => self::brief($violations),
            'filled' => $filled,
            'wrapped' => $wrapped,
            'warnings' => $warnings,
        ]);
    }
}
