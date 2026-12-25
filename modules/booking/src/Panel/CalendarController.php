<?php

namespace Narvi\Booking\Panel;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Booking\Availability\Clock;
use Narvi\Booking\Bookings;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\ScheduleRow;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\Occupancy;

/**
 * What is taken, by resource: a month or a week in days, and a day in hours.
 */
class CalendarController extends Controller
{
    private const array VIEWS = ['month', 'week', 'day'];

    public function __invoke(Request $request): Response
    {
        $zone = Bookings::settings()['timezone'];
        $today = Clock::date(CarbonImmutable::now(), $zone);
        $offers = Offer::query()->get(['id', 'unit']);
        $view = $request->query('view');
        // Nights are looked at by the month, and tables and appointments by the day.
        $view = in_array($view, self::VIEWS, true) ? $view : ($offers->contains(fn (Offer $offer): bool => $offer->isByNight()) ? 'month' : 'day');
        $asked = $request->query('date');
        $date = is_string($asked) && preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/D', $asked, $part) === 1 && checkdate((int) $part[2], (int) $part[3], (int) $part[1]) ? $asked : $today;
        $day = CarbonImmutable::parse($date, 'UTC');
        [$from, $until, $before, $after] = array_map(fn (CarbonImmutable $day): string => $day->format('Y-m-d'), match ($view) {
            'month' => [$day->startOfMonth(), $day->endOfMonth(), $day->startOfMonth()->subMonth(), $day->startOfMonth()->addMonth()],
            'week' => [$day->startOfWeek(), $day->endOfWeek(), $day->subWeek(), $day->addWeek()],
            default => [$day, $day, $day->subDay(), $day->addDay()],
        });
        $rows = ScheduleRow::query()->get();
        $on = fn (string $from, string $until, ?int $before = null): Collection => Booking::query()->with(['payments', 'occupancies'])->onDates($from, $until)
            // A hold that is over takes nothing, also before the schedule tidies up.
            ->whereHas('occupancies', fn (Builder $places) => $places->where(fn (Builder $places) => $places->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->when($before, fn (Builder $places) => $places->where('from_at', '<', Clock::at((int) $before))))
            ->orderBy('starts_at')->orderBy('id')->get();
        $bookings = $on($from, $until);
        $hours = $view === 'day' ? self::hours($date, $zone, $rows->where('kind', '!=', 'closed')->filter(fn (ScheduleRow $row): bool => $row->opens !== null && $row->isOn($date)), $bookings) : [];

        // An evening that goes on after midnight: who comes then is of the next date.
        if ($hours !== [] && array_last($hours)['at'] > Clock::opening($after, '00:00', $zone)->getTimestamp()) {
            $bookings = $bookings->concat($on($after, $after, array_last($hours)['at']))->unique('id')->values();
        }

        $resources = BookingResource::query()->orderBy('position')->orderBy('id')->get()
            ->filter(fn (BookingResource $resource): bool => $resource->is_active || $bookings->contains(fn (Booking $booking): bool => $booking->occupancies->contains('resource_id', $resource->id)))->values();
        $closed = $rows->where('kind', 'closed')->whereNull('opens')->whereNull('offer_id');
        $dates = Clock::dates($from, $until);

        return Inertia::render('modules/booking/calendar', [
            'view' => $view,
            'date' => $date,
            'today' => $today,
            'before' => $before,
            'after' => $after,
            'dates' => $dates,
            'resources' => $resources->map(fn (BookingResource $resource): array => [
                ...$resource->only(['id', 'name', 'capacity', 'is_active']),
                'closed' => array_values(array_filter($dates, fn (string $date): bool => $closed->contains(fn (ScheduleRow $row): bool => in_array($row->resource_id, [null, $resource->id], true) && $row->isOn($date)))),
            ]),
            'bookings' => $bookings->map(fn (Booking $booking): array => [
                ...BookingsController::row($booking),
                'from' => $booking->starts_at->getTimestamp(),
                'until' => $booking->ends_at->getTimestamp(),
                'places' => $booking->occupancies->map(fn (Occupancy $place): array => ['resource' => $place->resource_id, 'units' => $place->units, 'from' => $place->from_at->getTimestamp(), 'until' => $place->until_at->getTimestamp()]),
            ]),
            // Busy in the calendar of another place.
            'elsewhere' => Occupancy::elsewhere(Clock::opening($from, '00:00', $zone), $hours === [] ? Clock::opening(Clock::addDays($until, 1), '00:00', $zone) : Clock::at(array_last($hours)['at']))
                ->map(fn (Occupancy $place): array => self::elsewhere($place))
                // As with a booking, the day of departure is not theirs.
                ->filter(fn (array $one): bool => $one['last_date'] > $from)->values(),
            'hours' => $hours,
            'hasOffers' => Offer::query()->public()->exists(),
        ]);
    }

    /**
     * @return array<string, mixed> "last_date" is the first one that is free again
     */
    private static function elsewhere(Occupancy $place): array
    {
        $zone = $place->resource->zone();
        $first = Clock::date($place->from_at, $zone);
        // The day of departure is no night.
        $last = $place->resource->stay($first, Clock::addDays($first, 1)) === null ? Clock::addDays(Clock::date($place->until_at->subSecond(), $zone), 1) : Clock::date($place->until_at, $zone);

        return [
            'id' => "elsewhere-$place->id",
            'elsewhere' => true,
            'unit' => $last > Clock::addDays($first, 1) || $place->from_at->diffInHours($place->until_at) >= 18 ? 'night' : 'slot',
            'name' => $place->calendar?->name,
            'first_date' => $first,
            'last_date' => max($last, Clock::addDays($first, 1)),
            'starts' => Clock::label($place->from_at, $zone),
            'ends' => Clock::label($place->until_at, $zone),
            'from' => $place->from_at->getTimestamp(),
            'until' => $place->until_at->getTimestamp(),
            'places' => [['resource' => $place->resource_id, 'units' => $place->units, 'from' => $place->from_at->getTimestamp(), 'until' => $place->until_at->getTimestamp()]],
            'url' => route('booking.resources.edit', $place->resource_id, absolute: false).'#calendars',
        ];
    }

    /**
     * The full hours that a day shows: when something is open or taken, and else those of an office. In real hours, so on the day on which the clocks change one is missing or
     * comes twice.
     *
     * @param  Collection<int, ScheduleRow>  $rows
     * @param  Collection<int, Booking>  $bookings
     * @return non-empty-list<array{at: int, label: string, date: string}> the last one is the end, and those after midnight are of the next date
     */
    private static function hours(string $date, string $zone, Collection $rows, Collection $bookings): array
    {
        $day = [Clock::opening($date, '00:00', $zone)->getTimestamp(), Clock::opening(Clock::addDays($date, 1), '00:00', $zone)->getTimestamp()];
        $slots = $bookings->where('unit', 'slot')->filter(fn (Booking $booking): bool => $booking->starts_at->getTimestamp() < $day[1] && $booking->ends_at->getTimestamp() > $day[0]);
        $from = [];
        $until = [];

        foreach ($rows as $row) {
            $opens = Clock::opening($date, (string) $row->opens, $zone)->getTimestamp();
            $from[] = $opens;
            // How long a session takes its offer knows. An hour is enough to see it.
            $until[] = $row->closes === null ? $opens + 3600 : Clock::closing($row->closes > $row->opens ? $date : Clock::addDays($date, 1), $row->closes, $zone)->getTimestamp();
        }

        foreach ($slots as $booking) {
            // One that began yesterday is seen from midnight on.
            $from[] = max($day[0], $booking->starts_at->getTimestamp());
            $until[] = $booking->ends_at->getTimestamp();
        }

        $first = $from === [] ? Clock::opening($date, '08:00', $zone)->getTimestamp() : min($from);
        $last = $until === [] ? Clock::closing($date, '20:00', $zone)->getTimestamp() : max($until);
        $hours = [];

        for ($at = $first - (int) Clock::at($first)->setTimezone($zone)->format('i') * 60; ; $at += 3600) {
            $hours[] = ['at' => $at, 'label' => Clock::label(Clock::at($at), $zone), 'date' => Clock::date(Clock::at($at), $zone)];

            if ($at >= $last) {
                return $hours;
            }
        }
    }
}
