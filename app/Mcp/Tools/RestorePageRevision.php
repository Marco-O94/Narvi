<?php

namespace App\Mcp\Tools;

use App\Models\Page;
use App\Models\Revision;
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
use Narvi\Core\Pages\PageValidator;

#[Name('restore_page_revision')]
#[Description('Go back to an earlier version of a page. It brings back a state from list_page_revisions: the path, title, description, share image, noindex, blocks, and whether the page is public. It is a new change, so the state it replaces goes to the history and can be restored too. It is refused when the old state is no longer valid, such as when a block it uses was removed. Call it with dry_run first: "page" in the result is what the page would become, and when it is published visitors see it at once.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class RestorePageRevision extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required()->description('The id from list_pages.'),
            'restore' => $schema->integer()->required()->description('The revision to bring back, from list_page_revisions.'),
            'revision' => $this->revisionSchema($schema, 'get_page')->required(),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    public function run(Request $request, PageValidator $validator): ResponseFactory
    {
        $violations = $this->check($request, [
            'id' => ['required', 'integer:strict'],
            'restore' => ['required', 'integer:strict'],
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

        $restore = $request->get('restore');
        $content = Revision::content($page->id, $restore);

        if ($content === null) {
            return $this->refuseMissingRevision($restore, 'list_page_revisions');
        }

        if (($violations = $page->fill($content)->publicationViolations($validator)) !== []) {
            return $this->refuse($violations);
        }

        $dryRun = $request->get('dry_run', false);

        if (! $dryRun) {
            $page->save(['summary' => "restored revision $restore"]);
        }

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => 'restore', 'page' => $this->summary($page)]);
    }
}
