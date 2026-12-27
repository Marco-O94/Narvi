<?php

namespace App\Mcp\Tools;

use App\Models\Page;
use App\PageWarnings;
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
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Pages\PageValidator;

#[Name('restore_page_revision')]
#[Description('Go back to an earlier version of a page. It brings back a state from list_page_revisions: the path, title, description, share image, noindex, layout, appearance, theme, blocks, and whether the page is public. It is a new change, so the state it replaces goes to the history and can be restored too. A state that was public is refused when it can no longer be published, such as when a block it uses was removed. Call it with dry_run first: "page" in the result is what the page would become, and when it is published visitors see it at once.')]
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

    protected function changesPublicSite(Request $request): bool
    {
        [$id, $restore] = [$request->get('id'), $request->get('restore')];

        return self::isPublic(Page::query(), $id)
            || (is_int($id) && is_int($restore) && (Page::firstWhere('id', $id)?->at($restore)['published_at'] ?? null) !== null);
    }

    public function run(Request $request, PageValidator $validator, BlockRegistry $registry): ResponseFactory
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
        $content = $page->at($restore);

        if ($content === null) {
            return $this->refuseMissingRevision($restore, 'list_page_revisions');
        }

        if (($violations = $page->fill($content)->stateViolations($validator)) !== []) {
            return $this->refuse($violations);
        }

        $dryRun = $request->get('dry_run', false);

        if (! $dryRun) {
            $page->save(['summary' => "restored revision $restore"]);
        }

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => 'restore', ...$this->written($page), 'warnings' => PageWarnings::held($page->blocks, $registry)]);
    }
}
