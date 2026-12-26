<?php

namespace Narvi\Articles;

use App\Listing;
use App\Mcp\Tools\NarviTool;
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

#[Name('list_article_categories')]
#[Description('List the categories of the articles: id, name, slug (the name in an address), articles (how many have it, drafts included) and revision. "addresses" has, for each language of the site, where the articles start, the page of a category and the feed. Answers with one page of the list: call again with "next_page" as "page" until it is null.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListCategories extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [...$this->searchSchema($schema, 'name'), ...$this->pagingSchema($schema)];
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [...self::SEARCH, ...self::PAGING])) !== []) {
            return $this->refuse($violations);
        }

        $addresses = Addresses::current();
        $languages = Site::current()->allLanguages();

        return Response::structured([...$this->paginate(
            $request,
            Listing::search(Category::query()->withCount('articles')->orderBy('name')->orderBy('id'), $request->get('search') ?? '', ['name', 'slug']),
            'categories',
            fn (Category $category): array => [...$category->shown(), 'articles' => $category->articles_count],
        ), 'addresses' => array_combine($languages, array_map(fn (string $language): array => [
            'articles' => $addresses->base($language),
            'category' => $addresses->category('<slug>', $language),
            'feed' => $addresses->feed($language),
        ], $languages))]);
    }
}
