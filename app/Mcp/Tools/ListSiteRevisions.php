<?php

namespace App\Mcp\Tools;

use App\Models\Revision;
use App\Site;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_site_revisions')]
#[Description('List the earlier versions of the settings, the header, the footer, the templates and the theme of the site, newest first: at most 50 entries are kept. The settings are the name, description, language, share image and whether search engines are discouraged, and the dashboard of the admin panel is with them. Answers with one page of the list: call again with "next_page" as "page" until it is null. Each entry is a state the site had, with "replaced_by": the change that ended it. "who" made that change: a person, also with the name of the access token over HTTP, or "Local agent" for the local MCP server or a command, which have no account. "change" is what it did, and "revision" the state it made. So who wrote revision 5 is in the entry whose "replaced_by" has the revision 5, and not in the entry of revision 5. summary, user, token, local and replaced_at are about that same change. To undo it, pass the "revision" of the entry as "restore" to restore_site_revision. "current" is the revision the site is at now.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListSiteRevisions extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return $this->pagingSchema($schema);
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, self::PAGING)) !== []) {
            return $this->refuse($violations);
        }

        return Response::structured(['current' => Site::current()->revision, ...$this->paginate($request, Revision::entries(null), 'revisions', self::revisionEntry(...))]);
    }
}
