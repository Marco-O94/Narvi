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

#[Name('publish_page')]
#[Description('Make a page public, or turn it back into a draft, which visitors cannot open. The content does not change. Publishing is refused while the saved page has violations: a draft is unfinished, a block was changed or removed, or the application now uses its path (rule "path"). Fix them with save_page. "warnings" names the blocks of the page that visitors do not see yet, because an administrator has to approve them.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(false)]
class PublishPage extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required()->description('The id from list_pages or save_page.'),
            'revision' => $this->revisionSchema($schema, 'get_page, list_pages or save_page')->required(),
            'published' => $schema->boolean()->required()->description('true publishes the page, false makes it a draft.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    public function run(Request $request, PageValidator $validator, BlockRegistry $registry): ResponseFactory
    {
        $violations = $this->check($request, [
            'id' => ['required', 'integer:strict'],
            'revision' => ['required', 'integer:strict'],
            'published' => ['required', 'boolean:strict'],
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

        $published = $request->get('published');

        if ($published && ($violations = $page->publicationViolations($validator)) !== []) {
            return $this->refuse($violations);
        }

        $dryRun = $request->get('dry_run', false);
        $page->fill(['published_at' => $published ? $page->published_at ?? now() : null]);

        if (! $dryRun) {
            $page->save();
        }

        return Response::structured([
            'ok' => true,
            'dry_run' => $dryRun,
            'action' => $published ? 'publish' : 'unpublish',
            ...$this->written($page),
            'warnings' => $published ? PageWarnings::held($page->blocks, $registry) : [],
        ]);
    }
}
