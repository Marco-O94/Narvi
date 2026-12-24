<?php

use Illuminate\Support\Facades\Route;
use Narvi\Contact\MessageController;

Route::middleware('web')->name('contact.messages.')->group(function () {
    Route::post('contact/messages', [MessageController::class, 'store'])->middleware('throttle:contact')->name('store');

    Route::middleware(['auth', 'verified', 'approved'])->prefix('admin/contact/messages')->group(function () {
        Route::get('/', [MessageController::class, 'index'])->name('index');
        Route::get('spam', [MessageController::class, 'spam'])->name('spam');

        // Up to 18 digits: a longer id does not fit the column.
        Route::where(['message' => '[0-9]{1,18}'])->group(function () {
            Route::put('{message}/read', [MessageController::class, 'read'])->name('read');
            Route::put('{message}/keep', [MessageController::class, 'keep'])->name('keep');
            Route::delete('{message}', [MessageController::class, 'destroy'])->name('destroy');
        });
    });
});
