<?php

namespace Narvi\Measurement;

use App\Measurement;
use App\Models\Integration;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Revision;
use App\Models\Setting;
use App\StoredText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Narvi\Core\Modules\Purpose;
use Narvi\Measurement\Tools\GivesResults;
use Narvi\Measurement\Tools\Tool;
use stdClass;
use Throwable;

/**
 * A short summary of what the connected tools counted, next to what changed on the site. Only the scheduler and the test of the panel ask a tool.
 *
 * Two tools never count the same, so nothing here adds or compares the numbers of one with those of another.
 *
 * @phpstan-type Source array{tool: string, title: string, counts: 'agreed'|'all', gaps: string|null, from: string, to: string, compared: bool, error: string|null}
 * @phpstan-type Place array{path: string, from: string|null, until: string|null}
 * @phpstan-type Total array{event: string, count: int, before: int|null, change: string|null}
 */
final class Results
{
    /** What the numbers of the last days are compared with is as long. */
    public const int DAYS = 28;

    /** Before and after a change. */
    public const int AROUND = 7;

    /** What whoever reads the numbers must know, in the panel and through the tools. */
    public const string NOTE = 'These are counts of what happened, not of people. A visitor who did not agree, or whose browser blocks the tool, is missing, so the real numbers are higher, and how many are missing changes with the question about consent. "No clear change" means that chance alone can explain the difference. Also a clear one does not say why: the season, an ad or another change can be the cause.';

    private const int KEEP_DAYS = 180;

    /** The tools correct the numbers of the last days. */
    private const int AGAIN = 3;

    /** Two or three questions each. What is older comes on the next days. */
    private const int DAYS_AT_ONCE = 30;

    /** The setting with the site that each tool counted. */
    private const string COUNTED = 'measurement.counted';

    /** @var array<string, array<string, true>> the days with numbers, by tool */
    private array $days = [];

    /**
     * Read the days that are missing, the newest first. What was read before stays when a tool does not answer.
     *
     * @param  list<class-string<Tool>>  $tools
     */
    public function read(array $tools): void
    {
        foreach (self::readable($tools) as $name => [$tool, $connection]) {
            $counted = (array) Setting::read(self::COUNTED);
            $now = $tool->counted($connection->settings);

            // Another site now: its numbers after those of the first one would look like a change.
            if (($counted[$name] ?? null) !== $now) {
                Count::query()->where('tool', $name)->delete();
                Setting::write(self::COUNTED, (object) [...$counted, $name => $now]);
            }

            try {
                foreach ($this->missing($name) as $day) {
                    $this->store($name, $day, $tool->day($connection, $day));
                }

                $connection->worked();
            } catch (ServiceRefused $refused) {
                $connection->failed($refused->getMessage());
            } catch (Throwable $exception) {
                report($exception);
                $connection->failed($tool->title().' did not give the numbers, or not in the way that was expected. The log of the application says more.');
            }
        }

        Count::query()->where('day', '<', now()->subDays(self::KEEP_DAYS)->toDateString())->delete();
    }

    /**
     * The tools with a key and with numbers, in alphabetical order.
     *
     * @return list<Source>
     */
    public function sources(): array
    {
        $purposes = array_column(app(Measurement::class)->forPage()['tools'] ?? [], 'purpose', 'name');
        $counted = (array) Setting::read(self::COUNTED);
        $sources = [];

        foreach (self::readable(MeasurementServiceProvider::TOOLS) as $name => [$tool, $connection]) {
            $last = Count::query()->where('tool', $name)->max('day');

            // Until the next reading the numbers are those of the site that was connected before.
            if (! is_string($last) || ($counted[$name] ?? null) !== $tool->counted($connection->settings)) {
                continue;
            }

            $to = CarbonImmutable::parse($last);
            $read = $this->days($name);
            $days = 1;

            while ($days < self::DAYS && isset($read[$to->subDays($days)->toDateString()])) {
                $days++;
            }

            $sources[] = [
                'tool' => $name,
                'title' => $tool->title(),
                'counts' => ($purposes[$name] ?? null) === Purpose::Necessary->value ? 'all' : 'agreed',
                'gaps' => $tool->gaps(),
                'from' => $to->subDays($days - 1)->toDateString(),
                'to' => $last,
                'compared' => $this->isRead($name, $to->subDays(2 * self::DAYS - 1), 2 * self::DAYS),
                'error' => $connection->failed_at > $connection->worked_at ? StoredText::inPanel($connection->error) : null,
            ];
        }

        usort($sources, fn (array $a, array $b): int => $a['title'] <=> $b['title']);

        return $sources;
    }

