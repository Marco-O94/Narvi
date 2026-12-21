<?php

use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\PagePreviewController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'approved'])->prefix('admin')->name('admin.')->group(function () {
    Route::redirect('/', '/admin/pages');

    Route::post('pages/preview', PagePreviewController::class)->name('pages.preview');

    Route::whereNumber('page')->group(function () {
        Route::resource('pages', PageController::class)->except('show');
        Route::put('pages/{page}/publication', [PageController::class, 'publish'])->name('pages.publish');
        Route::delete('pages/{page}/publication', [PageController::class, 'unpublish'])->name('pages.unpublish');
    });
});
