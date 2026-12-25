<?php

namespace Narvi\Booking\Availability;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\ScheduleRow;

/**
 * When an offer can be booked, by the schedule of the site, its own and that of each BookingResource, whatever is taken. For each of the three:
 *
 * 1. A "closed" row that matches a date closes it, or only its hours. It always wins, also over the night of the day before.
 * 2. Else the exceptions that match the date count, when there are any, and else the regular rows.
 * 3. Without any regular row every date is open that no exception matches.
 *
 * The hours of a date can end on the next one. A slot lies whole in the hours of all three, and its buffers may lie outside.
 */
final readonly class Hours
{
    /** @var Collection<int, ScheduleRow> */
    private Collection $rows;

    private string $zone;

    private int $minutes;

    /**
     * @param  Collection<int, BookingResource>  $resources
     * @param  int|null  $minutes  the length of one slot, null for that of the offer
     */
    public function __construct(private Offer $offer, private Collection $resources, ?int $minutes = null)
    {
        $this->minutes = $minutes ?? (int) $offer->unit_minutes;
        $this->zone = $offer->zone();
        $this->rows = ScheduleRow::query()->where(fn ($query) => $query->whereNull('offer_id')->whereNull('resource_id'))
            ->orWhere('offer_id', $offer->id)->orWhereIn('resource_id', $resources->modelKeys())->orderBy('id')->get();
    }

    /**
     * What begins from one instant until before another, with the resources that are open for it.
     *
     * @return list<array{Start, Collection<int, BookingResource>}>
     */
    public function starts(CarbonImmutable $from, CarbonImmutable $until, int $units): array
    {
        return $this->offer->isByNight() ? $this->arrivals($from, $until, $units) : $this->slots($from, $until, $units);
    }

    /**
     * @return list<array{Start, Collection<int, BookingResource>}>
     */
    private function arrivals(CarbonImmutable $from, CarbonImmutable $until, int $units): array
    {
        $found = [];

        foreach (Clock::dates(Clock::date($from, $this->zone), Clock::date($until, $this->zone)) as $date) {
            $start = Start::of($this->offer, $date, $units, $this->zone);

            if ($start->startsAt < $from || $start->startsAt >= $until) {
                continue;
            }

            // The day of departure is no night.
            $nights = Clock::dates($date, Clock::addDays($start->lastDate, -1));
            $isOpen = fn (Collection $rows): bool => array_all($nights, fn (string $night): bool => self::isNightOpen($rows, $night));

            if ($isOpen($this->ofSite()) && $isOpen($this->ofOffer())) {
                $open = $this->resources->filter(fn (BookingResource $resource): bool => $isOpen($this->ofResource($resource)));

                if ($open->isNotEmpty()) {
                    $found[] = [$start, $open];
                }
            }
        }

        return $found;
    }

    /**
     * @param  Collection<int, ScheduleRow>  $rows  of one owner
     */
    private static function isNightOpen(Collection $rows, string $date): bool
    {
        // One with hours closes a part of the day, and no night.
        return ! $rows->contains(fn (ScheduleRow $row): bool => $row->kind === 'closed' && $row->opens === null && $row->isOn($date)) && self::on($rows, $date)?->isEmpty() !== true;
    }

    /**
     * @return list<array{Start, Collection<int, BookingResource>}>
     */
    private function slots(CarbonImmutable $from, CarbonImmutable $until, int $units): array
    {
        $length = $units * $this->minutes;
        // By the clock for whole days only, because that takes longer and a month can have thousands of slots.
        $end = $this->minutes === Start::DAY
            ? fn (int $at): int => Start::of($this->offer, Clock::at($at), $units, $this->zone, $this->minutes)->endsAt->getTimestamp()
            : fn (int $at): int => $at + $length * 60;
        // A night that began on the day before, and a slot that ends on the day after.
        $dates = Clock::dates(Clock::addDays(Clock::date($from, $this->zone), -1), Clock::date($until->addMinutes($length), $this->zone));
        $ofAll = [$this->open($this->ofSite(), $dates), $this->open($this->ofOffer(), $dates, $end)];
        $open = [];

        foreach ($this->resources as $resource) {
            $hours = [...$ofAll, $this->open($this->ofResource($resource), $dates)];

            foreach ($this->candidates($resource, $dates) as $at) {
                if ($at >= $from->getTimestamp() && $at < $until->getTimestamp() && array_all($hours, fn (array $open): bool => self::holds($open, $at, $end($at)))) {
                    $open[$at][$resource->id] = true;
                }
            }
        }

        ksort($open);

        return array_map(
            fn (int $at, array $ids): array => [Start::of($this->offer, Clock::at($at), $units, $this->zone, $this->minutes), $this->resources->filter(fn (BookingResource $resource): bool => isset($ids[$resource->id]))],
            array_keys($open), $open,
        );
    }

    /**
     * The instants at which a slot may begin: those of the offer, or those of the resource when the offer has no hours of its own.
     *
     * @param  list<string>  $dates
     * @return list<int>
     */
    private function candidates(BookingResource $resource, array $dates): array
    {
        $found = [];

        foreach ($dates as $date) {
            $rows = self::on($this->ofOffer(), $date) ?? self::on($this->ofResource($resource), $date)?->where('kind', 'hours');

            if ($rows === null) {
                $found[] = $this->grid($this->day($date), null);

                continue;
            }

            foreach ($rows as $row) {
                $found[] = match ($row->kind) {
                    // At a time that is skipped there is no session, and at one that comes twice there is one.
                    'start' => array_map(fn (CarbonImmutable $at): int => $at->getTimestamp(), array_slice(Clock::instants($date, (string) $row->opens, $this->zone), 0, 1)),
                    default => $this->grid($this->window($row, $date), $row->every_minutes),
                };
            }
        }

        return array_values(array_unique(array_merge(...$found)));
    }

    /**
     * @param  array{int, int}  $window
     * @return list<int>
     */
    private function grid(array $window, ?int $minutes): array
    {
        [$from, $until] = $window;
        $minutes ??= (int) $this->offer->unit_minutes;
        $starts = [];

        // No hours are longer than a day, also when that has 25 of them.
        if ($minutes === Start::DAY) {
            return $from < $until ? [$from] : [];
        }

        // In real minutes from the opening, so a local time can be missing or come twice.
        for ($at = $from; $at < $until; $at += 60 * max(1, $minutes)) {
            $starts[] = $at;
        }

        return $starts;
    }

    /**
     * When one owner is open on some dates, as periods that neither touch nor overlap.
     *
     * @param  Collection<int, ScheduleRow>  $rows  of one owner
     * @param  list<string>  $dates
     * @param  (Closure(int): int)|null  $end  when what begins at an instant ends, for the sessions
     * @return list<array{int, int}>
     */
    private function open(Collection $rows, array $dates, ?Closure $end = null): array
    {
        $open = [];
        $closed = [];

        foreach ($dates as $date) {
            foreach (self::on($rows, $date) ?? [null] as $row) {
                if ($row?->kind === 'start') {
                    $at = (Clock::instants($date, (string) $row->opens, $this->zone)[0] ?? null)?->getTimestamp();
                    $open[] = $at === null || $end === null ? null : [$at, $end($at)];
                } else {
                    $open[] = $row === null ? $this->day($date) : $this->window($row, $date);
                }
            }

            foreach ($rows as $row) {
                if ($row->kind === 'closed' && $row->isOn($date)) {
                    $closed[] = $row->opens === null ? $this->day($date) : $this->window($row, $date);
                }
            }
        }

        return self::without(self::joined(array_values(array_filter($open))), $closed);
    }

    /**
     * The rows that say when an owner is open on a date. Null when none limits it, and none at all when it is not open.
     *
     * @param  Collection<int, ScheduleRow>  $rows
     * @return Collection<int, ScheduleRow>|null
     */
    private static function on(Collection $rows, string $date): ?Collection
    {
        $times = $rows->where('kind', '!=', 'closed');
        $exceptions = $times->filter(fn (ScheduleRow $row): bool => $row->is_exception && $row->isOn($date));

        if ($exceptions->isNotEmpty()) {
            return $exceptions;
        }

        $regular = $times->where('is_exception', false);

        return $regular->isEmpty() ? null : $regular->filter(fn (ScheduleRow $row): bool => $row->isOn($date));
    }

    /**
     * @return array{int, int}
     */
    private function day(string $date): array
    {
        return [Clock::opening($date, '00:00', $this->zone)->getTimestamp(), Clock::opening(Clock::addDays($date, 1), '00:00', $this->zone)->getTimestamp()];
    }

    /**
     * @return array{int, int}
     */
    private function window(ScheduleRow $row, string $date): array
    {
        $ends = $row->closes > $row->opens ? $date : Clock::addDays($date, 1);

        return [Clock::opening($date, (string) $row->opens, $this->zone)->getTimestamp(), Clock::closing($ends, (string) $row->closes, $this->zone)->getTimestamp()];
    }

    /**
     * @param  list<array{int, int}>  $periods
     * @param  bool  $alsoTouching  also one that begins when the last one ends
     * @return list<array{int, int}>
     */
    public static function joined(array $periods, bool $alsoTouching = true): array
    {
        sort($periods);
        $joined = [];

        foreach ($periods as [$from, $until]) {
            $last = array_key_last($joined);

            if ($last !== null && ($from < $joined[$last][1] || ($alsoTouching && $from === $joined[$last][1]))) {
                $joined[$last][1] = max($joined[$last][1], $until);
            } elseif ($from < $until) {
                $joined[] = [$from, $until];
            }
        }

        return $joined;
    }

    /**
     * @param  list<array{int, int}>  $periods
     * @param  list<array{int, int}>  $closed
     * @return list<array{int, int}>
     */
    private static function without(array $periods, array $closed): array
    {
        foreach ($closed as [$from, $until]) {
            if ($from >= $until) {
                continue;
            }

            $left = [];

            foreach ($periods as [$opens, $closes]) {
                if ($opens < min($closes, $from)) {
                    $left[] = [$opens, min($closes, $from)];
                }

                if (max($opens, $until) < $closes) {
                    $left[] = [max($opens, $until), $closes];
                }
            }

            $periods = $left;
        }

        return $periods;
    }

    /**
     * @param  list<array{int, int}>  $periods
     */
    public static function holds(array $periods, int $from, int $until): bool
    {
        return array_any($periods, fn (array $period): bool => $period[0] <= $from && $period[1] >= $until);
    }

    /**
     * @return Collection<int, ScheduleRow>
     */
    private function ofSite(): Collection
    {
        return $this->rows->whereNull('offer_id')->whereNull('resource_id');
    }

    /**
     * @return Collection<int, ScheduleRow>
     */
    private function ofOffer(): Collection
    {
        return $this->rows->where('offer_id', $this->offer->id);
    }

    /**
     * @return Collection<int, ScheduleRow>
     */
    private function ofResource(BookingResource $resource): Collection
    {
        // A session is of an offer.
        return $this->rows->where('resource_id', $resource->id)->where('kind', '!=', 'start');
    }
}
