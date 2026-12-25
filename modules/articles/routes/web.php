<?php

use Illuminate\Support\Facades\Route;
use Narvi\Articles\ArticleController;
use Narvi\Articles\AuthorController;
use Narvi\Articles\CategoryController;
use Narvi\Articles\PublicController;

// With the language in front when it is not that of the site, as the pages do.
foreach (['', '{language}/'] as $start) {
    Route::middleware('web')->where(['language' => '[a-z]{2,3}(-[a-z0-9]+)*', 'slug' => '[a-z0-9-]+(\.md)?'])->group(function () use ($start) {
        Route::get("{$start}articles/category/{slug}", [PublicController::class, 'category'])->name($start === '' ? 'articles.site.category' : 'articles.site.language.category');
        Route::get("{$start}articles/feed.xml", [PublicController::class, 'feed']);
    });
}

Route::middleware(['web', 'auth', 'verified', 'approved'])->prefix('admin/articles')->name('articles.')->group(function () {
    Route::get('/', [ArticleController::class, 'index'])->name('index');
    Route::post('/', [ArticleController::class, 'store'])->name('store');

    Route::get('authors', [AuthorController::class, 'index'])->name('authors.index');
    Route::get('authors/create', [AuthorController::class, 'create'])->name('authors.create');
    Route::post('authors', [AuthorController::class, 'store'])->name('authors.store');
    Route::get('authors/{author}', [AuthorController::class, 'edit'])->whereNumber('author')->name('authors.edit');
    Route::put('authors/{author}', [AuthorController::class, 'update'])->whereNumber('author')->name('authors.update');
    Route::delete('authors/{author}', [AuthorController::class, 'destroy'])->whereNumber('author')->name('authors.destroy');

    Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::put('categories/{category}', [CategoryController::class, 'update'])->whereNumber('category')->name('categories.update');
    Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->whereNumber('category')->name('categories.destroy');

    Route::put('pages/{page}', [ArticleController::class, 'update'])->whereNumber('page')->name('update');
    Route::delete('pages/{page}', [ArticleController::class, 'destroy'])->whereNumber('page')->name('destroy');
});
