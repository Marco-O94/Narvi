<?php

namespace App\Mcp\Tools;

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
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;

#[Name('save_site')]
#[Description('Change the name, the language, the header, the footer and what else every page of the site shares. Only the arguments you send change, but header and footer are each replaced as a whole. It needs the revision you read: when the site has changed since, it is refused with the rule "conflict". The state it replaces goes to the history, see list_site_revisions. There is no draft: visitors see the change at once, on every page. When anything is not valid nothing is saved and the violations found are returned: fixing one can reveal another.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SaveSite extends NarviTool implements Administration
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'revision' => $this->revisionSchema($schema, 'get_site')->required(),
            'name' => $schema->string()->max(255)
                ->description('The name of the site. Browser tabs and search results show it after the title of each page.'),
            'description' => $schema->string()->nullable()->max(500)
                ->description('The meta description of the pages that have none of their own: one or two sentences for search engines. Send null to remove it.'),
            'language' => $schema->string()->max(35)
                ->description('The language the site is written in, as a BCP 47 tag: "en", "it", "pt-BR".'),
            'share_image' => $schema->string()->nullable()
                ->description('The image shown with a link to a page that has none of its own, on social networks and in chats: the src of a JPEG or PNG from list_media, best about 1200 x 630 pixels. Send null to remove it.'),
            'discourage_search' => $schema->boolean()
                ->description('true asks search engines to leave out every page, and empties /sitemap.xml: for a site that is not ready. Set it to false when the site goes public, but only if the user agrees.'),
            'header' => $this->blocksSchema($schema)
                ->description('The blocks above the content of every page, usually one core/section with a core/nav. An empty list removes the header.'),
            'footer' => $this->blocksSchema($schema)
                ->description('The blocks below the content of every page. An empty list removes the footer.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    public function run(Request $request, PageValidator $validator): ResponseFactory
    {
        $this->trim($request, ['name', 'description', 'language']);

        $violations = $this->check($request, [
            'revision' => ['required', 'integer:strict'],
            ...array_map(fn (array $rules): array => ['sometimes', ...$rules], Site::rules()),
            'header' => [],
            'footer' => [],
            'dry_run' => ['boolean:strict'],
        ]);

        $values = $request->all();
        unset($values['revision'], $values['dry_run']);

        if ($values === []) {
            $violations[] = new Violation('arguments', '', 'argument', 'Send at least one of name, description, language, share_image, discourage_search, header and footer.');
        }

        array_push($violations, ...Site::violations($values, $validator));

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $site = Site::current();
        RevisionConflict::check('site', $request->get('revision'), $site->revision);

        $dryRun = $request->get('dry_run', false);
        $revision = $dryRun ? $site->revision : $site->save($values);

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => 'update', 'changed' => array_keys($values), 'revision' => $revision]);
    }
}