    /**
     * The tools with a key that are not among the sources, and why when they refused.
     *
     * @param  list<Source>  $sources
     * @return list<array{title: string, error: string|null}>
     */
    public function silent(array $sources): array
    {
        $silent = array_diff_key(self::readable(MeasurementServiceProvider::TOOLS), array_column($sources, null, 'tool'));

        return array_values(array_map(fn (array $one): array => [
            'title' => $one[0]->title(),
            'error' => $one[1]->failed_at > $one[1]->worked_at ? StoredText::inPanel($one[1]->error) : null,
        ], $silent));
    }

    /**
     * What happened in the days of the source, and in as many before.
     *
     * @param  Source  $source
     * @param  list<Place>|null  $places  null for the whole site
     * @return list<Total> the page views first, then what happened at least once
     */
    public function totals(array $source, ?array $places = null): array
    {
        $from = CarbonImmutable::parse($source['from']);

        return self::compare(
            $source['compared'] ? $this->sum($source['tool'], $places, $from->subDays(self::DAYS), self::DAYS) : null,
            $this->sum($source['tool'], $places, $from, (int) $from->diffInDays($source['to']) + 1),
        );
    }

    /**
     * The same around the day of a change, which is left out because it has some of both.
     *
     * @param  Source  $source
     * @param  list<Place>|null  $places
     * @return list<Total>|null null until all the days have numbers
     */
    public function around(array $source, ?array $places, string $day): ?array
    {
        $day = CarbonImmutable::parse($day);

        return $this->isRead($source['tool'], $day->subDays(self::AROUND), self::AROUND) && $this->isRead($source['tool'], $day->addDay(), self::AROUND)
            ? self::compare($this->sum($source['tool'], $places, $day->subDays(self::AROUND), self::AROUND), $this->sum($source['tool'], $places, $day->addDay(), self::AROUND))
            : null;
    }

    /**
     * The page views of each day with numbers, of the days of the source and of as many before when it is compared with them.
     *
     * @param  Source  $source
     * @return list<array{day: string, count: int}> the oldest first
     */
    public function daily(array $source): array
    {
        $from = CarbonImmutable::parse($source['from'])->subDays($source['compared'] ? self::DAYS : 0);

        return array_values(Count::query()
            ->where(['tool' => $source['tool'], 'event' => 'page_view'])
            ->whereBetween('day', [$from->toDateString(), $source['to']])
            ->groupBy('day')
            ->orderBy('day')
            ->selectRaw('day, sum(count) as total')
            ->toBase()
            ->get()
            ->map(fn (stdClass $row): array => ['day' => (string) $row->day, 'count' => (int) $row->total])
            ->all());
    }

    /**
     * The pages of the sources, the most viewed first.
     *
     * @param  list<Source>  $sources
     * @return Builder<Count> with "tool", "path", and "events" as a JSON object
     */
    public static function pages(array $sources): Builder
    {
        $byEvent = Count::query()->select('tool', 'path', 'event')->selectRaw('sum(count)::bigint as total')->where('path', '!=', '')->groupBy('tool', 'path', 'event')
            ->where(function (Builder $query) use ($sources): void {
                $query->whereRaw('false');

                foreach ($sources as $source) {
                    $query->orWhere(fn (Builder $query) => $query->where('tool', $source['tool'])->whereBetween('day', [$source['from'], $source['to']]));
                }
            });

        return Count::query()->fromSub($byEvent, 'measurement_counts')
            ->select('tool', 'path')
            ->selectRaw('jsonb_object_agg(event, total) as events')
            ->groupBy('tool', 'path')
            ->orderBy('tool')
            ->orderByRaw("coalesce(sum(total) filter (where event = 'page_view'), 0) desc")
            ->orderBy('path');
    }

