<?php

namespace App\Mcp\Tools;

use App\Mcp\Administration;
use App\PageWarnings;
use App\RevisionConflict;
use App\Site;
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

#[Name('restore_site_revision')]
#[Description('Go back to an earlier version of the settings, the header, the footer, the templates and the theme of the site, and of the dashboard of the admin panel. It brings back a state from list_site_revisions: the name, description, language, share image, whether search engines are discouraged, header, footer, their texts in other languages, theme and dashboard together. It is a new change, so the state it replaces goes to the history and can be restored too. Visitors see it at once, on every page. It is refused when a block of the old header or footer, or the old theme, is no longer valid. The "warnings" have the rule "page" for each page with a theme of its own that is hard to read with the old theme. A language that was added since stays. Call it with dry_run first.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class RestoreSiteRevision extends NarviTool implements Administration
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'restore' => $schema->integer()->required()->description('The revision to bring back, from list_site_revisions.'),
            'revision' => $this->revisionSchema($schema, 'get_site')->required(),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    public function run(Request $request, PageValidator $validator, BlockRegistry $registry): ResponseFactory
    {
        $violations = $this->check($request, [
            'restore' => ['required', 'integer:strict'],
            'revision' => ['required', 'integer:strict'],
            'dry_run' => ['boolean:strict'],
        ]);

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $site = Site::current();
        RevisionConflict::check('site', $request->get('revision'), $site->revision);

        $restore = $request->get('restore');
        $values = Site::at($restore);

        if ($values === null) {
            return $this->refuseMissingRevision($restore, 'list_site_revisions');
        }

        if (($violations = Site::violations($values, $validator, restored: true)) !== []) {
            return $this->refuse($violations);
        }

        $dryRun = $request->get('dry_run', false);
        $pages = $site->pagesNotReadableWith($values);
        $revision = $dryRun ? $site->revision : $site->save($values, "restored revision $restore");

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => 'restore', 'revision' => $revision, 'warnings' => [...PageWarnings::heldInSite($site->with($values), $registry), ...$pages]]);
    }
}
