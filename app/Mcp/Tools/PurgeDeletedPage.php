<?php

namespace App\Mcp\Tools;

use App\Mcp\Administration;
use App\Models\Page;
use App\RevisionConflict;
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

#[Name('purge_deleted_page')]
#[Description('Remove a page of the trash for good, with its history and its redirects: nobody can bring it back. The trash empties itself after 30 days, so call this only when the user asks for it. Call it with dry_run first and check that it names the page the user means.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class PurgeDeletedPage extends NarviTool implements Administration
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required()->description('The id from list_deleted_pages.'),
            'revision' => $this->revisionSchema($schema, 'list_deleted_pages')->required(),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    protected function changesPublicSite(Request $request): bool
    {
        // Nobody sees the trash, and the redirects to it answer 404 already.
        return false;
    }

    public function run(Request $request): ResponseFactory
    {
        $violations = $this->check($request, [
            'id' => ['required', 'integer:strict'],
            'revision' => ['required', 'integer:strict'],
            'dry_run' => ['boolean:strict'],
        ]);

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $page = Page::onlyTrashed()->firstWhere('id', $request->get('id'));

        if ($page === null) {
            return $this->refuseMissingDeletedPage($request->get('id'));
        }

        RevisionConflict::check('page', $request->get('revision'), $page->revision, 'list_deleted_pages');

        $dryRun = $request->get('dry_run', false);

        if (! $dryRun) {
            $page->forceDelete();
        }

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => 'purge', 'page' => $this->summary($page)]);
    }
}
