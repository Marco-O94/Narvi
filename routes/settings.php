<?php

use App\Http\Controllers\Auth\ProviderLoginController;
use App\Http\Controllers\Settings\AppearanceController;
use App\Http\Controllers\Settings\AuthenticationController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\TokensController;
use App\Http\Controllers\Settings\UsersController;
use App\Models\AuthProvider;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'approved'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    // Throttled because an email change checks the current password.
    Route::patch('settings/profile', [ProfileController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('profile.update');
});

Route::middleware(['auth', 'verified', 'approved'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::get('settings/appearance', [AppearanceController::class, 'edit'])->name('appearance.edit');
    Route::put('settings/appearance', [AppearanceController::class, 'update'])->name('appearance.update');

    Route::middleware(RequirePassword::class)->group(function () {
        Route::get('settings/tokens', [TokensController::class, 'index'])->name('tokens.index');
        Route::post('settings/tokens', [TokensController::class, 'store'])->name('tokens.store');
    });

    // Revoking only takes rights away, so it does not wait for the password.
    Route::delete('settings/tokens/{token}', [TokensController::class, 'destroy'])
        ->where('token', '[0-9]{1,18}')
        ->name('tokens.destroy');

    // Changing who may sign in is as sensitive as changing a password.
    Route::middleware(['can:administer', RequirePassword::class])->group(function () {
        Route::get('settings/users', [UsersController::class, 'index'])->name('users.index');
        Route::put('settings/users/registration', [UsersController::class, 'registration'])->name('users.registration');
        Route::put('settings/users/{user}/approval', [UsersController::class, 'approve'])->name('users.approve');
        Route::delete('settings/users/{user}/approval', [UsersController::class, 'revoke'])->name('users.revoke');
        Route::delete('settings/users/tokens/{token}', [UsersController::class, 'revokeToken'])
            ->where('token', '[0-9]{1,18}')
            ->name('users.tokens.revoke');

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
