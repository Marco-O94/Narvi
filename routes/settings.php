<?php

use App\Http\Controllers\Auth\ProviderLoginController;
use App\Http\Controllers\Settings\AuthenticationController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Models\AuthProvider;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    // Throttled because an email change checks the current password.
    Route::patch('settings/profile', [ProfileController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');

    // Changing who may sign in is as sensitive as changing a password.
    Route::middleware(['can:manage-authentication', RequirePassword::class])->group(function () {
        Route::get('settings/authentication', [AuthenticationController::class, 'edit'])
            ->name('authentication.edit');

        Route::put('settings/authentication/{driver}', [AuthenticationController::class, 'update'])
            ->whereIn('driver', array_keys(AuthProvider::DRIVERS))
            ->name('authentication.update');
    });
});

Route::middleware(['guest', 'throttle:10,1'])->group(function () {
    Route::get('auth/{driver}/redirect', [ProviderLoginController::class, 'redirect'])
        ->name('auth.provider.redirect');

    Route::get('auth/{driver}/callback', [ProviderLoginController::class, 'callback'])
        ->name('auth.provider.callback');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
