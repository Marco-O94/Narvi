<?php

namespace App\Mcp\Tools;

use App\Mcp\Administration;
use App\Models\Redirect;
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

#[Name('add_redirect')]
#[Description('Send the visitors of a path to a page of the site, with a permanent redirect (301). It leads to the page and not to its address, so it follows the page when that moves. "path" must be free: no page, no route of the application and no other redirect uses it. When the path of a page changes, use keep_redirect of save_page instead.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[IsOpenWorld(false)]
class AddRedirect extends NarviTool implements Administration
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->required()->max(255)
                ->description('The path to send visitors from, such as "/old-offer": segments of lowercase letters, digits and hyphens.'),
            'target' => $schema->string()->required()->max(255)
                ->description('The path of an existing page, from list_pages. Never an address of another site.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    public function run(Request $request): ResponseFactory
    {
        $violations = $this->check($request, [...Redirect::rules(), 'dry_run' => ['boolean:strict']], Redirect::messages());

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        ['path' => $path, 'target' => $target] = $request->all();
        $dryRun = $request->get('dry_run', false);

        if (! $dryRun) {
            Redirect::add($path, $target);
        }

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => 'create', 'path' => $path, 'target' => $target]);
    }
}
