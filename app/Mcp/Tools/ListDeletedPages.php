<?php

namespace App\Mcp\Tools;

use App\Listing;
use App\Models\Page;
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

#[Name('list_deleted_pages')]
#[Description('List the pages in the trash, the last deleted first: id, path, title, status (what restoring gives: "draft" or "published"), revision, updated_at and deleted_at. Visitors cannot see them, and each is removed for good 30 days after deleted_at. Answers with one page of the list: call again with "next_page" as "page" until it is null. restore_deleted_page brings one back.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListDeletedPages extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [...$this->searchSchema($schema, 'path or the title'), ...$this->pagingSchema($schema)];
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [...self::SEARCH, ...self::PAGING])) !== []) {
            return $this->refuse($violations);
        }

        $site = Site::current();
        $pages = Page::onlyTrashed()->select(['id', 'path', 'title', 'language', 'layout', 'appearance', 'published_at', 'revision', 'updated_at', 'deleted_at'])->latest('deleted_at')->latest('id');

        return Response::structured($this->paginate(
            $request,
            Listing::search($pages, $request->get('search') ?? '', ['path', 'title']),
            'pages',
            fn (Page $page): array => [...$this->summary($page, $site), 'deleted_at' => $page->deleted_at?->toIso8601String()],
        ));
    }
}
