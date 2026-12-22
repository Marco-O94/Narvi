<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\SearchEngineController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', PageController::class)->name('home');

// Without a session: a crawler keeps no cookies.
Route::withoutMiddleware('web')->group(function () {
    Route::get('robots.txt', [SearchEngineController::class, 'robots'])->name('robots');
    Route::get('sitemap.xml', [SearchEngineController::class, 'sitemap'])->name('sitemap');
});

Route::middleware(['auth', 'verified', 'approved'])->group(function () {
    Route::get('admin', DashboardController::class)->name('dashboard');
});

Route::redirect('dashboard', '/admin');

// Where an account waits until an administrator approves it. 401 on purpose: signed in, not let in.
Route::get('account/pending', fn (Request $request) => match (true) {
    $request->user()->isApproved() => redirect()->route('dashboard'),
    ! $request->user()->needs_approval => redirect()->route('home'),
    default => Inertia::render('auth/approval-pending')->toResponse($request)->setStatusCode(401),
})->middleware('auth')->name('approval.pending');

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';

// Every path no other route answers may be a page of the site.
Route::fallback(PageController::class)->name('site.page');
