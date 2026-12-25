<?php

namespace Narvi\Booking\Availability;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Narvi\Booking\Bookings;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\Party;
use Narvi\Booking\Refused;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\Occupancy;

/**
 * What can be booked and what is free. The people are those who take a place: see Party. It only reads: what it says is true for a moment, and a promise only in Reservations, which locks the resources before it asks.
 */
final class Availability
{
    /** How many free starts around one that is not free. */
    private const int NEAR = 6;

    /**
     * What begins from one instant until before another, for a party. Also what is full: see Start::isFree(). Nothing when the offer takes no such party.
     *
     * @param  BookingResource|null  $resource  the one that the visitor chose, null for any
     * @param  Booking|null  $without  one whose own place counts as free
     * @param  int|null  $minutes  the length of one slot for one that is being moved, null for that of the offer
     * @return list<Start>
     */
    public static function starts(Offer $offer, CarbonImmutable $from, CarbonImmutable $until, int $people, int $units, ?BookingResource $resource = null, ?Booking $without = null, ?int $minutes = null): array
    {
        $resources = self::resources($offer, $people, $resource);

        if (self::refusal($offer, $people, $units) !== null || $resources->isEmpty()) {
            return [];
        }

        $offered = array_filter(new Hours($offer, $resources, $minutes)->starts($from->utc(), $until->utc(), $units), fn (array $one): bool => self::timing($offer, $one[0]) === null);

        return self::fill($offer, array_values($offered), $people, $without);
    }

    /**
     * One start for which there is room, or why not.
     *
     * @param  CarbonImmutable|string  $when  the instant for a slot, the local date of arrival for nights
     * @param  bool  $isBeyond  a person goes beyond the hours and the limits of the offer. Nobody goes beyond the capacity
     * @param  Collection<int, BookingResource>|null  $among  those of resources() that are locked
     * @param  int|null  $minutes  as for starts()
     *
     * @throws Refused
     */
    public static function find(Offer $offer, CarbonImmutable|string $when, int $people, int $units, ?BookingResource $resource = null, ?Booking $without = null, bool $isBeyond = false, ?Collection $among = null, ?int $minutes = null): Start
    {
        if ($people < 1 || $units < 1) {
            throw new Refused($people < 1 ? 'people' : 'units');
        }

        if (is_string($when) !== $offer->isByNight()) {
            throw new Refused('closed');
        }

        $start = Start::of($offer, $when, $units, minutes: $minutes);
        $refusal = $isBeyond ? null : self::refusal($offer, $people, $units) ?? self::timing($offer, $start);

        if ($refusal !== null) {
            throw new Refused($refusal);
        }

        $resources = $among ?? self::resources($offer, $people, $resource, $isBeyond);

        if ($resources->isEmpty()) {
            throw new Refused($resource?->fits($people) === true ? 'resource' : 'people');
        }

        if (! $isBeyond) {
            $resources = self::openAt($offer, $resources, $start);
        }

        if ($resources->isEmpty()) {
            throw new Refused('closed');
        }

        [$found] = self::fill($offer, [[$start, $resources]], $people, $without);

        return $found->isFree() ? $found : throw new Refused('full', $found->left);
    }

    /**
     * Those of the resources for which a start is offered by the hours, whatever is taken.
     *
     * @param  Collection<int, BookingResource>  $resources
     * @return Collection<int, BookingResource>
     */
    public static function openAt(Offer $offer, Collection $resources, Start $start): Collection
    {
        return new Hours($offer, $resources, $start->unitMinutes())->starts($start->startsAt, $start->startsAt->addSecond(), $start->units)[0][1] ?? new Collection;
    }

    /**
     * What is free around a start that is not, the earliest first.
     *
     * @return list<Start>
     */
    public static function near(Offer $offer, CarbonImmutable|string $when, int $people, int $units, ?BookingResource $resource = null): array
    {
        if (is_string($when) !== $offer->isByNight()) {
            return [];
        }

        $start = Start::of($offer, $when, $units);
        $days = $offer->isByNight() ? 7 : 1;
        $free = array_filter(self::starts($offer, $start->startsAt->subDays($days), $start->startsAt->addDays($days)->addSecond(), $people, $units, $resource), fn (Start $one): bool => $one->isFree());
        $away = fn (Start $one): int => abs($one->startsAt->getTimestamp() - $start->startsAt->getTimestamp());
        usort($free, fn (Start $a, Start $b): int => $away($a) <=> $away($b));
        $near = array_slice($free, 0, self::NEAR);
        usort($near, fn (Start $a, Start $b): int => $a->startsAt <=> $b->startsAt);

        return $near;
    }

