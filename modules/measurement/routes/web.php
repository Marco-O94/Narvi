<?php

use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Narvi\Measurement\ConsentController;
use Narvi\Measurement\ResultsController;

Route::middleware(['web', 'auth', 'verified', 'approved'])->get('admin/measurement/results', [ResultsController::class, 'index'])->name('measurement.results');

// What is said here decides whether data of visitors goes to somebody else, and the owner of the site answers for it.
Route::middleware(['web', 'auth', 'verified', 'approved', 'can:administer', RequirePassword::class])->prefix('admin/measurement/consent')->name('measurement.consent.')->group(function () {
    Route::get('/', [ConsentController::class, 'edit'])->name('edit');
    Route::put('/', [ConsentController::class, 'update'])->name('update');
    Route::put('exempt/{module}/{script}', [ConsentController::class, 'sign'])->name('sign');
    Route::delete('exempt/{module}/{script}', [ConsentController::class, 'withdraw'])->name('withdraw');
});
