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
#[Description('List the earlier versions of the settings, the header, the footer and the theme of the site, newest first: at most 50 entries are kept. The settings are the name, description, language, share image and whether search engines are discouraged. Answers with one page of the list: call again with "next_page" as "page" until it is null. Each entry is a state the site had: "revision" is its number, and summary, user, token (the access token, over HTTP), local (made by the local MCP server or a command, without an account) and replaced_at describe the change that replaced it. To undo that change, pass the number as "restore" to restore_site_revision. "current" is the revision the site is at now.')]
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

        return Response::structured(['current' => Site::current()->revision, ...$this->paginate($request, Revision::entries(null), 'revisions', Revision::row(...))]);
    }
}
