<?php

namespace App\Mcp\Tools;

use App\Models\Page;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_pages')]
#[Description('List every page of the site by path, drafts included: id, path, title, status ("draft" or "published") and updated_at. The home page is the one at "/". Use get_page to read the blocks of one.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListPages extends NarviTool
{
    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [])) !== []) {
            return $this->refuse($violations);
        }

        $pages = Page::query()->orderBy('path')->get(['id', 'path', 'title', 'published_at', 'updated_at']);

        return Response::structured(['pages' => $pages->map($this->summary(...))->all()]);
    }
}
