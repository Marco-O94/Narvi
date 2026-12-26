<?php

namespace Narvi\Measurement;

use App\Events\EventConfirmed;
use App\Measurement;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Narvi\Core\Modules\Modules;
use Narvi\Measurement\Tools\GoogleAds;
use Narvi\Measurement\Tools\GoogleAnalytics;
use Narvi\Measurement\Tools\Matomo;
use Narvi\Measurement\Tools\Meta;
use Narvi\Measurement\Tools\OpenAi;
use Narvi\Measurement\Tools\Plausible;
use Narvi\Measurement\Tools\PostHog;
use Narvi\Measurement\Tools\TikTok;
use Narvi\Measurement\Tools\Tool;
use Narvi\Measurement\Tools\Umami;
use stdClass;

class MeasurementServiceProvider extends ServiceProvider
{
    /** @var list<class-string<Tool>> */
    public const array TOOLS = [
        Matomo::class, GoogleAnalytics::class, Plausible::class, PostHog::class, Umami::class,
        GoogleAds::class, Meta::class, OpenAi::class, TikTok::class,
    ];

    public function boot(Modules $modules): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'measurement');
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');

        $modules->consentPolicy('measurement', Consent::class);
        $modules->blocks('measurement', __DIR__.'/../blocks');
        $modules->source('measurement', 'question', fn (stdClass $props, string $language): array => new Consent()->question($language));
        $modules->source('measurement', 'choices', fn (stdClass $props, string $language): array => ['label' => new Consent()->words($language)['link']]);
        $modules->pages('measurement', __DIR__.'/../resources/js/pages');

        foreach (self::TOOLS as $tool) {
            $modules->measurement('measurement', $tool, __DIR__.'/../resources/js/measurement/'.$tool::name().'.ts');
            $modules->integration('measurement', $tool::name(), $tool);
        }

        // The scripts of Meta, OpenAI and TikTok write these, so they are not encrypted: with them the tool knows that the browser and the server speak of one visit.
        EncryptCookies::except(['_fbp', '_fbc', '__oppref', '__obref', '_ttp']);

        Event::listen(function (EventConfirmed $event): void {
            $at = now();
            defer(fn () => ServerEvent::store($event, $at, self::TOOLS), always: true);
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => app(Results::class)->read(self::TOOLS))->name('measurement-results')->dailyAt('05:30');
            $schedule->call(fn () => ServerEvent::send(self::TOOLS))->name('measurement-server-events')->everyMinute()->withoutOverlapping(30);
            $schedule->command('model:prune', ['--model' => [ServerEvent::class]])->daily();
        });

        // The schedule above is gone then, and with it what deletes the data of the visitors.
        $modules->turningOff(
            'measurement',
            fn () => ServerEvent::query()->delete(),
            deleted: [
                'The orders and the forms that the server still had to tell a tool',
                'The list of the orders and the forms told to a tool in the last 30 days',
            ],
            stays: [
                'What is connected',
                'The consent',
                'The results',
            ],
            notes: [
                'No tool loads and nothing is measured.',
            ],
        );

        $modules->navigation('measurement', 'Results', 'measurement.results');
        $modules->pageTab('measurement', 'results', ResultsController::tab(...), last: true);
        $modules->dashboardList('measurement', 'pages', 'Most viewed pages', 'The five pages with the most views in the last 28 days, by the statistics tool that is connected, or by the first of them.', 'measurement.results', function (): Collection {
            $sources = array_slice((new Results)->sources(), 0, 1);

            return Results::pages($sources)->limit(5)->get()->map(fn (Count $count): array => [
                'title' => $count->path,
                'detail' => __(':count views in :tool', ['count' => number_format(json_decode((string) $count->getAttribute('events'))->page_view ?? 0, thousands_separator: app()->isLocale('it') ? '.' : ','), 'tool' => $sources[0]['title']]),
            ]);
        });
        $modules->navigation('measurement', 'Consent', 'measurement.consent.edit', 'administer');
        $modules->tool('measurement', ListEvents::class);
        $modules->tool('measurement', GetResults::class);
        $modules->tool('measurement', ListChanges::class);
        $modules->setupStep('measurement', 'Ask visitors for their consent', 'measurement.consent.edit', fn (): bool => app(Measurement::class)->asked() === [] || Consent::missingBlocks() === []);
    }
}
