<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Listing;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;
use Narvi\Core\Modules\Modules;

class UsersController extends Controller
{
    /**
     * Show who has an account, the access tokens of all, and whether new people may register.
     */
    public function index(Request $request, Modules $modules): Response
    {
        return Inertia::render('settings/users', [
            // Null when a module decides who may register, and the setting may do nothing.
            'registrationOpen' => $modules->accountPolicy === [] ? Setting::registrationIsOpen() : null,
            // Pending accounts first. The migration "add_list_indexes" has an index on this order.
            'users' => Listing::page(
                $request,
                User::query()->orderByRaw('(approved_at is null and needs_approval) desc')->latest()->latest('id'),
                ['name', 'email'],
                fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'isAdmin' => $user->is_admin,
                    'approved' => $user->isApproved(),
                    'needsApproval' => $user->needs_approval,
                    'verified' => $user->hasVerifiedEmail(),
                ],
            ),
            'tokens' => Listing::page(
                $request,
                PersonalAccessToken::query()
                    ->join('users', 'users.id', '=', 'tokenable_id')
                    ->where('tokenable_type', (new User)->getMorphClass())
                    ->select(['personal_access_tokens.*', 'users.name as owner', 'users.email as owner_email'])
                    ->latest('personal_access_tokens.id'),
                ['personal_access_tokens.name', 'users.name', 'users.email'],
                fn (PersonalAccessToken $token): array => [
                    ...User::tokenRow($token),
                    'owner' => $token->getAttribute('owner').' ('.$token->getAttribute('owner_email').')',
                ],
                'tokens_',
            ),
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
     * Revoke an access token of any user.
     */
    public function revokeToken(PersonalAccessToken $token): RedirectResponse
    {
        $token->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Token revoked.')]);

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
