<?php

namespace Narvi\Articles;

use App\Listing;
use App\Mcp\Tools\NarviTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_article_authors')]
#[Description('List the authors that can sign an article: id, kind ("person", or "organization" for texts that nobody signs), name, role, about, qualifications, subjects, picture, profiles, page (the path of the page of the site about them, or null) and revision. An author is not a user of the admin panel. Call it before you name an author, and use only one that is here or that the user told you about. Answers with one page of the list: call again with "next_page" as "page" until it is null.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListAuthors extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [...$this->searchSchema($schema, 'name or the role'), ...$this->pagingSchema($schema)];
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [...self::SEARCH, ...self::PAGING])) !== []) {
            return $this->refuse($violations);
        }

        return Response::structured($this->paginate(
            $request,
            Listing::search(Author::query()->with('page:id,path')->orderBy('name')->orderBy('id'), $request->get('search') ?? '', ['name', 'role']),
            'authors',
            fn (Author $author): array => $author->shown(),
        ));
    }
}
