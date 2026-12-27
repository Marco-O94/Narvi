<?php

namespace App\Http\Middleware;

use App\Http\PanelErrorPage;
use App\Integrations;
use App\Languages;
use App\Models\Page;
use App\Models\User;
use App\PanelLanguage;
use App\Site;
use App\Theme;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Inertia\Inertia;
use Inertia\Middleware;
use Narvi\Core\Blocks\BlockRegistry;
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

    /** The name in the session of a change that was not made, because the password came first. */
    private const string INTERRUPTED = 'password.interrupted';

    public function handle(Request $request, Closure $next)
    {
        $response = parent::handle($request, $next);

        // What was sent is lost, whichever route of the core or of a module asked: share() says so on the next screen. The updates have a notice of their own.
        if (! $request->isMethod('GET') && ! $request->routeIs('admin.updates.*') && $response->isRedirect(route('password.confirm'))) {
            $request->session()->put(self::INTERRUPTED, true);
        }

        return $response;
    }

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

        // Not in the answer to a script of the panel, which shows no message.
        if ($isPanel && $request->isMethod('GET') && ! $request->expectsJson() && $request->session()->pull(self::INTERRUPTED)) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => __('Nothing was changed: your password was needed first. Make your choice again.')]);
        }

        // Signing out forgets the key, so the Back button shows nothing of the panel. Without HTTPS the browser cannot
        // encrypt, and Inertia would stop updating the address.
        Inertia::encryptHistory($user !== null && $request->isSecure());

        return [
            ...parent::share($request),
            // Only the panel shows it.
            'name' => $site->name ?? config('app.name'),
            ...PanelErrorPage::isPanel($request) ? [
                'panelLanguage' => app()->getLocale(),
                // For the menu of the account: each in its own words.
                'panelLanguages' => collect(PanelLanguage::ALL)->mapWithKeys(fn (string $tag): array => [$tag => Languages::ownName($tag)]),
            ] : [],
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
     * @return array{pages: int, blocks: int, integrations: int, users: int}
     */
    private function waiting(User $user, bool $isPanel): array
    {
        $isAdministrator = $isPanel && $user->can('administer');

        return [
            'pages' => $isPanel ? Page::query()->whereHas('proposal')->count() : 0,
            'blocks' => $isAdministrator ? app(BlockRegistry::class)->waiting() : 0,
            'integrations' => $isAdministrator ? app(Integrations::class)->waiting() : 0,
            'users' => $isAdministrator ? User::waiting()->count() : 0,
        ];
    }
}
