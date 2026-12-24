<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\SearchEngineController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Http\Controllers\VerifyEmailController;

Route::get('/', PageController::class)->name('home');

// Without a session: a crawler keeps no cookies.
Route::withoutMiddleware('web')->group(function () {
    Route::get('robots.txt', [SearchEngineController::class, 'robots'])->name('robots');
    Route::get('sitemap.xml', [SearchEngineController::class, 'sitemap'])->name('sitemap');
    Route::get('llms.txt', [SearchEngineController::class, 'llms'])->name('llms');
});

Route::middleware(['auth', 'verified', 'approved'])->group(function () {
    Route::get('admin', DashboardController::class)->name('dashboard');
});

// Replaces the route of Fortify, whose signature covers the host: the link in the email starts with APP_URL, and behind a proxy
// the request may name another scheme or host.
Route::get('email/verify/{id}/{hash}', [VerifyEmailController::class, '__invoke'])
    ->middleware(['auth', 'signed:relative', 'throttle:6,1'])
    ->name('verification.verify');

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
