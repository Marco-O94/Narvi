<?php

use App\Http\Controllers\Site\PageController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', PageController::class)->name('home');

Route::middleware(['auth', 'verified', 'approved'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

// Where an account waits until an administrator approves it. 401 on purpose: signed in, not let in.
Route::get('account/pending', fn (Request $request) => $request->user()->isApproved()
    ? redirect()->route('dashboard')
    : Inertia::render('auth/approval-pending')->toResponse($request)->setStatusCode(401)
)->middleware('auth')->name('approval.pending');

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';

// Every path no other route answers may be a page of the site.
Route::fallback(PageController::class)->name('site.page');
