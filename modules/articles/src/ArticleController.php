<?php

namespace Narvi\Articles;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\RevisionConflict;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ArticleController extends Controller
{
    /**
     * What resources/js/pages/builder/article.tsx shows in the Page tab of the builder.
     *
     * @return array<string, mixed>
     */
    public static function props(Page $page): array
    {
        return [
            'article' => Article::query()->with('categories')->find($page->id)?->shown(),
            'authors' => Author::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'picture'])->toArray(),
            'categories' => Category::query()->orderBy('name')->orderBy('id')->get(['id', 'name'])->toArray(),
            'address' => route('articles.update', $page, absolute: false),
            'authorsUrl' => route('articles.authors.index', absolute: false),
            'categoriesUrl' => route('articles.categories.index', absolute: false),
        ];
    }

    public function update(Request $request, Page $page): RedirectResponse
    {
        $values = $request->validate(['revision' => ['required', 'integer'], ...Article::rules()], Article::messages(), [
            'published_on' => __('day of publication'), 'updated_on' => __('day of the update'), 'reviewed_on' => __('day of the review'),
            'sources.*.title' => __('title'), 'sources.*.url' => __('address'),
        ]);

        Article::write($page, $values, (int) $values['revision']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Article saved.')]);

        return back(fallback: route('admin.pages.edit', $page));
    }

    /**
     * The page is a page like the others again.
     */
    public function destroy(Request $request, Page $page): RedirectResponse
    {
        $revision = (int) $request->validate(['revision' => ['required', 'integer']])['revision'];

        DB::transaction(function () use ($page, $revision): void {
            $article = Article::query()->lockForUpdate()->find($page->id);
            RevisionConflict::check('article', $revision, $article->revision ?? 0, 'list_articles');
            $article?->delete();
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => __('The page is no longer an article.')]);

        return back(fallback: route('admin.pages.edit', $page));
    }
}