    /**
     * The resource that a party gets at a start of find() and what it costs there: the lowest price when the visitor could choose and did not, or else the first of the start.
     *
     * @param  int|Party  $people  a number when nobody is counted apart
     * @param  string|null  $currency  that of the settings, for whoever asks for many starts and read it
     * @return array{BookingResource, Quote}
     *
     * @throws Refused when the price list has no row for it
     */
    public static function choose(Offer $offer, Start $start, int|Party $people, ?string $currency = null): array
    {
        $found = [];
        $currency ??= Bookings::settings()['currency'];

        foreach ($start->resources as $resource) {
            if (($quote = Quote::of($offer, $resource, $start, $people, $currency)) !== null) {
                $found[] = [$resource, $quote];
            }
        }

        if ($offer->chooses_resource) {
            usort($found, fn (array $a, array $b): int => $a[1]->total <=> $b[1]->total);
        }

        return $found[0] ?? throw new Refused('price');
    }

    /**
     * The resources that can serve a party.
     *
     * @param  bool  $isBeyond  with a chosen one: also when the party is not of its size
     * @return Collection<int, BookingResource>
     */
    public static function resources(Offer $offer, int $people, ?BookingResource $resource = null, bool $isBeyond = false): Collection
    {
        return $offer->resources()->where('is_active', true)->when($resource, fn ($query) => $query->whereKey($resource?->id))->get()
            ->filter(fn (BookingResource $one): bool => $one->fits($people) || ($isBeyond && $resource !== null))->values();
    }

    /**
     * Whether a resource has room for a party, by the rows of taken().
     *
     * @param  list<array{int, int, int, string}>  $taken
     */
    public static function room(Offer $offer, BookingResource $resource, Start $start, array $taken): int
    {
        return self::roomBetween($offer, $resource, self::between($offer, $start), $taken);
    }

    /**
     * From when to when a start takes its resource, and its session, as taken() writes them. Read it once for all the resources of a start: a month of quarters of an hour with
     * fifty tables asks for their room sixty thousand times.
     *
     * @return array{int, int, string}
     */
    private static function between(Offer $offer, Start $start): array
    {
        [$from, $until] = $start->taken($offer);

        return [$from->getTimestamp(), $until->getTimestamp(), self::session($offer->id, $start->startsAt->getTimestamp())];
    }

    /**
     * @param  array{int, int, string}  $between
     * @param  list<array{int, int, int, string}>  $taken
     */
    private static function roomBetween(Offer $offer, BookingResource $resource, array $between, array $taken): int
    {
        [$from, $until, $session] = $between;
        $overlapping = array_values(array_filter($taken, fn (array $row): bool => $row[0] < $until && $row[1] > $from));

        return match (true) {
            $overlapping === [] => $resource->capacity,
            $offer->takes === 'all', $resource->shares === 'same' && array_any($overlapping, fn (array $row): bool => $row[3] !== $session),
            // Before peak(), which looks at each row for each row: another calendar can take it thousands of times.
            array_any($overlapping, fn (array $row): bool => $row[2] >= $resource->capacity) => 0,
            default => max(0, $resource->capacity - self::peak($overlapping, $from, $until)),
        };
    }

    /**
     * What takes these resources in a period, now: a hold that is over takes nothing. Read it after the resources are locked, in a statement of its own, and never above "read
     * committed": only then it sees what the one before wrote.
     *
     * @param  list<int>  $resources
     * @return array<int, list<array{int, int, int, string}>> from, until, units and session, by resource
     */
    public static function taken(array $resources, CarbonImmutable $from, CarbonImmutable $until, ?int $without = null): array
    {
        $found = [];
        $rows = Occupancy::query()->toBase()->whereIn('resource_id', $resources)->where('from_at', '<', $until)->where('until_at', '>', $from)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->when($without, fn ($query) => $query->where(fn ($query) => $query->whereNull('booking_id')->orWhere('booking_id', '!=', $without)))
            ->get(['resource_id', 'offer_id', 'starts_at', 'from_at', 'until_at', 'units']);

        foreach ($rows as $row) {
            $at = fn (string $time): int => (int) strtotime("$time UTC");
            $found[(int) $row->resource_id][] = [$at($row->from_at), $at($row->until_at), (int) $row->units, self::session($row->offer_id, $at($row->starts_at))];
        }

        return $found;
    }