    /**
     * Where each page was public, and on which days. Another page can have had the same address before or after it.
     *
     * The first address counts from the days before Narvi knew the page, when it was often on an older site with the same tool. So do the
     * addresses that an administrator leads to it. Never from days when another page was there.
     *
     * @param  list<int>  $ids  of the pages
     * @return array<int, list<Place>> by the id of the page
     */
    public static function places(array $ids): array
    {
        $states = Revision::query()->whereIn('page_id', $ids)->orderBy('revision')->get(['page_id', 'public_path', 'created_at'])->groupBy('page_id');
        $redirects = Redirect::query()->whereIn('page_id', $ids)->get(['page_id', 'path', 'created_at'])->groupBy('page_id');
        $places = [];

        foreach (Page::withTrashed()->whereKey($ids)->get(['id', 'path', 'published_at', 'deleted_at', 'created_at']) as $page) {
            $since = $page->created_at;
            $own = [];

            // A state in the history ends with its change. The page as it is now has not ended.
            foreach ([...$states->get($page->id, []), new Revision()->forceFill(['public_path' => $page->published_at === null || $page->trashed() ? null : $page->path])] as $state) {
                $last = array_key_last($own);

                if ($last !== null && $own[$last]['path'] === $state->public_path && $own[$last]['until'] == $since) {
                    $own[$last]['until'] = $state->created_at;
                } elseif ($state->public_path !== null) {
                    $own[] = ['path' => $state->public_path, 'since' => $since, 'until' => $state->created_at, 'isFirst' => $own === []];
                }

                $since = $state->created_at;
            }

            foreach ($redirects->get($page->id, []) as $redirect) {
                if (! in_array($redirect->path, array_column($own, 'path'), true)) {
                    $own[] = ['path' => $redirect->path, 'since' => $redirect->created_at, 'until' => null, 'isFirst' => true];
                }
            }

            $places[$page->id] = $own;
        }

        $others = Revision::query()->whereIn('public_path', array_unique(array_column(array_merge(...$places), 'path')))->get(['page_id', 'public_path', 'created_at'])->groupBy('public_path');

        return Arr::map($places, fn (array $own, int $id): array => array_map(fn (array $place): array => [
            'path' => $place['path'],
            'from' => ($place['isFirst']
                ? $others->get($place['path'])?->filter(fn (Revision $other): bool => $other->page_id !== $id && $other->created_at <= $place['since'])->max('created_at')
                : $place['since'])?->toDateString(),
            'until' => $place['until']?->toDateString(),
        ], $own));
    }

    /**
     * @param  array<string, int>|null  $before
     * @param  array<string, int>  $now
     * @return list<Total>
     */
    private static function compare(?array $before, array $now): array
    {
        return array_map(fn (string $event): array => [
            'event' => $event,
            'count' => $count = $now[$event] ?? 0,
            'before' => $before === null ? null : $before[$event] ?? 0,
            'change' => $before === null ? null : self::change($before[$event] ?? 0, $count),
        ], array_values(array_unique(['page_view', ...array_keys($now), ...array_keys($before ?? [])])));
    }

    /**
     * Two counts of things that happen by chance differ by about the root of their sum. Twice that is the usual line, about one time in
     * twenty by chance alone.
     *
     * @return 'more'|'less'|'no clear change'
     */
    private static function change(int $before, int $now): string
    {
        return match (true) {
            abs($now - $before) <= 2 * sqrt($now + $before) => 'no clear change',
            $now > $before => 'more',
            default => 'less',
        };
    }

