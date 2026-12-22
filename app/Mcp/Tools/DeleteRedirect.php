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
use Narvi\Core\Blocks\Violation;

#[Name('delete_redirect')]
#[Description('Delete a redirect, made by hand or by a page that moved: its path answers 404 from then on. Call it with dry_run first.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class DeleteRedirect extends NarviTool implements Administration
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->required()->max(255)->description('The path of the redirect, from list_redirects.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    public function run(Request $request): ResponseFactory
    {
        $violations = $this->check($request, [
            'path' => ['required', 'string', 'max:255', self::NO_NUL],
            'dry_run' => ['boolean:strict'],
        ]);

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $redirect = Redirect::query()->whereHas('page')->firstWhere('path', $request->get('path'));

        if ($redirect === null) {
            return $this->refuse([new Violation('arguments', '/path', 'exists', 'No redirect has this path. Call list_redirects to see them.', $request->get('path'))]);
        }

        $dryRun = $request->get('dry_run', false);

        if (! $dryRun) {
            $redirect->delete();
        }

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => 'delete', 'path' => $redirect->path, 'target' => $redirect->page->path]);
    }
}
