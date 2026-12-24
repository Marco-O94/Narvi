<?php

namespace Narvi\Shop;

use App\Http\Controllers\Controller;
use App\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('modules/shop/categories', [
            'categories' => Listing::page($request, Category::query()->withCount('products')->orderBy('name')->orderBy('id'), ['name', 'slug'], fn (Category $category): array => [
                ...$category->only(['id', 'name', 'slug', 'google_category', 'revision']),
                'names' => (object) $category->names,
                'products' => $category->products_count,
                'url' => route('shop.categories.update', $category, absolute: false),
            ]),
            'languages' => Category::otherLanguages(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(Category::withSlug($request->only(['name', 'slug'])));
        (new Category($request->validate(Category::rules(), Category::messages())))->saveAt(null);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Category added.')]);

        return back(fallback: route('shop.categories.index'));
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $values = $request->validate(['revision' => ['required', 'integer'], ...Category::rules($category)], Category::messages());
        $category->fill($values)->saveAt((int) $values['revision']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Category saved.')]);

        return back(fallback: route('shop.categories.index'));
    }

    /**
     * Its products stay, without a category.
     */
    public function destroy(Category $category): RedirectResponse
    {
        $category->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Category deleted.')]);

        return back(fallback: route('shop.categories.index'));
    }
}
