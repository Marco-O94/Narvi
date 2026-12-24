<?php

namespace App\Mcp\Tools;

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

#[Name('delete_page')]
#[Description('Move a page to the trash: visitors stop seeing it, its path is free for another page, and restore_deleted_page brings it back for 30 days. After that it is removed for good, with its history. Call it with dry_run first and check that it names the page the user means. To only hide a page, call publish_page with published false.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class DeletePage extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required()->description('The id from list_pages.'),
            'revision' => $this->revisionSchema($schema, 'get_page or list_pages')->required(),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    protected function changesPublicSite(Request $request): bool
    {
        return self::isPublic(Page::query(), $request->get('id'));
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

        $page = Page::firstWhere('id', $request->get('id'));

        if ($page === null) {
            return $this->refuseMissingPage('id', $request->get('id'));
        }

        RevisionConflict::check('page', $request->get('revision'), $page->revision);

        $dryRun = $request->get('dry_run', false);

        if (! $dryRun) {
            $page->delete();
        }

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => 'delete', 'page' => $this->summary($page)]);
    }
}
