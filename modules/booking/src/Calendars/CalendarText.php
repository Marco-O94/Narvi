<?php

namespace Narvi\Booking\Calendars;

use App\FetchRefused;
use Carbon\CarbonImmutable;
use DateTimeZone;
use IntlTimeZone;
use Narvi\Booking\Availability\Clock;

/**
 * Reads when a file of iCalendar (RFC 5545) is busy, and nothing else of it: no title, name or note. It is strict. An entry that it does not understand is counted and never
 * guessed, and a file that is broken or cut off is refused as a whole.
 *
 * @phpstan-type Property array{value: string, params: array<string, string>}
 * @phpstan-type Event array<string, list<Property>>
 * @phpstan-type Moment array{date: string, time: string|null, zone: string}
 */
final class CalendarText
{
    /** "repeats": by a rule that expand() does not know. "zone": a time zone without a known name. "broken": a time or a length that is missing or wrong, or busy times that are no events. */
    public const array UNREAD = ['repeats', 'zone', 'broken'];

    private const array READ = ['UID', 'DTSTART', 'DTEND', 'DURATION', 'RRULE', 'RDATE', 'EXRULE', 'EXDATE', 'RECURRENCE-ID', 'STATUS', 'TRANSP', 'SEQUENCE'];

    private const array DAYS = ['MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6, 'SU' => 7];

    /** The dates that all rules of a file may look at together, so that no file keeps the server busy. */
    private const int DATES = 300_000;

    /** The longest rule that is read. Those that calendars write are far shorter. */
    private const int RULE = 500;

    /** The events of a file, and the lines of them that are kept, about 1 KB of memory each: a server may give a process no more than 128 MB. */
    private const int EVENTS = 10_000;

    private const int LINES = 40_000;

    private int $looked = 0;

    /** @var array<value-of<self::UNREAD>, int> */
    private array $unread = [];

    /**
     * @param  string  $zone  of the place, for a time without a zone
     * @param  string  $own  how the UID of our own entries ends, which are left out: some sites give back what they read
     * @param  CarbonImmutable  $from  what ended before does not count, and neither does what begins after the other one
     * @param  int  $most  how many busy times it can have
     */
    private function __construct(private readonly string $zone, private readonly string $own, private readonly CarbonImmutable $from, private readonly CarbonImmutable $until, private readonly int $most) {}

    /**
     * @throws FetchRefused when it is no calendar, or one with too much in it
     */
    public static function read(string $text, string $zone, string $own, CarbonImmutable $from, CarbonImmutable $until, int $most): Busy
    {
        return new self($zone, $own, $from, $until, $most)->busy(self::events($text));
    }

    /**
     * @param  list<Event>  $events
     */
    private function busy(array $events): Busy
    {
        $byUid = [];

        foreach ($events as $index => $event) {
            // One without a UID, which each must have, is like no other.
            $byUid[self::value($event, 'UID') ?? "\0$index"][] = $event;
        }

        $days = [];
        $times = [];

        foreach ($byUid as $uid => $same) {
            if (str_ends_with((string) $uid, $this->own)) {
                continue;
            }

            foreach ($this->ofUid($same) as $key => [$from, $until]) {
                if (is_string($from)) {
                    $days[$key] = [$from, (string) $until];
                } else {
                    $times[$key] = [$from, (int) $until];
                }
            }

            $this->refuseMore(count($days) + count($times));
        }

        return new Busy(array_values($days), array_values($times), $this->unread);
    }

    /**
     * When the versions of one event and the changes to its single times are busy.
     *
     * @param  list<Event>  $events
     * @return array<string, array{int|string, int|string}> by what they are
     */
    private function ofUid(array $events): array
    {
        $changed = [];
        $isUnsure = false;
        $newest = [];

        foreach ($events as $event) {
            $id = $event['RECURRENCE-ID'][0]['value'] ?? '';
            $newest[$id] = max($newest[$id] ?? 0, (int) self::value($event, 'SEQUENCE'));

            if ($id !== '') {
                try {
                    // From this one on, all the later ones too.
                    isset($event['RECURRENCE-ID'][0]['params']['RANGE']) && throw new Unread('repeats');
                    $changed[self::keyOf($this->moment($event['RECURRENCE-ID'][0]))] = true;
                } catch (Unread) {
                    $isUnsure = true;
                }
            }
        }

        $found = [];

        foreach ($events as $event) {
            $id = $event['RECURRENCE-ID'][0]['value'] ?? '';
            $isFree = strtoupper(self::value($event, 'STATUS') ?? '') === 'CANCELLED' || strtoupper(self::value($event, 'TRANSP') ?? '') === 'TRANSPARENT';

            // Two of the same version are both kept: some sites give one UID to different stays.
            if ($isFree || (int) self::value($event, 'SEQUENCE') < $newest[$id]) {
                continue;
            }

            try {
                $isUnsure && isset($event['RRULE']) && throw new Unread('repeats');
                $found = [...$found, ...$this->ofEvent($event, $id === '' ? $changed : [])];
            } catch (Unread $unread) {
                if (! $this->isPast($event)) {
                    $this->unread[$unread->reason] = ($this->unread[$unread->reason] ?? 0) + 1;
                }
            }

            $this->refuseMore(count($found));
        }

        return $found;
    }

    /**
     * While they are counted and not at the end, when they fill the memory already.
     */
    private function refuseMore(int $count): void
    {
        if ($count > $this->most) {
            throw new FetchRefused(__('It has more than :number busy times to come.', ['number' => $this->most]));
        }
    }

    /**
     * @param  Event  $event
     * @param  array<int|string, true>  $without  the times of it that another event tells
     * @return array<string, array{int|string, int|string}> by what they are
     *
     * @throws Unread
     */
    private function ofEvent(array $event, array $without): array
    {
        foreach (['DTSTART', 'DTEND', 'DURATION', 'RRULE'] as $once) {
            count($event[$once] ?? []) > 1 && throw new Unread($once === 'RRULE' ? 'repeats' : 'broken');
        }

        if (isset($event['RDATE']) || isset($event['EXRULE'])) {
            throw new Unread('repeats');
        }

        $start = $this->moment($event['DTSTART'][0] ?? throw new Unread('broken'));
        [$days, $seconds] = $this->length($event, $start);

        // It takes no time.
        if ($days === 0 && $seconds === 0) {
            return [];
        }

        foreach ($event['EXDATE'] ?? [] as $property) {
            foreach (explode(',', $property['value']) as $value) {
                try {
                    $without[self::keyOf($this->moment([...$property, 'value' => $value]))] = true;
                } catch (Unread) {
                    // Then it stays busy.
                }
            }
        }

        $dates = isset($event['RRULE']) ? $this->expand($event['RRULE'][0]['value'], $start, $days + intdiv($seconds, 86400)) : [$start['date']];
        $found = [];

        foreach ($dates as $date) {
            if (isset($without[self::keyOf($one = [...$start, 'date' => $date])])) {
                continue;
            }

            if ($start['time'] === null) {
                $end = Clock::addDays($date, $days);
                // The time zone of a date is that of the place.
                $one = $end > Clock::date($this->from, $this->zone) && $date < Clock::date($this->until, $this->zone) ? [$date, $end] : null;
            } else {
                $from = self::instant($one)->getTimestamp();
                $until = ($days === 0 ? $from : self::instant([...$one, 'date' => Clock::addDays($date, $days)])->getTimestamp()) + $seconds;
                $one = $until > $this->from->getTimestamp() && $from < $this->until->getTimestamp() ? $this->asDays($from, $until) : null;
            }

            if ($one !== null) {
                $found["$one[0]|$one[1]"] = $one;
                $this->refuseMore(count($found));
            }
        }

        return $found;
    }

    /**
     * Whole days that a program wrote as times, from one midnight of the place to another, so that a stay has the hours of arrival and departure. Else as they are.
     *
     * @return array{int, int}|array{string, string}
     */
    private function asDays(int $from, int $until): array
    {
        $days = array_map(fn (int $at): string => Clock::date(Clock::at($at), $this->zone), [$from, $until]);

        return $days[0] !== $days[1] && Clock::opening($days[0], '00:00', $this->zone)->getTimestamp() === $from && Clock::opening($days[1], '00:00', $this->zone)->getTimestamp() === $until ? $days : [$from, $until];
    }

    /**
     * @param  Event  $event
     * @param  Moment  $start
     * @return array{int, int} days of the calendar, then seconds
     */
    private function length(array $event, array $start): array
    {
        $isDate = $start['time'] === null;

        if (isset($event['DTEND'])) {
            $end = $this->moment($event['DTEND'][0]);
            ($end['time'] === null) === $isDate || throw new Unread('broken');
            $seconds = self::instant($end)->getTimestamp() - self::instant($start)->getTimestamp();

            return match (true) {
                $seconds < 0 => throw new Unread('broken'),
                // Some end a whole day on itself, although the end is the day after.
                $isDate => [max(1, (int) CarbonImmutable::parse($start['date'], 'UTC')->diffInDays(CarbonImmutable::parse($end['date'], 'UTC'))), 0],
                default => [0, $seconds],
            };
        }

        if (! isset($event['DURATION'])) {
            return $isDate ? [1, 0] : [0, 0];
        }

        if (preg_match('/^\+?P(?:(\d{1,4})W|(?=\d|T\d)(?:(\d{1,5})D)?(?:T(?=\d)(?:(\d{1,5})H)?(?:(\d{1,6})M)?(?:(\d{1,8})S)?)?)$/D', $event['DURATION'][0]['value'], $part) !== 1) {
            throw new Unread('broken');
        }

        $of = fn (int $index): int => (int) ($part[$index] ?? 0);
        $length = [$of(1) * 7 + $of(2), $of(3) * 3600 + $of(4) * 60 + $of(5)];

        return $isDate && $length[1] > 0 ? throw new Unread('broken') : $length;
    }

    /**
     * The local dates on which an event begins, by the rules that calendars write: each so many days, weeks, months or years, on days of the week, or on days of the month.
     *
     * @param  Moment  $start
     * @param  int  $length  its whole days
     * @return list<string>
     *
     * @throws Unread for any other rule
     */
    private function expand(string $rule, array $start, int $length): array
    {
        strlen($rule) > self::RULE && throw new Unread('repeats');
        $parts = [];

        foreach (explode(';', strtoupper(rtrim($rule, ';'))) as $part) {
            [$name, $value] = [...explode('=', $part, 2), ''];
            isset($parts[$name]) && throw new Unread('repeats');
            $parts[$name] = $value;
        }

        $last = isset($parts['UNTIL']) ? $this->moment(['value' => $parts['UNTIL'], 'params' => ['TZID' => $start['zone']]]) : null;

        // Before anything is refused: most of what an old calendar has ended long ago.
        if ($last !== null && Clock::addDays($last['date'], $length + 2) < Clock::date($this->from, 'UTC')) {
            return [];
        }

        $frequency = $parts['FREQ'] ?? '';
        $known = match ($frequency) {
            'DAILY', 'WEEKLY' => ['BYDAY'],
            'MONTHLY' => isset($parts['BYDAY']) ? ['BYDAY'] : ['BYMONTHDAY'],
            'YEARLY' => [],
            default => throw new Unread('repeats'),
        };
        $number = fn (string $name): int => match (true) {
            ! isset($parts[$name]) => $name === 'INTERVAL' ? 1 : 0,
            preg_match('/^[1-9]\d{0,4}$/D', $parts[$name]) === 1 => (int) $parts[$name],
            default => throw new Unread('repeats'),
        };
        [$interval, $count] = [$number('INTERVAL'), $number('COUNT')];
        $weekStart = self::DAYS[$parts['WKST'] ?? 'MO'] ?? 0;
        $byDay = [];
        $byMonthDay = [];

        foreach (isset($parts['BYDAY']) ? explode(',', $parts['BYDAY']) : [] as $day) {
            preg_match($frequency === 'MONTHLY' ? '/^([+-]?[1-5])?([A-Z]{2})$/D' : '/^()([A-Z]{2})$/D', $day, $part) === 1 && isset(self::DAYS[$part[2]]) || throw new Unread('repeats');
            $byDay[] = [(int) $part[1], self::DAYS[$part[2]]];
        }

        foreach (isset($parts['BYMONTHDAY']) ? explode(',', $parts['BYMONTHDAY']) : [] as $day) {
            preg_match('/^([1-9]|[12]\d|3[01])$/D', $day) === 1 || throw new Unread('repeats');
            $byMonthDay[] = (int) $day;
        }

        if (array_diff(array_keys($parts), ['FREQ', 'INTERVAL', 'COUNT', 'UNTIL', 'WKST', ...$known]) !== [] || ($last !== null && $count > 0) || $weekStart === 0) {
            throw new Unread('repeats');
        }

        [$year, $month, $day, $weekday] = array_map(intval(...), explode(' ', gmdate('Y n j N', $first = (int) strtotime("{$start['date']} UTC"))));

        $isOn = function (int $at) use ($first, $frequency, $interval, $weekStart, $byDay, $byMonthDay, $year, $month, $day, $weekday): bool {
            [$y, $m, $d, $w, $length] = array_map(intval(...), explode(' ', gmdate('Y n j N t', $at)));
            $days = intdiv($at - $first, 86400);
            $isWeekday = fn (bool $default): bool => $byDay === [] ? $default : array_any($byDay, fn (array $one): bool => $one[1] === $w && match (true) {
                $one[0] > 0 => intdiv($d - 1, 7) + 1 === $one[0],
                $one[0] < 0 => intdiv($length - $d, 7) + 1 === -$one[0],
                default => true,
            });

            return match ($frequency) {
                'DAILY' => $days % $interval === 0 && $isWeekday(true),
                'WEEKLY' => intdiv($days + ($weekday - $weekStart + 7) % 7, 7) % $interval === 0 && $isWeekday($w === $weekday),
                'MONTHLY' => (($y - $year) * 12 + $m - $month) % $interval === 0 && $isWeekday(in_array($d, $byMonthDay ?: [$day], true)),
                default => ($y - $year) % $interval === 0 && $m === $month && $d === $day,
            };
        };

        // The first time always counts, and what a rule means that leaves it out nobody says.
        $isOn($first) || throw new Unread('repeats');

        $end = $this->until->getTimestamp();
        // Only a rule that counts must be followed from its beginning.
        $at = $count > 0 ? $first : max($first, $first + 86400 * intdiv($this->from->getTimestamp() - $first - ($length + 2) * 86400, 86400));
        $found = [];

        for ($seen = 0; $at < $end && ($count === 0 || $seen < $count); $at += 86400) {
            ++$this->looked > self::DATES && throw new Unread('repeats');
            $date = gmdate('Y-m-d', $at);

            if ($last !== null && ($last['time'] === null || $start['time'] === null ? $date > $last['date'] : self::instant([...$start, 'date' => $date]) > self::instant($last))) {
                break;
            }

            if ($isOn($at)) {
                $seen++;
                $found[] = $date;
            }
        }

        return $found;
    }

    /**
     * @param  Property  $property
     * @return Moment
     *
     * @throws Unread
     */
    private function moment(array $property): array
    {
        if (preg_match('/^(19[7-9]\d|2[01]\d\d)(\d\d)(\d\d)(?:T([01]\d|2[0-3])([0-5]\d)([0-5]\d)(Z)?)?$/D', $property['value'], $part, PREG_UNMATCHED_AS_NULL) !== 1 || ! checkdate((int) $part[2], (int) $part[3], (int) $part[1])) {
            throw new Unread('broken');
        }

        $isDate = $part[4] === null;

        return [
            'date' => "$part[1]-$part[2]-$part[3]",
            'time' => $isDate ? null : "$part[4]:$part[5]:$part[6]",
            'zone' => match (true) {
                $isDate => $this->zone,
                $part[7] === 'Z' => 'UTC',
                default => $this->zoneOf($property['params']['TZID'] ?? null),
            },
        ];
    }

    private function zoneOf(?string $name): string
    {
        static $known = null;
        $known ??= array_flip(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC));

        // Outlook writes the names of Windows, such as "W. Europe Standard Time".
        $iana = $name !== null && extension_loaded('intl') ? (string) IntlTimeZone::getIDForWindowsID($name) : '';

        return match (true) {
            // The time of whoever looks at it: that of the place.
            $name === null => $this->zone,
            isset($known[$name]) => $name,
            isset($known[$iana]) => $iana,
            default => throw new Unread('zone'),
        };
    }

