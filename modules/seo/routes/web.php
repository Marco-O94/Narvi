<?php

use Illuminate\Support\Facades\Route;
use Narvi\Seo\AuditController;
use Narvi\Seo\BusinessController;
use Narvi\Seo\IndexNowKeyController;
use Narvi\Seo\MissingAddressController;
use Narvi\Seo\ReviewController;

Route::middleware('web')->get('{key}.txt', IndexNowKeyController::class)->where('key', '[0-9a-f]{32}')->name('seo.indexnow');

Route::middleware(['web', 'auth', 'verified', 'approved'])->prefix('admin/seo')->name('seo.')->group(function () {
    Route::get('audit', AuditController::class)->name('audit');
    Route::get('missing', MissingAddressController::class)->name('missing');
    Route::get('reviews', [ReviewController::class, 'index'])->name('reviews.index');
    Route::put('reviews/{page}', [ReviewController::class, 'update'])->whereNumber('page')->name('reviews.update');

    // As for the settings of the site: search engines read these facts on its behalf.
    Route::middleware('can:administer')->group(function () {
        Route::get('business', [BusinessController::class, 'edit'])->name('business.edit');
        Route::put('business', [BusinessController::class, 'update'])->name('business.update');
    });
});
