<?php

namespace App\Mcp\Tools;

use App\Listing;
use App\Models\Page;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_pages')]
#[Description('List the pages of the site by path, drafts included: id, path, title, status ("draft" or "published"), revision and updated_at. The home page is the one at "/". Answers with one page of the list: call again with "next_page" as "page" until it is null. "search" finds a page by its path or title, and get_page reads the blocks of one.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListPages extends NarviTool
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

        $pages = Page::query()->select(['id', 'path', 'title', 'layout', 'published_at', 'revision', 'updated_at'])->orderBy('path');

        return Response::structured($this->paginate(
            $request,
            Listing::search($pages, $request->get('search') ?? '', ['path', 'title']),
            'pages',
            $this->summary(...),
        ));
    }
}