    /**
     * @param  Moment  $moment
     */
    private static function instant(array $moment): CarbonImmutable
    {
        return Clock::written($moment['date'], $moment['time'] ?? '00:00', $moment['zone']);
    }

    /**
     * By which an exception finds its time: the instant, or the date.
     *
     * @param  Moment  $moment
     */
    private static function keyOf(array $moment): int|string
    {
        return $moment['time'] === null ? $moment['date'] : self::instant($moment)->getTimestamp();
    }

    /**
     * Whether an event that could not be read ended long ago, by the dates that are written in it.
     *
     * @param  Event  $event
     */
    private function isPast(array $event): bool
    {
        $last = self::value($event, isset($event['DTEND']) ? 'DTEND' : 'DTSTART') ?? '';

        return ! isset($event['RRULE']) && ! isset($event['RDATE']) && ! isset($event['DURATION']) && preg_match('/^\d{8}(?:T|$)/', $last) === 1 && substr($last, 0, 8) < $this->from->subDays(2)->format('Ymd');
    }

    /**
     * @param  Event  $event
     */
    private static function value(array $event, string $name): ?string
    {
        return $event[$name][0]['value'] ?? null;
    }

    /**
     * The events of a file, with the lines that say when they are.
     *
     * @return list<Event>
     */
    private static function events(string $text): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", str_starts_with($text, "\u{FEFF}") ? substr($text, 3) : $text));

