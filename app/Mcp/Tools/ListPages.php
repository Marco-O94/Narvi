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

#[Name('list_pages')]
#[Description('List the pages of the site by path, drafts included: id, path, title, language, status ("draft" or "published"), revision, updated_at and "versions", the same page in the other languages of the site. The home page is the one at "/". Answers with one page of the list: call again with "next_page" as "page" until it is null. "search" finds a page by its path or title, and get_page reads the blocks of one.')]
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

        $site = Site::current();
        $pages = Page::query()->select(['id', 'path', 'title', 'language', 'translation_group', 'layout', 'appearance', 'published_at', 'revision', 'updated_at'])->orderBy('path');

        $list = $this->paginate(
            $request,
            Listing::search($pages, $request->get('search') ?? '', ['path', 'title']),
            'pages',
            fn (Page $page): array => [...$this->summary($page, $site), 'versions' => $page->group()],
        );
        $versions = Page::versionsOf(array_column($list['pages'], 'versions', 'id'), $site);
        $list['pages'] = array_map(fn (array $row): array => [...$row, 'versions' => $versions[$row['id']]], $list['pages']);

        return Response::structured($list);
    }
}
