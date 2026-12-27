<?php

namespace App\Providers;

use App\DefaultAccountPolicy;
use App\Models\BlockReview;
use App\Models\Page;
use App\Models\Proposal;
use App\Models\User;
use App\Narvi;
use App\Site;
use App\Updates\Installation;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Foundation\PackageManifest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Modules\AccountPolicy;
use Narvi\Core\Modules\Modules;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(BlockRegistry::class, fn (): BlockRegistry => BlockReview::of(BlockRegistry::cached(
            $this->app->make(Repository::class),
            base_path('blocks'),
            $this->app->make(LoggerInterface::class),
            storage_path('app/blocks'),
            $this->app->make(Modules::class)->composites(),
        )));

        $this->app->bind(Installation::class, fn (): Installation => new Installation(Narvi::root(), Narvi::VERSION, Narvi::fromArchive()));

        $this->app->bind(AccountPolicy::class, fn (): AccountPolicy => $this->app->make(
            array_first($this->app->make(Modules::class)->accountPolicy) ?? DefaultAccountPolicy::class,
        ));

        // One for the whole process: a change that is open in one place is open for the tool that runs inside it.
        $this->app->singleton(Installer::class, fn (): Installer => new Installer(
            shipped: base_path('blocks'),
            installed: storage_path('app/blocks'),
            stored: function (): iterable {
                yield from Site::current()->lists();

                // shortcut: replacing a block checks every page, about 1 ms each. Search for those that use it when a site
                // has tens of thousands.
                foreach (Page::query()->select(['path', 'blocks'])->orderBy('path')->cursor() as $page) {
                    yield "page $page->path" => $page->blocks;
                }

                // One based on an older revision cannot be accepted any more, so it holds nothing back.
                foreach (Proposal::query()->join('pages', fn (JoinClause $join) => $join->on('pages.id', 'proposals.page_id')->on('pages.revision', 'proposals.revision'))->pluck('content', 'path') as $path => $content) {
                    yield Proposal::owner($path) => $content->blocks;
                }
            },
            changed: fn () => $this->app->forgetInstance(BlockRegistry::class),
            log: $this->app->make(LoggerInterface::class),
            modules: $this->app->make(Modules::class)->composites(),
            reviewed: BlockReview::of(...),
            replaced: BlockReview::ask(...),
            tools: base_path(),
        ));

        $this->registerModules();
    }

    /**
     * Register the providers of the modules that are on. Laravel does not find them by itself: what a module declares is under
     * "narvi" and not under "providers" of extra.laravel, the part of composer.json that Laravel keeps in bootstrap/cache.
     */
    private function registerModules(): void
    {
        $modules = $this->app->make(Modules::class);
        $modules->include($this->app->make(PackageManifest::class)->config('narvi'));

        // Also of the modules that are off, so that every site has the same tables and turning one on changes only a setting.
        $this->callAfterResolving('migrator', function (Migrator $migrator) use ($modules): void {
            foreach ($modules->included as ['provider' => $provider]) {
                $migrator->path(dirname((string) (new ReflectionClass($provider))->getFileName(), 2).'/database/migrations');
            }
        });

        $chosen = $modules->included === [] ? [] : $this->chosenModules();

        foreach ($modules->included as $name => $manifest) {
            if ($chosen[$name] ?? $manifest['on']) {
                $modules->load($this->app, $name);
            } else {
                // Its provider would add them. The panel names a module that is off too, in the Marketplace and in the history.
                $this->loadJsonTranslationsFrom(dirname((string) (new ReflectionClass($manifest['provider']))->getFileName(), 2).'/lang');
            }
        }
    }

    /**
     * @return array<string, bool>
     */
    private function chosenModules(): array
    {
        try {
            // Not App\Site: the models have no connection yet.
            return (array) json_decode((string) DB::table('settings')->where('key', 'site.modules')->value('value'), true);
        } catch (Throwable) {
            // Without a database, such as during a build or before the first migration, each module is as it declares.
            return [];
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Vite::useBuildDirectory(Narvi::buildDirectory());

        // What /up looks at. An update asks it whether the new release works.
        Event::listen(DiagnosingHealth::class, function (): void {
            DB::select('select 1');
            is_file(public_path(Narvi::buildDirectory().'/manifest.json')) || throw new RuntimeException('The front-end assets are missing.');
        });

        // One gate for now: who signs in and who is let in are both the administrators' call.
        Gate::define('administer', fn (User $user): bool => $user->is_admin === true);

        // From APP_URL: whoever asks for the email also sends the Host header, and could have the link lead to their site.
        ResetPassword::createUrlUsing(fn (User $user, string $token): string => Site::url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false)));
        // The signature leaves the address of the site out: see the route in routes/web.php.
        VerifyEmail::createUrlUsing(fn (User $user): string => Site::url(URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(config()->integer('auth.verification.expire', 60)),
            ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())],
            absolute: false,
        )));

        // Read on every request, so a token stops working as soon as its user may not use the panel.
        Sanctum::authenticateAccessTokensUsing(function (PersonalAccessToken $token, bool $isValid): bool {
            $user = $token->tokenable;

            return $isValid && $user instanceof User && $user->hasVerifiedEmail() && $user->isApproved();
        });

        // By user and not by token, or more tokens would give more calls.
        RateLimiter::for('mcp', fn (Request $request): Limit => Limit::perMinute(120)->by((string) $request->user()?->id));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