    /**
     * @param  list<Place>|null  $places
     * @return array<string, int> by event, those that happened
     */
    private function sum(string $tool, ?array $places, CarbonImmutable $from, int $days): array
    {
        return Count::query()
            ->where('tool', $tool)
            ->whereBetween('day', [$from->toDateString(), $from->addDays($days - 1)->toDateString()])
            ->when($places !== null, fn (Builder $query) => $query->where(function (Builder $query) use ($places): void {
                $query->whereRaw('false');

                foreach ($places ?? [] as ['path' => $path, 'from' => $from, 'until' => $until]) {
                    $query->orWhere(fn (Builder $query) => $query->where('path', $path)
                        ->when($from !== null, fn (Builder $query) => $query->where('day', '>=', $from))
                        ->when($until !== null, fn (Builder $query) => $query->where('day', '<=', $until)));
                }
            }))
            ->groupBy('event')
            ->orderBy('event')
            ->havingRaw('sum(count) > 0')
            ->selectRaw('event, sum(count) as total')
            ->toBase()
            ->pluck('total', 'event')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }

    private function isRead(string $tool, CarbonImmutable $from, int $days): bool
    {
        $read = $this->days($tool);

        return array_all(range(0, $days - 1), fn (int $number): bool => isset($read[$from->addDays($number)->toDateString()]));
    }

    /**
     * The days that were read, without those before the tool counted anything: it was not on the site yet, and 0 would look like a "before".
     *
     * @return array<string, true>
     */
    private function days(string $tool): array
    {
        return $this->days[$tool] ??= array_fill_keys(self::daysOf($tool, (string) Count::query()->where('tool', $tool)->where('count', '>', 0)->min('day')), true);
    }

    /**
     * @return list<string>
     */
    private static function daysOf(string $tool, string $first = ''): array
    {
        return array_values(Count::query()->where(['tool' => $tool, 'path' => '', 'event' => 'page_view'])->when($first !== '', fn (Builder $query) => $query->where('day', '>=', $first))->pluck('day')->all());
    }

    /**
     * @return list<string>
     */
    private function missing(string $tool): array
    {
        $yesterday = CarbonImmutable::yesterday();
        $days = array_map(fn (int $ago): string => $yesterday->subDays($ago)->toDateString(), range(0, 2 * self::DAYS - 1));
        $read = array_diff(self::daysOf($tool), array_slice($days, 0, self::AGAIN));

        return array_slice(array_values(array_diff($days, $read)), 0, self::DAYS_AT_ONCE);
    }

    /**
     * @param  list<array{string|null, string, int}>  $rows  as GivesResults::day() gives them
     */
    private function store(string $tool, string $day, array $rows): void
    {
        $counts = ['' => ['page_view' => 0]];

        foreach ($rows as [$address, $event, $count]) {
            $path = match (true) {
                $address === null => null,
                str_starts_with($address, '/') => Redirect::form((string) preg_replace('/[?#].*$/s', '', $address)),
                preg_match('~^https?://~i', $address) === 1 => Redirect::form((string) parse_url($address, PHP_URL_PATH)),
                // Such as "(other)" and "(not set)" of Google.
                default => null,
            };
            // It still counts for the whole site.
            $path = $path === null || mb_strlen($path) > 255 ? '' : $path;
            $counts[$path][$event] = ($counts[$path][$event] ?? 0) + $count;
        }

        $records = [];

        foreach ($counts as $path => $events) {
            foreach ($events as $event => $count) {
                $records[] = ['tool' => $tool, 'day' => $day, 'path' => (string) $path, 'event' => $event, 'count' => $count];
            }
        }

        DB::transaction(function () use ($tool, $day, $records): void {
            Count::query()->where(['tool' => $tool, 'day' => $day])->delete();

            foreach (array_chunk($records, 1000) as $some) {
                Count::query()->insert($some);
            }
        });
    }

    /**
     * The connected tools with a key for their numbers.
     *
     * @param  list<class-string<Tool>>  $tools
     * @return array<string, array{GivesResults, Integration}> by the name of the integration
     */
    private static function readable(array $tools): array
    {
        $connections = Integration::query()->whereLike('name', 'measurement/%')->whereNotNull('connected_at')->get()->keyBy('name');
        $readable = [];

        foreach ($tools as $class) {
            $tool = app($class);
            $connection = $connections->get($name = 'measurement/'.$class::name());

            if ($tool instanceof GivesResults && $connection?->settings !== null && isset($connection->savedSecrets()['key'])) {
                $readable[$name] = [$tool, $connection];
            }
        }

        return $readable;
    }
}