        if (preg_match('/^BEGIN:VCALENDAR *\n/i', $text) !== 1) {
            throw new FetchRefused(__('What is there is no calendar. Copy the address that the other site gives for its iCal calendar, not that of a page.'));
        }

        // A line that begins with a space goes on with the one before.
        $lines = explode("\n", str_replace(["\n ", "\n\t"], '', $text));
        $open = [];
        $event = [];
        $events = [];
        $kept = 0;
        $tooMuch = fn (): FetchRefused => new FetchRefused(__('It has more in it than what is read.'));
        $broken = fn (): FetchRefused => new FetchRefused(__('The calendar is broken or was cut off, so nothing of it was read.'));

        foreach ($lines as $line) {
            $name = strtoupper(substr($line, 0, strcspn($line, ':;')));

            if ($name === 'BEGIN') {
                $open[] = strtoupper(trim(substr($line, 6)));
                count($open) <= 10 || throw $broken();

                if ($open === ['VCALENDAR', 'VEVENT']) {
                    $event = [];
                } elseif ($open === ['VCALENDAR', 'VFREEBUSY']) {
                    // Busy times that are no events: one without a start is counted as not read.
                    $events[] = [];
                }

                count($events) <= self::EVENTS || throw $tooMuch();
            } elseif ($name === 'END') {
                if ($open === ['VCALENDAR', 'VEVENT']) {
                    $events[] = $event;
                }

                array_pop($open) === strtoupper(trim(substr($line, 4))) || throw $broken();
            } elseif ($open === [] && trim($line) !== '') {
                throw $broken();
                // Of what can be there once a second one says that it is wrong, and more say nothing.
            } elseif ($open === ['VCALENDAR', 'VEVENT'] && in_array($name, self::READ, true) && ($name === 'EXDATE' || count($event[$name] ?? []) < 2)) {
                ++$kept <= self::LINES || throw $tooMuch();
                $event[$name][] = self::property($line, strlen($name)) ?? throw $broken();
            }
        }

        return $open === [] ? $events : throw $broken();
    }

    /**
     * @return Property|null
     */
    private static function property(string $line, int $at): ?array
    {
        $params = [];

        while (preg_match('/\G;([A-Za-z0-9-]+)=("[^"]*"|[^";:]*)/', $line, $part, 0, $at) === 1) {
            if (in_array($param = strtoupper($part[1]), ['TZID', 'RANGE'], true)) {
                $params[$param] = trim($part[2], '"');
            }

            $at += strlen($part[0]);
        }

        return ($line[$at] ?? '') === ':' ? ['value' => trim(substr($line, $at + 1)), 'params' => $params] : null;
    }
}