    /**
     * The bookings of a resource that are more than it has room for from now on, such as after its capacity was lowered. What another calendar takes too is for Clashes.
     *
     * @return list<int> their ids
     */
    public static function tooMany(BookingResource $resource): array
    {
        $rows = Occupancy::query()->toBase()->where('resource_id', $resource->id)->whereNotNull('booking_id')->where('until_at', '>', now())
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->orderBy('from_at')->get(['booking_id', 'from_at', 'until_at', 'units']);
        $taken = array_values($rows->map(fn (object $row): array => [(int) strtotime("$row->from_at UTC"), (int) strtotime("$row->until_at UTC"), (int) $row->units])->all());

        return array_values($rows->filter(function (object $row, int $index) use ($taken, $resource): bool {
            [$from, $until] = $taken[$index];
            $near = array_values(array_filter($taken, fn (array $other): bool => $other[0] < $until && $other[1] > $from));

            return self::peak($near, $from, $until) > $resource->capacity;
        })->map(fn (object $row): int => (int) $row->booking_id)->all());
    }

    /**
     * The most units that are taken at any moment of a period. Not their sum: who leaves at eight and who comes at eight take one seat.
     *
     * @param  list<array{0: int, 1: int, 2: int, 3?: string}>  $taken  from, until, units
     */
    public static function peak(array $taken, int $from, int $until): int
    {
        $peak = 0;

        // It can only rise where something begins.
        foreach ([$from, ...array_column($taken, 0)] as $at) {
            if ($at >= $from && $at < $until) {
                $peak = max($peak, array_sum(array_map(fn (array $row): int => $row[0] <= $at && $row[1] > $at ? $row[2] : 0, $taken)));
            }
        }

        return $peak;
    }

    /**
     * @param  list<array{Start, Collection<int, BookingResource>}>  $offered
     * @return list<Start>
     */
    private static function fill(Offer $offer, array $offered, int $people, ?Booking $without): array
    {
        if ($offered === []) {
            return [];
        }

        $periods = array_map(fn (array $one): array => $one[0]->taken($offer), $offered);
        $ids = array_values(array_unique(array_merge(...array_map(fn (array $one): array => $one[1]->modelKeys(), $offered))));
        $taken = self::taken($ids, min(array_column($periods, 0)), max(array_column($periods, 1)), $without?->id);

        $needs = [];
        $sizes = [];

        foreach ($offered as [, $resources]) {
            foreach ($resources->all() as $resource) {
                $needs[$resource->id] ??= $offer->takesOf($resource, $people);
                $sizes[$resource->id] ??= $resource->max_people ?? PHP_INT_MAX;
            }
        }

        // Plain loops, for the reason of between().
        return array_map(function (array $one) use ($offer, $needs, $sizes, $taken): Start {
            [$start, $resources] = $one;
            $between = self::between($offer, $start);
            [$found, $order, $left] = [[], [], 0];

            foreach ($resources->all() as $resource) {
                $id = $resource->id;
                $room = self::roomBetween($offer, $resource, $between, $taken[$id] ?? []);
                $left = max($left, $room);

                if ($room >= $needs[$id]) {
                    $found[$id] = $resource;
                    $order[$id] = $sizes[$id];
                }
            }

            // The smallest that fits, so that a couple leaves the large table to others. In the order of the offer otherwise, which is that of the collection.
            asort($order);

            return $start->with(array_map(fn (int $id): BookingResource => $found[$id], array_keys($order)), $left);
        }, $offered);
    }

    /**
     * @return value-of<Refused::REASONS>|null
     */
    private static function refusal(Offer $offer, int $people, int $units): ?string
    {
        return match (true) {
            $people < $offer->min_people || $people > $offer->max_people => 'people',
            $units < $offer->min_units || $units > $offer->max_units => 'units',
            default => null,
        };
    }

    /**
     * @return value-of<Refused::REASONS>|null
     */
    private static function timing(Offer $offer, Start $start): ?string
    {
        $now = CarbonImmutable::now('UTC');

        return match (true) {
            $start->startsAt <= $now || $start->startsAt < $now->addMinutes($offer->lead_minutes) => 'late',
            $start->firstDate > Clock::addDays(Clock::date($now, $start->timezone), $offer->horizon_days) => 'early',
            default => null,
        };
    }

    private static function session(int|string|null $offer, int $startsAt): string
    {
        return "$offer|$startsAt";
    }
}
