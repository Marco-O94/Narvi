<?php

namespace Narvi\Articles;

use App\Models\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Narvi\Core\Modules\Modules;

class ArticlesServiceProvider extends ServiceProvider
{
    public function boot(Modules $modules): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        Page::created(Article::continueIn(...));
        Page::saved(Article::fillPublishedOn(...));

        // Sent only while the module "seo" is on. By its name: that module may not be installed.
        Event::listen('Narvi\Seo\Auditing', SeoCheck::class);

        $this->loadTranslationsFrom(__DIR__.'/../lang', 'articles');
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');

        $modules->blocks('articles', __DIR__.'/../blocks');
        $modules->source('articles', 'byline', Blocks::byline(...));
        $modules->source('articles', 'list', Blocks::list(...));
        $modules->source('articles', 'authors', Blocks::authors(...));
        $modules->source('articles', 'sources', Blocks::sources(...));
        $modules->source('articles', 'title', Blocks::title(...));
        $modules->source('articles', 'picture', Blocks::picture(...));
        $modules->pageTemplate('articles', 'article', 'Template of the articles', 'articles.index', Template::blocks(...), Article::inTemplate(...), fn (): ?Page => Article::query()->whereHas('page')->where('template', 'default')->with('page')->orderByDesc('page_id')->first()?->page);
        $modules->turningOff('articles', fn () => null, notes: ['While it is off, the articles inside the template of the site show only their own content: no title, author, day or sources around it.']);
        $modules->structuredData('articles', StructuredData::nodes(...));
        $modules->head('articles', StructuredData::head(...));
        $modules->sitemap('articles', PublicController::addresses(...));
        $modules->translations('articles', PublicController::pathIn(...));
        $modules->publicAddresses('articles', PublicController::answer(...), PublicController::answers(...));
        $modules->images('articles', fn (): Collection => Author::query()->whereNotNull('picture')->orderBy('name')->get(['id', 'name', 'picture'])->map(fn (Author $author): array => [
            'name' => __('author ":name"', ['name' => $author->name]),
            'href' => route('articles.authors.edit', $author, absolute: false),
            'holds' => $author->picture,
        ]));
        $modules->starterPage('articles', '/articles', 'Articles', __DIR__.'/../resources/starter/articles.json');
        $modules->pages('articles', __DIR__.'/../resources/js/pages');
        $modules->navigation('articles', 'Articles', 'articles.index');
        $modules->navigation('articles', 'Authors', 'articles.authors.index');
        $modules->navigation('articles', 'Categories', 'articles.categories.index');
        $modules->navigation('articles', 'Template', 'articles.template', 'administer');
        $modules->navigation('articles', 'Addresses', 'articles.addresses.edit', 'administer');
        $modules->dashboardList('articles', 'articles', 'Latest articles', 'Five articles, first the drafts without a day and then the last published, with their author.', 'articles.index', fn (): Collection => Article::query()->whereHas('page')->with(['page:id,title,published_at', 'author:id,name'])->orderByRaw(Article::DAY.' desc nulls first')->orderByDesc('page_id')->limit(5)->get()->map(fn (Article $article): array => [
            'title' => $article->page->title,
            'detail' => implode(', ', array_filter([$article->author?->name, $article->page->published_at === null ? __('draft') : __('published')])),
            'href' => route('admin.pages.edit', $article->page_id, absolute: false),
            'at' => $article->page->published_at,
        ]));
        $modules->pageTab('articles', 'article', ArticleController::props(...));
        $modules->tool('articles', ListAuthors::class);
        $modules->tool('articles', SaveAuthor::class);
        $modules->tool('articles', ListCategories::class);
        $modules->tool('articles', SaveCategory::class);
        $modules->tool('articles', ListArticles::class);
        $modules->tool('articles', CreateArticle::class);
        $modules->tool('articles', SaveArticle::class);
    }
}
