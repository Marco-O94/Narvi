<?php

namespace Narvi\Articles;

use App\Http\Controllers\Controller;
use App\Listing;
use App\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(Request $request): Response
    {
        $language = Site::current()->language;
        $addresses = Addresses::current();

        return Inertia::render('modules/articles/categories', [
            'categories' => Listing::page($request, Category::query()->withCount('articles')->orderBy('name')->orderBy('id'), ['name', 'slug'], fn (Category $category): array => [
                ...$category->shown(),
                'path' => $addresses->category($category->slug, $language),
                'articles' => $category->articles_count,
                'url' => route('articles.categories.update', $category, absolute: false),
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(Category::withSlug($request->only(['name', 'slug'])));
        (new Category($request->validate(Category::rules(), Category::messages())))->saveAt(null);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Category added.')]);

        return back(fallback: route('articles.categories.index'));
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $values = $request->validate(['revision' => ['required', 'integer'], ...Category::rules($category)], Category::messages());
        $category->fill($values)->saveAt((int) $values['revision']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Category saved.')]);

        return back(fallback: route('articles.categories.index'));
    }

    /**
     * Its articles stay, without it.
     */
    public function destroy(Category $category): RedirectResponse
    {
        $category->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Category deleted.')]);

        return back(fallback: route('articles.categories.index'));
    }
}
