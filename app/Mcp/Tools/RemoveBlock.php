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
use Narvi\Core\Blocks\Installer;

#[Name('remove_block')]
#[Description('Remove for good a block that was added to the site. Only one with source "installed" can be removed. Refused while a stored page, drafts included, the header or footer of the site, or another installed block uses it: the violations say where. A block with source "shipped" stays. To be able to put it back, read it with get_block first.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class RemoveBlock extends NarviTool implements Administration
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->required()->description('A type from list_blocks with source "installed", such as "site/intro".'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    protected function changesPublicSite(Request $request): bool
    {
        // A block that something uses is not removed.
        return false;
    }

    public function run(Request $request, Installer $installer): ResponseFactory
    {
        $violations = $this->check($request, [
            'type' => ['required', 'string'],
            'dry_run' => ['boolean:strict'],
        ]);

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $type = $request->get('type');
        $dryRun = $request->get('dry_run', false);
        $violations = $installer->remove($type, $dryRun);

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => 'remove', 'type' => $type]);
    }
}
