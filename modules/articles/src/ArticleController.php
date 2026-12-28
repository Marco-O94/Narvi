<?php

namespace Narvi\Articles;

use App\Http\Controllers\Controller;
use App\Listing;
use App\Models\Page;
use App\RevisionConflict;
use App\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ArticleController extends Controller
{
    /**
     * List the pages that are articles, drafts included: first those without a day, then the last published.
     */
    public function index(Request $request): Response
    {
        $site = Site::current();
        $addresses = Addresses::current();

        return Inertia::render('modules/articles/articles', [
            'articles' => Listing::page(
                $request,
                Article::query()
                    ->select('articles.*')
                    ->join('pages', 'pages.id', '=', 'articles.page_id')
                    ->whereNull('pages.deleted_at')
                    ->with([
                        'page' => fn ($page) => $page->select(['id', 'title', 'path', 'language', 'published_at'])->withExists('proposal'),
                        'author:id,name',
                        'categories:id,name',
                    ])
                    ->orderByRaw(Article::DAY.' desc nulls first')
                    ->orderByDesc('page_id'),
                ['pages.title', 'pages.path'],
                fn (Article $article): array => [
                    'id' => $article->page_id,
                    'title' => $article->page->title,
                    'path' => $article->page->path,
                    'language' => $article->page->language ?? $site->language,
                    'published' => $article->page->published_at !== null,
                    'proposed' => (bool) $article->page->getAttribute('proposal_exists'),
                    'publishedOn' => $article->published_on,
                    'author' => $article->author?->name,
                    'categories' => $article->categories->pluck('name')->all(),
                ],
            ),
            // Where a new article goes, by language, that of the site first.
            'bases' => array_combine($site->allLanguages(), array_map($addresses->base(...), $site->allLanguages())),
            ...self::choices(),
        ]);
    }

    /**
     * Start a draft page that is an article already.
     */
    public function store(NewArticleRequest $request): RedirectResponse
    {
        $page = DB::transaction(function () use ($request): Page {
            $page = Page::query()->create($request->page());
            Article::write($page, [...$request->article(), 'template' => 'default'], 0);

            return $page;
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Article saved as a draft.')]);

        return redirect()->route('admin.pages.edit', $page);
    }

    /**
     * Lead to the builder of the template: an entry of the menu names a route without parameters.
     */
    public function template(): RedirectResponse
    {
        return redirect()->route('admin.site.template.edit', explode('/', Template::NAME));
    }

    /**
     * @return array<string, array<int, mixed>> what a person chooses from
     */
    private static function choices(): array
    {
        return [
            'authors' => Author::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'picture'])->toArray(),
            'categories' => Category::query()->orderBy('name')->orderBy('id')->get(['id', 'name'])->toArray(),
        ];
    }

    /**
     * What resources/js/pages/builder/article.tsx shows in the Page tab of the builder.
     *
     * @return array<string, mixed>
     */
    public static function props(Page $page): array
    {
        return [
            'article' => Article::query()->with('categories')->find($page->id)?->shown(),
            ...self::choices(),
            'address' => route('articles.update', $page, absolute: false),
            'templateUrl' => Gate::allows('administer') ? route('articles.template', absolute: false) : null,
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
