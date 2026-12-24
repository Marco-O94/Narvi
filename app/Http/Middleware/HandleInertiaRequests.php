<?php

namespace App\Http\Middleware;

use App\Integrations;
use App\Models\Page;
use App\Models\User;
use App\Site;
use App\Theme;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Inertia\Inertia;
use Inertia\Middleware;
use Narvi\Core\Modules\Modules;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        // The parent reads public/build only, and a release from an archive has its own folder there.
        return Vite::manifestHash();
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $site = $user === null ? null : Site::current();
        $isApproved = $user?->isApproved() === true;
        $isPanel = $request->is('admin', 'admin/*', 'settings/*');

        // Signing out forgets the key, so the Back button shows nothing of the panel. Without HTTPS the browser cannot
        // encrypt, and Inertia would stop updating the address.
        Inertia::encryptHistory($user !== null && $request->isSecure());

        return [
            ...parent::share($request),
            // Only the panel shows it.
            'name' => $site->name ?? config('app.name'),
            'auth' => [
                'user' => $user,
            ],
            // For the previews of the blocks. The rest of the panel keeps its own look.
            ...$site !== null && $request->is('admin/*') ? ['siteTheme' => Theme::tokens($site->theme)] : [],
            'moduleNavigation' => fn (): array => $isApproved ? app(Modules::class)->menu($user->can(...), $isPanel) : [],
            'waiting' => fn (): ?array => $isApproved ? $this->waiting($user, $isPanel) : null,
            'hasIntegrations' => $user !== null && app(Modules::class)->integrations !== [],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * How many of the core wait for a person, by the entry of the menu. Zeros on the public site, which shows no menu.
     *
     * @return array{pages: int, integrations: int, users: int}
     */
    private function waiting(User $user, bool $isPanel): array
    {
        $isAdministrator = $isPanel && $user->can('administer');

        return [
            'pages' => $isPanel ? Page::query()->whereHas('proposal')->count() : 0,
            'integrations' => $isAdministrator ? app(Integrations::class)->waiting() : 0,
            'users' => $isAdministrator ? User::waiting()->count() : 0,
        ];
    }
}
