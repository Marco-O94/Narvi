<?php

use Illuminate\Support\Facades\Route;
use Narvi\Articles\AddressController;
use Narvi\Articles\ArticleController;
use Narvi\Articles\AuthorController;
use Narvi\Articles\CategoryController;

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

    // As for the settings of the site: the public addresses change, and the template of every article.
    Route::middleware('can:administer')->group(function () {
        Route::get('template', [ArticleController::class, 'template'])->name('template');
        Route::get('addresses', [AddressController::class, 'edit'])->name('addresses.edit');
        Route::put('addresses', [AddressController::class, 'update'])->name('addresses.update');
    });
});
