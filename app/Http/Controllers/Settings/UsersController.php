<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UsersController extends Controller
{
    /**
     * Show who has an account, and whether new people may register.
     */
    public function index(): Response
    {
        return Inertia::render('settings/users', [
            'registrationOpen' => Setting::registrationIsOpen(),
            // shortcut: newest 200 accounts with pending ones first, paginate when a site outgrows it
            'users' => User::query()
                ->orderByRaw('approved_at is not null')
                ->latest()
                ->limit(200)
                ->get()
                ->map(fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'isAdmin' => $user->is_admin,
                    'approved' => $user->isApproved(),
                    'verified' => $user->hasVerifiedEmail(),
                ]),
        ]);
    }

    /**
     * Let an account into the panel.
     */
    public function approve(User $user): RedirectResponse
    {
        // Until the address is proven, the account may belong to whoever typed it first.
        abort_unless($user->hasVerifiedEmail(), 422, __('This account has not verified its email address.'));

        $user->forceFill(['approved_at' => $user->freshTimestamp()])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name can now use the panel.', ['name' => $user->name])]);

        return back();
    }

    /**
     * Take an account back out of the panel.
     */
    public function revoke(Request $request, User $user): RedirectResponse
    {
        // An administrator locked out by a click could only be restored from the server.
        abort_if($user->is_admin, 403, __('An administrator cannot be revoked.'));

        $user->forceFill(['approved_at' => null])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name can no longer use the panel.', ['name' => $user->name])]);

        return back();
    }

    /**
     * Open or close registration.
     */
    public function registration(Request $request): RedirectResponse
    {
        Setting::write(Setting::REGISTRATION_OPEN, $request->boolean('open'));

        Inertia::flash('toast', ['type' => 'success', 'message' => $request->boolean('open')
            ? __('Registration is open.')
            : __('Registration is closed.')]);

        return back();
    }
}
