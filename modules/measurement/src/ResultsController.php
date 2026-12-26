<?php

namespace Narvi\Measurement;

use App\Http\Controllers\Controller;
use App\Models\Page;
use Inertia\Inertia;
use Inertia\Response;

class ResultsController extends Controller
{
    /** The rest is in the tool itself, which shows it better. */
    private const int PAGES = 20;

    private const int CHANGES = 10;

    public function index(Results $results): Response
    {
        $sources = $results->sources();

        return Inertia::render('modules/measurement/results', [
            'note' => __(Results::NOTE),
            'sources' => array_map(fn (array $source): array => [
                ...$source,
                'events' => $results->totals($source),
                'days' => $results->daily($source),
                'pages' => Results::pages([$source])->limit(self::PAGES)->get()->map(fn (Count $count): array => ['path' => $count->path, 'events' => json_decode((string) $count->getAttribute('events'))])->all(),
            ], $sources),
            'silent' => $results->silent($sources),
            'changes' => Changes::rows(Changes::query()->limit(self::CHANGES)->get(), $sources, $results),
            // Whoever sees this page may not open the other one.
            'connectUrl' => request()->user()?->can('administer') ? route('admin.integrations.index', absolute: false) : null,
        ]);
    }

    /**
     * What the Page tab of the builder shows.
     *
     * @return array<string, mixed>
     */
    public static function tab(Page $page): array
    {
        $results = new Results;
        $places = Results::places([$page->id])[$page->id] ?? [];

        return [
            'note' => __(Results::NOTE),
            'sources' => array_map(fn (array $source): array => [...$source, 'events' => $results->totals($source, $places)], $page->published_at === null ? [] : $results->sources()),
            'resultsUrl' => route('measurement.results', absolute: false),
        ];
    }
}
