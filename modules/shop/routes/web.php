<?php

use Illuminate\Support\Facades\Route;
use Narvi\Shop\CategoryController;
use Narvi\Shop\ChannelController;
use Narvi\Shop\FeedController;
use Narvi\Shop\PriceController;
use Narvi\Shop\ProductController;
use Narvi\Shop\PublicController;
use Narvi\Shop\SettingsController;

// With the language in front when it is not that of the site, as the pages do.
foreach (['', '{language}/'] as $start) {
    Route::middleware('web')->where(['language' => '[a-z]{2,3}(-[a-z0-9]+)*', 'slug' => '[a-z0-9-]+(\.md)?'])->group(function () use ($start) {
        $name = $start === '' ? 'shop.site.' : 'shop.site.language.';
        Route::get("{$start}products/{slug}", [PublicController::class, 'product'])->name("{$name}product");
        Route::get("{$start}products/category/{slug}", [PublicController::class, 'category'])->name("{$name}category");
    });
}

// Without a session: only the sales channels ask for it.
Route::get('feeds/{channel}-{secret}.{extension}', FeedController::class)->where(['channel' => '[a-z]+', 'secret' => '[A-Za-z0-9]{40}', 'extension' => 'csv|tsv']);

Route::middleware(['web', 'auth', 'verified', 'approved'])->prefix('admin/shop')->name('shop.')->group(function () {
    Route::get('products', [ProductController::class, 'index'])->name('products.index');
    Route::get('products/create', [ProductController::class, 'create'])->name('products.create');
    Route::post('products', [ProductController::class, 'store'])->name('products.store');
    Route::get('products/{product}', [ProductController::class, 'edit'])->name('products.edit');
    Route::put('products/{product}', [ProductController::class, 'update'])->name('products.update');
    Route::delete('products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
    Route::post('products/{product}/restore', [ProductController::class, 'restore'])->withTrashed()->name('products.restore');

    Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::put('categories/{category}', [CategoryController::class, 'update'])->whereNumber('category')->name('categories.update');
    Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->whereNumber('category')->name('categories.destroy');

    // Everybody may read the prices, and only administrators change them.
    Route::get('products/{product}/prices', [PriceController::class, 'edit'])->name('prices.edit');

    // As the prices: which products go where is for administrators.
    Route::get('channels/{channel?}', [ChannelController::class, 'index'])->name('channels.index');
    Route::get('products/{product}/channels', [ChannelController::class, 'product'])->name('products.channels');

    Route::middleware('can:administer')->group(function () {
        Route::post('channels/{channel}/choices', [ChannelController::class, 'choose'])->name('channels.choose');
        Route::post('choices/{choice}', [ChannelController::class, 'accept'])->whereNumber('choice')->name('choices.accept');
        Route::delete('choices/{choice}', [ChannelController::class, 'refuse'])->whereNumber('choice')->name('choices.refuse');
        Route::post('channels/{channel}/file', [ChannelController::class, 'make'])->name('channels.make');
        Route::post('channels/{channel}/secret', [ChannelController::class, 'renew'])->name('channels.renew');

        Route::put('products/{product}/prices', [PriceController::class, 'update'])->name('prices.update');
        Route::post('products/{product}/prices/waiting', [PriceController::class, 'accept'])->name('prices.accept');
        Route::delete('products/{product}/prices/waiting', [PriceController::class, 'refuse'])->name('prices.refuse');

        Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    });
});
