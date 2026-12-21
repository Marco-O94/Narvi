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
use Narvi\Core\Pages\PageValidator;

#[Name('validate_page')]
#[Description('Check the blocks of a page without saving anything. Returns ok and the violations found, which may not be all of them, because fixing one can reveal another: "path" is a JSON Pointer into the list you sent ("/0/children/1/props/level"), "rule" and "message" say what is wrong, "found" is the value there. Call it until ok is true, then call save_page.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ValidatePage extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return ['blocks' => $this->blocksSchema($schema)->required()];
    }

    public function run(Request $request, PageValidator $validator): ResponseFactory
    {
        if (($violations = $this->check($request, ['blocks' => ['present']])) !== []) {
            return $this->refuse($violations);
        }

        $violations = $validator->check($request->get('blocks'));

        return Response::structured(['ok' => $violations === [], 'violations' => $violations]);
    }
}
