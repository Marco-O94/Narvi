<?php

namespace Narvi\Articles;

use App\Listing;
use App\Mcp\Tools\NarviTool;
use App\Models\Page;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_articles')]
#[Description('List the pages that are articles, drafts included, the last published first: page_id, title, path, status, author and reviewer (id and name, or null), published_on, updated_on, reviewed_on, sources, categories (id and name) and revision. The texts are the blocks of the page: read them with get_page. With "page_id" it answers for that page only, with an empty list when the page is not an article. Answers with one page of the list: call again with "next_page" as "page" until it is null.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListArticles extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'page_id' => $schema->integer()->description('Only this page.'),
            ...$this->searchSchema($schema, 'title or the path'),
            ...$this->pagingSchema($schema),
        ];
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, ['page_id' => ['nullable', 'integer:strict'], ...self::SEARCH, ...self::PAGING])) !== []) {
            return $this->refuse($violations);
        }

        $id = $request->get('page_id');

        if ($id !== null && Page::query()->whereKey($id)->doesntExist()) {
            return $this->refuseMissingPage('page_id', $id);
        }

        $search = $request->get('search') ?? '';

        return Response::structured($this->paginate(
            $request,
            Article::query()
                ->whereHas('page', fn (Builder $page) => Listing::search($page, $search, ['title', 'path']))
                ->when($id !== null, fn (Builder $query) => $query->whereKey($id))
                ->with(['page:id,title,path,published_at', 'author:id,name', 'reviewer:id,name', 'categories:id,name'])
                ->orderByRaw(Article::DAY.' desc nulls first')
                ->orderByDesc('page_id'),
            'articles',
            self::row(...),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(Article $article): array
    {
        return [
            ...array_diff_key($article->shown(), ['author_id' => 0, 'reviewer_id' => 0]),
            'title' => $article->page->title,
            'path' => $article->page->path,
            'status' => $article->page->published_at === null ? 'draft' : 'published',
            'author' => $article->author?->only(['id', 'name']),
            'reviewer' => $article->reviewer?->only(['id', 'name']),
            'categories' => $article->categories->map->only(['id', 'name'])->all(),
        ];
    }
}
