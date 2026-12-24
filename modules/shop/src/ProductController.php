<?php

namespace Narvi\Shop;

use App\Http\Controllers\Controller;
use App\Listing;
use App\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    /** What a person can ask the list for. What is not here is left out. */
    private const array FILTERS = ['state' => ['published', 'draft', 'deleted'], 'stock' => ['none', 'sold_out'], 'price' => ['sale', 'waiting', 'none']];

    /** The filters whose number the list shows. */
    private const array VIEWS = [['state', 'published'], ['state', 'draft'], ['price', 'sale'], ['stock', 'none'], ['stock', 'sold_out'], ['price', 'waiting'], ['price', 'none'], ['state', 'deleted']];

    /** The prices that the list shows for a person to decide. */
    private const int ASKED = 5;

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

        $products = self::filtered($filters)->with(['category', 'variants.waiting'])->orderBy('title')->orderBy('id');
        $main = Site::current()->language;
        $counts = ['all' => Product::query()->count()];

        foreach (self::VIEWS as [$name, $value]) {
            $counts["$name.$value"] = self::filtered([$name => $value])->count();
        }

        $list = Listing::page($request, $products, Product::searched(), function (Product $product) use ($main): array {
            $product->main = $main;
            $stock = (int) $product->variants->sum('stock');

            return [
                'id' => $product->id,
                'title' => $product->title,
                'path' => $product->pathIn($main),
                'code' => $product->code,
                'published' => $product->published_at !== null,
                'deleted' => $product->trashed(),
                'picture' => $product->pictures[0]['src'] ?? null,
                'category' => $product->category?->only(['slug', 'name']),
                'variants' => $product->variants->count(),
                'stock' => $stock,
                'price' => $product->priceRange(),
                'on_sale' => $product->variants->contains(fn (Variant $variant): bool => $variant->isReduced()),
                // There is none, and it can be ordered all the same.
                'in_advance' => $stock === 0 && $product->variants->contains(fn (Variant $variant): bool => $variant->owes()),
                'has_vat_rate' => $product->vat_rate !== null,
                'waiting' => $product->variants->whereNotNull('waiting')->count(),
                'revision' => $product->revision,
            ];
        });
        $warnings = Feed::warnings(array_column($list['data'], 'id'));
        $list['data'] = array_map(fn (array $row): array => [...$row, 'problems' => array_map(fn (array $problem): array => Arr::only($problem, ['field', 'severity']), array_values($warnings[$row['id']] ?? []))], $list['data']);
        $asked = WaitingPrice::query()->whereHas('variant.product');

        return Inertia::render('modules/shop/products', [
            'products' => $list,
            'filters' => (object) $filters,
            'counts' => $counts,
            'categories' => $categories,
            'currency' => Shop::settings()['currency'],
            'asked' => [
                'total' => $asked->count(),
                // The oldest first. The others come up as these are answered.
                'prices' => $asked->with('variant.product')->orderBy('created_at')->orderBy('variant_id')->limit(self::ASKED)->get()->map(fn (WaitingPrice $waiting): array => [
                    'product' => $waiting->variant->product->only(['id', 'title', 'revision']),
                    'sku' => $waiting->variant->sku,
                    'options' => $waiting->variant->options,
                    'picture' => $waiting->variant->picture ?? $waiting->variant->product->pictures[0]['src'] ?? null,
                    'now' => $waiting->variant->amount(),
                    'seen' => $waiting->seen(),
                    ...$waiting->asked(),
                ])->all(),
            ],
            'mayChange' => $request->user()?->can('administer') === true,
        ]);
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<Product>
     */
    private static function filtered(array $filters): Builder
    {
        $state = $filters['state'] ?? null;
        $stock = $filters['stock'] ?? null;
        $price = $filters['price'] ?? null;

        return Product::query()
            ->when($state === 'published', fn (Builder $query) => $query->whereNotNull('published_at'))
            ->when($state === 'draft', fn (Builder $query) => $query->whereNull('published_at'))
            ->when($state === 'deleted', fn (Builder $query) => $query->onlyTrashed())
            ->when($stock === 'sold_out', fn (Builder $query) => $query->whereHas('variants', fn (Builder $variants) => $variants->where('stock', 0)))
            ->when($stock === 'none', fn (Builder $query) => $query->whereDoesntHave('variants', fn (Builder $variants) => $variants->where('stock', '>', 0)))
            ->when($price === 'sale', fn (Builder $query) => $query->whereHas('variants', fn (Builder $variants) => $variants->reduced()))
            ->when($price === 'waiting', fn (Builder $query) => $query->whereHas('variants.waiting'))
            ->when($price === 'none', fn (Builder $query) => $query->whereHas('variants', fn (Builder $variants) => $variants->whereNull('price')))
            ->when(isset($filters['category']), fn (Builder $query) => $query->whereRelation('category', 'slug', $filters['category'] ?? ''));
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
            'head' => $product->exists ? $product->head() : null,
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
        return $request->validate([...Product::rules($isNew), ...Product::rulesOfPanel(), 'status' => ['filled', 'in:draft,published']], [...Product::messages(), 'vat_rate.integer' => __('Write the percentage, such as 22 or 5.5.')], [
            'variants.*.sku' => __('code'), 'variants.*.options.*' => __('option'), 'options.*.name' => __('name of the option'), 'options.*.kind' => __('kind of the option'),
            'variants.*.stock' => __('stock'), 'variants.*.measure' => __('quantity'), 'vat_rate' => __('VAT rate'), 'translations.*.title' => __('title'),
        ]);
    }
}
