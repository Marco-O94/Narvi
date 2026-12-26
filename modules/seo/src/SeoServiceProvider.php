<?php

namespace Narvi\Seo;

use App\Events\AddressNotFound;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Narvi\Core\Modules\Modules;

class SeoServiceProvider extends ServiceProvider
{
    public function boot(Modules $modules): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');

        Event::listen(function (AddressNotFound $event): void {
            $referrer = MissingAddress::referrer(request());

            // "always", because the answer is a 404.
            defer(fn () => MissingAddress::record($event->path, $referrer), always: true);
        });

        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('model:prune', ['--model' => [MissingAddress::class]])->daily());

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => app(SearchConsole::class)->read())->name('seo-search-console')->dailyAt('05:00');
            $schedule->call(fn () => app(IndexNow::class)->tell())->name('seo-indexnow')->everyTenMinutes()->withoutOverlapping(30);
        });

        $modules->pages('seo', __DIR__.'/../resources/js/pages');
        $modules->navigation('seo', 'SEO check', 'seo.audit');
        $modules->navigation('seo', 'Missing addresses', 'seo.missing');
        $modules->navigation('seo', 'Page reviews', 'seo.reviews.index');
        $modules->navigation('seo', 'Business facts', 'seo.business.edit', 'administer');
        $modules->tool('seo', SeoAudit::class);
        $modules->tool('seo', ListMissing::class);
        $modules->tool('seo', GetBusiness::class);
        $modules->tool('seo', SaveBusiness::class);
        $modules->tool('seo', PagePerformance::class);
        $modules->integration('seo', 'search-console', SearchConsole::class);
        $modules->integration('seo', 'indexnow', IndexNow::class);
        $modules->structuredData('seo', StructuredData::nodes(...));
        $modules->summary('seo', 'Page reviews due', 'seo.reviews.index', fn (): array => [
            'total' => $due = Review::due()->count(),
            'detail' => trans_choice('page|pages', $due),
        ]);
        $modules->dashboardList('seo', 'missing', 'Missing addresses', 'The five addresses that visitors ask for most and that do not exist.', 'seo.missing', fn (): Collection => MissingAddress::open()->limit(5)->get()->map(fn (MissingAddress $address): array => [
            'title' => $address->path,
            'detail' => trans_choice(':count visit|:count visits', $address->hits),
            'at' => $address->last_seen_at,
        ]));
    }
}
