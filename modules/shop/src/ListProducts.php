<?php

namespace Narvi\Shop;

use App\Listing;
use App\Mcp\Tools\NarviTool;
use App\Site;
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

#[Name('shop_list_products')]
#[Description('List the products of the shop, drafts included, by title: id, code, title, path, status, category, revision, and for each variant its sku, options, stock, availability, price, sale_price and whether a price "waits" for a person. Prices are whole numbers of the smallest unit of "currency", such as cents: 12900 is 129.00 EUR. The texts, the pictures and the rest are in shop_get_product. "categories" are all those there are: only a person adds one. Answers with one page of the list: call again with "next_page" as "page" until it is null.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListProducts extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(['draft', 'published'])->description('Only these.'),
            'category' => $schema->string()->description('Only those of this category, by its "slug".'),
            ...$this->searchSchema($schema, 'title, the brand, the code, or the sku or the gtin of a variant'),
            ...$this->pagingSchema($schema),
        ];
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [
            'status' => ['nullable', 'in:draft,published'],
            'category' => ['bail', 'nullable', 'string', self::NO_NUL, 'exists:shop_categories,slug'],
            ...self::SEARCH,
            ...self::PAGING,
        ], Product::messages())) !== []) {
            return $this->refuse($violations);
        }

        [$status, $category] = [$request->get('status'), $request->get('category')];
        $language = Site::current()->language;

        return Response::structured([
            ...$this->paginate(
                $request,
                Listing::search(Product::query(), $request->get('search') ?? '', Product::searched())
                    ->when($status !== null, fn (Builder $query) => $status === 'draft' ? $query->whereNull('published_at') : $query->whereNotNull('published_at'))
                    ->when($category !== null, fn (Builder $query) => $query->whereRelation('category', 'slug', $category))
                    ->with(['category', 'variants.waiting'])
                    ->orderBy('title')
                    ->orderBy('id'),
                'products',
                function (Product $product) use ($language): array {
                    $product->main = $language;

                    return [
                        'id' => $product->id,
                        'code' => $product->code,
                        'title' => $product->title,
                        'path' => $product->pathIn($language),
                        'status' => $product->published_at === null ? 'draft' : 'published',
                        'category' => $product->category?->slug,
                        'variants' => $product->variants->map(fn (Variant $variant): array => [
                            ...$variant->only(['sku', 'options', 'stock']),
                            'availability' => $variant->availability(),
                            ...$variant->only(['price', 'sale_price']),
                            'waits' => $variant->waiting !== null,
                        ])->all(),
                        'revision' => $product->revision,
                    ];
                },
            ),
            'currency' => Shop::settings()['currency'],
            'categories' => Category::query()->orderBy('name')->orderBy('id')->get(['slug', 'name'])->map(fn (Category $category): array => $category->only(['slug', 'name']))->all(),
        ]);
    }
}
