<?php

namespace App\Mcp\Tools;

use App\Dashboard;
use App\Mcp\Administration;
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

#[Name('save_dashboard')]
#[Description('Change what the dashboard of the admin panel shows, and where, for everybody who uses the panel. Visitors never see it. Send all the sections: they replace those that are there, and a component that is in none of them is no longer shown. Only the components that get_dashboard lists can be placed, each once. To go back to the layout that every site starts with, send the "default" of get_dashboard. Change it only when the user asks, and call it with dry_run first.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SaveDashboard extends NarviTool implements Administration
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'revision' => $this->revisionSchema($schema, 'get_dashboard')->required(),
            'sections' => $schema->array()->required()->min(1)->max(Dashboard::MAX_SECTIONS)
                ->description('The sections from top to bottom.')
                ->items($schema->object([
                    'columns' => $schema->array()->required()->min(1)->max(Dashboard::MAX_COLUMNS)
                        ->description('The columns from left to right, one below the other on a narrow screen. Each is a list of names of components from get_dashboard, such as ["core/recent-pages"], and can be empty.')
                        ->items($schema->array()->items($schema->string())),
                    'wide' => $schema->boolean()->default(false)
                        ->description('Only with two columns: the first is twice as wide as the second.'),
                ])->withoutAdditionalProperties()),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    protected function changesPublicSite(Request $request): bool
    {
        // Only who uses the panel sees it.
        return false;
    }

    public function run(Request $request, Dashboard $dashboard): ResponseFactory
    {
        $site = Site::current();
        $violations = $this->check($request, ['revision' => ['required', 'integer:strict'], 'sections' => ['present'], 'dry_run' => ['boolean:strict']]);

        if ($violations !== [] || ($violations = $dashboard->violations($request->get('sections'), $site)) !== []) {
            return $this->refuse($violations);
        }

        RevisionConflict::check('site', $request->get('revision'), $site->revision, 'get_dashboard');

        $dryRun = $request->get('dry_run', false);
        $sections = $request->get('sections');
        $revision = $dryRun ? $site->revision : Dashboard::save($site, $sections);

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => 'update', 'sections' => $sections, 'revision' => $revision]);
    }
}
