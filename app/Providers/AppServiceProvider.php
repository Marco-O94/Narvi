<?php

namespace App\Providers;

use App\Models\Page;
use App\Models\User;
use App\Site;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Psr\Log\LoggerInterface;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // shortcut: every block is read and checked again on each request that uses them, about 8 ms for
        // the seven core blocks. Cache the definitions when a site has many blocks.
        $this->app->singleton(BlockRegistry::class, fn (): BlockRegistry => BlockRegistry::fromDirectory(
            base_path('blocks'),
            $this->app->make(LoggerInterface::class),
            storage_path('app/blocks'),
        ));

        $this->app->bind(Installer::class, fn (): Installer => new Installer(
            shipped: base_path('blocks'),
            installed: storage_path('app/blocks'),
            // shortcut: every page is read into memory, search in the database when a site has thousands
            stored: fn (): array => [
                'header' => Site::current()->header,
                'footer' => Site::current()->footer,
                ...Page::query()->orderBy('path')->get(['path', 'blocks'])
                    ->mapWithKeys(fn (Page $page): array => ["page $page->path" => $page->blocks])->all(),
            ],
            changed: fn () => $this->app->forgetInstance(BlockRegistry::class),
            log: $this->app->make(LoggerInterface::class),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // One gate for now: who signs in and who is let in are both the administrators' call.
        Gate::define('administer', fn (User $user): bool => $user->is_admin === true);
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
