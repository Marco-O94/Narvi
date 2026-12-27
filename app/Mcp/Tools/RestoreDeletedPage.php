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

#[Name('restore_deleted_page')]
#[Description('Bring a page back from the trash with its content, its history and the redirects to it that nothing replaced, public or draft as it was: when the status is "published" visitors see it at once. It is refused when another page took its path (rule "path"), or when it was public and can no longer be published, such as when a block it uses was removed. Call it with dry_run first.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(false)]
class RestoreDeletedPage extends NarviTool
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
        return self::isPublic(Page::onlyTrashed(), $request->get('id'));
    }

    public function run(Request $request, PageValidator $validator, BlockRegistry $registry): ResponseFactory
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

        if (($violations = $page->stateViolations($validator)) !== []) {
            return $this->refuse($violations);
        }

        $dryRun = $request->get('dry_run', false);

        if (! $dryRun) {
            $page->restore();
        }

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => 'restore', ...$this->written($page), 'warnings' => PageWarnings::held($page->blocks, $registry)]);
    }
}
