<?php

namespace Narvi\Booking\Calendars;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Narvi\Booking\Availability\Clock;
use Narvi\Booking\Availability\Hours;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\ScheduleRow;

/**
 * The calendar of a resource for other places, at an address that only who sells knows. It says when it is taken, and neither by whom nor for what. What is busy in the calendar
 * of another place is not in it: a site would read back its own times, and a time that both only repeat would never be free again.
 */
class CalendarFile extends Controller
{
    /** How far it looks for closing days, and Calendars for what is busy elsewhere: the longest that an offer can be booked before, and the longest stay. */
    public const int DAYS = 1095 + 365;

    public function __invoke(string $resource, string $key): Response
    {
        $resource = BookingResource::query()->find($resource);
        abort_if($resource === null || ! hash_equals(self::key($resource), $key), 404);

        return response(self::text($resource), headers: [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="calendar.ics"',
            'X-Robots-Tag' => 'noindex',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public static function address(BookingResource $resource): string
    {
        // Airbnb takes only one that ends in ".ics".
        return route('booking.file', ['resource' => $resource->id, 'key' => self::key($resource)]);
    }

    /**
     * Nothing stores it, so nobody finds it in a copy of the database.
     */
    private static function key(BookingResource $resource): string
    {
        return substr(hash_hmac('sha256', "booking-calendar|$resource->id|$resource->calendar_salt", (string) config('app.key')), 0, 40);
    }

    /**
     * How the UID of each entry of a resource ends.
     */
    public static function mark(BookingResource $resource): string
    {
        return "@$resource->id.narvi.".parse_url((string) config('app.url'), PHP_URL_HOST);
    }

    private static function text(BookingResource $resource): string
    {
        $isByNight = $resource->stay('2000-01-01', '2000-01-02') !== null;
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Narvi//Bookings//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH'];

        foreach ($isByNight ? self::nights($resource) : self::times($resource) as [$from, $until]) {
            $as = fn (int|string $at): string => is_int($at) ? ':'.gmdate('Ymd\THis\Z', $at) : ';VALUE=DATE:'.str_replace('-', '', $at);
            array_push($lines, 'BEGIN:VEVENT', 'UID:'.substr(hash('sha256', "$from|$until"), 0, 32).self::mark($resource), 'DTSTAMP:'.gmdate('Ymd\THis\Z', now()->getTimestamp()),
                "DTSTART{$as($from)}", "DTEND{$as($until)}", 'SUMMARY:Not available', 'TRANSP:OPAQUE', 'END:VEVENT');
        }

        // No line may be longer than 75 bytes.
        return implode("\r\n", array_map(fn (string $line): string => implode("\r\n ", str_split($line, 74)), [...$lines, 'END:VCALENDAR']))."\r\n";
    }

    /**
     * The nights that nobody can book, each from its date to the first one that is free again.
     *
     * @return list<array{string, string}>
     */
    private static function nights(BookingResource $resource): array
    {
        $zone = $resource->zone();
        $taken = self::taken($resource);
        // A closed date closes its night. One with hours closes none: see Hours.
        $dates = array_fill_keys(self::closed($resource)[0], true);

        foreach ($taken as [$from, $until]) {
            foreach (Clock::dates(Clock::addDays(Clock::date(Clock::at($from), $zone), -2), Clock::date(Clock::at($until), $zone)) as $date) {
                [$begins, $ends] = $resource->stay($date, Clock::addDays($date, 1)) ?? [Clock::at(0), Clock::at(0)];

                if ($begins->getTimestamp() < $until && $ends->getTimestamp() > $from) {
                    $dates[$date] = true;
                }
            }
        }

        ksort($dates);
        $nights = [];

        foreach (array_keys($dates) as $date) {
            $last = array_key_last($nights);

            if ($last !== null && $nights[$last][1] === $date) {
                $nights[$last][1] = Clock::addDays($date, 1);
            } else {
                $nights[] = [$date, Clock::addDays($date, 1)];
            }
        }

        return $nights;
    }

    /**
     * @return list<array{int, int}>
     */
    private static function times(BookingResource $resource): array
    {
        return Hours::joined([...self::taken($resource), ...self::closed($resource)[1]]);
    }

    /**
     * When bookings and holds leave no place. A resource with many places is not busy while some are left, but for one that only one session can have.
     *
     * @return list<array{int, int}>
     */
    private static function taken(BookingResource $resource): array
    {
        $changes = [];

        foreach ($resource->occupancies()->live()->whereNotNull('booking_id')->get() as $place) {
            foreach ([[$place->from_at, $place->units], [$place->until_at, -$place->units]] as [$at, $units]) {
                $changes[$at->getTimestamp()] = ($changes[$at->getTimestamp()] ?? 0) + $units;
            }
        }

        ksort($changes);
        $full = $resource->shares === 'same' ? 1 : $resource->capacity;
        $units = 0;
        $since = null;
        $taken = [];

        foreach ($changes as $at => $change) {
            $units += $change;

            if ($units >= $full) {
                $since ??= $at;
            } elseif ($since !== null) {
                $taken[] = [$since, $at];
                $since = null;
            }
        }

        return $taken;
    }

    /**
     * The closing days of the site and of the resource, as the calendar of the panel shows them.
     *
     * @return array{list<string>, list<array{int, int}>} the dates that are closed all day, and all as instants
     */
    private static function closed(BookingResource $resource): array
    {
        $rows = ScheduleRow::query()->where('kind', 'closed')->whereNull('offer_id')->where(fn ($query) => $query->whereNull('resource_id')->orWhere('resource_id', $resource->id))->get();
        $zone = $resource->zone();
        $today = Clock::date(CarbonImmutable::now(), $zone);
        $dates = [];
        $times = [];

        $since = Clock::addDays($today, -1);
        // One that is going on begins where it began. From yesterday on it would be another one each day for who reads it.
        $begins = $rows->mapWithKeys(fn (ScheduleRow $row): array => [$row->id => $row->from_date !== null && blank($row->weekdays) && $row->isOn($since) ? max($row->from_date, Clock::addDays($today, -self::DAYS)) : $since]);

        foreach ($rows->isEmpty() ? [] : Clock::dates((string) $begins->min(), Clock::addDays($today, self::DAYS)) as $date) {
            foreach ($rows as $row) {
                if ($date < $begins[$row->id] || ! $row->isOn($date)) {
                    continue;
                }

                if ($row->opens === null) {
                    $dates[] = $date;
                }

                $ends = $row->opens !== null && $row->closes > $row->opens ? $date : Clock::addDays($date, 1);
                $times[] = [Clock::opening($date, $row->opens ?? '00:00', $zone)->getTimestamp(), ($row->opens === null ? Clock::opening($ends, '00:00', $zone) : Clock::closing($ends, (string) $row->closes, $zone))->getTimestamp()];
            }
        }

        return [$dates, $times];
    }
}
