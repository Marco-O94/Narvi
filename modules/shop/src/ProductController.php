<?php

namespace Narvi\Shop;

use App\Http\Controllers\Controller;
use App\Listing;
use App\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    /** What a person can ask the list for. What is not here is left out. */
    private const array FILTERS = ['state' => ['published', 'draft', 'deleted'], 'stock' => ['sold_out'], 'price' => ['waiting', 'none']];

    public function index(Request $request): Response
    {
        $filters = [];

        foreach (self::FILTERS as $name => $values) {
            if (in_array($request->query($name), $values, true)) {
                $filters[$name] = $request->query($name);
            }
        }

        $categories = self::categories();

        if (in_array($request->query('category'), array_column($categories, 'slug'), true)) {
            $filters['category'] = $request->query('category');
        }

        $products = Product::query()
            ->when(($filters['state'] ?? null) === 'published', fn (Builder $query) => $query->whereNotNull('published_at'))
            ->when(($filters['state'] ?? null) === 'draft', fn (Builder $query) => $query->whereNull('published_at'))
            ->when(($filters['state'] ?? null) === 'deleted', fn (Builder $query) => $query->onlyTrashed())
            ->when(isset($filters['stock']), fn (Builder $query) => $query->whereHas('variants', fn (Builder $variants) => $variants->where('stock', 0)))
            ->when(($filters['price'] ?? null) === 'waiting', fn (Builder $query) => $query->whereHas('variants.waiting'))
            ->when(($filters['price'] ?? null) === 'none', fn (Builder $query) => $query->whereHas('variants', fn (Builder $variants) => $variants->whereNull('price')))
            ->when(isset($filters['category']), fn (Builder $query) => $query->whereRelation('category', 'slug', $filters['category'] ?? ''))
            ->with(['category', 'variants.waiting'])
            ->orderBy('title')
            ->orderBy('id');

        $main = Site::current()->language;

        return Inertia::render('modules/shop/products', [
            'products' => Listing::page($request, $products, Product::searched(), function (Product $product) use ($main): array {
                $product->main = $main;
                $amounts = $product->variants->map(fn (Variant $variant): ?int => $variant->amount())->filter()->sort()->values();

                return [
                    'id' => $product->id,
                    'title' => $product->title,
                    'path' => $product->pathIn($main),
                    'code' => $product->code,
                    'published' => $product->published_at !== null,
                    'deleted' => $product->trashed(),
                    'picture' => $product->pictures[0]['src'] ?? null,
                    'category' => $product->category?->name,
                    'variants' => $product->variants->count(),
                    'stock' => (int) $product->variants->sum('stock'),
                    'price' => $amounts->isEmpty() ? null : ['from' => $amounts->first(), 'to' => $amounts->last(), 'currency' => $product->variants->firstWhere('price', '!=', null)?->currency],
                    'waiting' => $product->variants->whereNotNull('waiting')->count(),
                    'revision' => $product->revision,
                ];
            }),
            'filters' => (object) $filters,
            'categories' => $categories,
        ]);
    }

    public function create(): Response
    {
        return $this->editor(new Product);
    }

    public function edit(Product $product): Response
    {
        return $this->editor($product);
    }

    public function store(Request $request): RedirectResponse
    {
        $product = (new Product)->write($this->values($request, true), null, false);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Product added.')]);

        // Without a price nobody can publish it.
        return redirect()->route($request->user()?->can('administer') ? 'shop.prices.edit' : 'shop.products.edit', $product);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $product->write($this->values($request, false), (int) $request->validate(['revision' => ['required', 'integer']])['revision'], false);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Product saved.')]);

        return redirect()->route('shop.products.edit', $product);
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $product->removeAt((int) $request->validate(['revision' => ['required', 'integer']])['revision']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Product deleted.')]);

        return redirect()->route('shop.products.index');
    }

    public function restore(Request $request, Product $product): RedirectResponse
    {
        $product->restoreAt((int) $request->validate(['revision' => ['required', 'integer']])['revision']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Product restored as a draft.')]);

        return redirect()->route('shop.products.edit', $product);
    }

    private function editor(Product $product): Response
    {
        $site = Site::current();

        return Inertia::render('modules/shop/product', [
            'product' => $product->exists ? $product->shown() : null,
            'categories' => self::categories(),
            'language' => $site->language,
            'languages' => Category::otherLanguages(),
        ]);
    }

    /**
     * @return list<array{slug: string, name: string}>
     */
    private static function categories(): array
    {
        return array_values(Category::query()->orderBy('name')->orderBy('id')->get()->map(fn (Category $category): array => ['slug' => $category->slug, 'name' => $category->name])->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function values(Request $request, bool $isNew): array
    {
        return $request->validate([...Product::rules($isNew), ...Product::rulesOfAuthorship(), 'status' => ['filled', 'in:draft,published']], [...Product::messages(), 'vat_rate.integer' => __('Write the percentage, such as 22 or 5.5.')], [
            'variants.*.sku' => __('code'), 'variants.*.options.*' => __('option'), 'options.*.name' => __('name of the option'), 'options.*.kind' => __('kind of the option'),
            'variants.*.stock' => __('stock'), 'variants.*.measure' => __('quantity'), 'vat_rate' => __('VAT rate'), 'translations.*.title' => __('title'),
        ]);
    }
}
