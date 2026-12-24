<?php

namespace App\Mcp\Tools;

use App\Listing;
use App\Mcp\Administration;
use App\Models\Redirect;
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

#[Name('list_redirects')]
#[Description('List the redirects by path: "path" is the address that sends visitors away, and "page" the page they reach, wherever it is now, or null for an address that is gone for good and answers 410. While the page is a draft the redirect answers 404. Answers with one page of the list: call again with "next_page" as "page" until it is null. "search" finds a redirect by its path.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListRedirects extends NarviTool implements Administration
{
    public function schema(JsonSchema $schema): array
    {
        return [...$this->searchSchema($schema, 'path'), ...$this->pagingSchema($schema)];
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [...self::SEARCH, ...self::PAGING])) !== []) {
            return $this->refuse($violations);
        }

        $redirects = Redirect::shown()->with('page:id,path,title,language,layout,published_at,revision,updated_at')->orderBy('path');

        $site = Site::current();

        return Response::structured($this->paginate(
            $request,
            Listing::search($redirects, $request->get('search') ?? '', ['path']),
            'redirects',
            fn (Redirect $redirect): array => ['path' => $redirect->path, 'page' => $redirect->page === null ? null : $this->summary($redirect->page, $site)],
        ));
    }
}
