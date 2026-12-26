<?php

namespace App\Mcp\Tools;

use App\Models\Page;
use App\Models\Revision;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_page_revisions')]
#[Description('List the history of a page, newest first: at most 50 entries are kept. Answers with one page of the list: call again with "next_page" as "page" until it is null. Each entry is a state the page had: "revision" is its number, and summary, user, token (the access token, over HTTP), local (made by the local MCP server or a command, without an account) and replaced_at describe the change that replaced it. To undo that change, pass the number as "restore" to restore_page_revision. "current" is the revision the page is at now.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListPageRevisions extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required()->description('The id from list_pages.'),
            ...$this->pagingSchema($schema),
        ];
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, ['id' => ['required', 'integer:strict'], ...self::PAGING])) !== []) {
            return $this->refuse($violations);
        }

        $page = Page::firstWhere('id', $request->get('id'));

        if ($page === null) {
            return $this->refuseMissingPage('id', $request->get('id'));
        }

        return Response::structured(['current' => $page->revision, ...$this->paginate($request, Revision::entries($page->id), 'revisions', Revision::row(...))]);
    }
}
