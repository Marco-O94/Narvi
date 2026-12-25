<?php

namespace Narvi\Booking\Availability;

use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * The only place where a local time becomes an instant. A local time is none, one or two instants when the clocks change, and PHP picks one in silence. Every instant here
 * is in UTC, and minutes are added only to those.
 */
final class Clock
{
    private const int DAY = 86400;

    /**
     * The instants at which a clock of this zone shows this time, the earliest first. None when it is skipped, two when it comes twice.
     *
     * @param  string  $date  "YYYY-MM-DD"
     * @param  string  $time  "HH:MM", or with seconds
     * @return list<CarbonImmutable>
     */
    public static function instants(string $date, string $time, string $zone): array
    {
        $local = self::asUtc($date, $time);
        $found = [];

        foreach (array_unique(array_column(self::changes($local, $zone), 'offset')) as $offset) {
            if (CarbonImmutable::createFromTimestamp($local - $offset, $zone)->getOffset() === $offset) {
                $found[] = $local - $offset;
            }
        }

        sort($found);

        return array_map(self::at(...), $found);
    }

    /**
     * When something opens at this time: the first of two instants, and for a time that is skipped the first one after it.
     */
    public static function opening(string $date, string $time, string $zone): CarbonImmutable
    {
        return self::instants($date, $time, $zone)[0] ?? self::afterSkipped($date, $time, $zone);
    }

    /**
     * When something closes at this time: the second of two instants.
     */
    public static function closing(string $date, string $time, string $zone): CarbonImmutable
    {
        return array_last(self::instants($date, $time, $zone)) ?? self::afterSkipped($date, $time, $zone);
    }

    /**
     * As a calendar file means a local time (RFC 5545, 3.3.5): the first of two instants, and one that is skipped by the clock from before the jump.
     */
    public static function written(string $date, string $time, string $zone): CarbonImmutable
    {
        return self::instants($date, $time, $zone)[0] ?? CarbonImmutable::parse("$date $time", $zone)->utc();
    }

    public static function date(CarbonImmutable $at, string $zone): string
    {
        return $at->setTimezone($zone)->format('Y-m-d');
    }

    public static function time(CarbonImmutable $at, string $zone): string
    {
        return $at->setTimezone($zone)->format('H:i');
    }

    /**
     * The time as people read it in a list, such as "02:00", or "02:00 (UTC+2)" when it comes twice on that day.
     */
    public static function label(CarbonImmutable $at, string $zone): string
    {
        $time = self::time($at, $zone);

        if (count(self::instants(self::date($at, $zone), $time, $zone)) < 2) {
            return $time;
        }

        return "$time (UTC".preg_replace('/^([+-])0?(\d+):(?:00|(\d+))$/', '$1$2', $at->setTimezone($zone)->format('P')).')';
    }

    /**
     * The date and the time, such as "2027-06-24 15:00".
     */
    public static function moment(CarbonImmutable $at, string $zone): string
    {
        return self::date($at, $zone).' '.self::label($at, $zone);
    }

    /**
     * A local date some days later, or earlier.
     */
    public static function addDays(string $date, int $days): string
    {
        return CarbonImmutable::parse($date, 'UTC')->addDays($days)->format('Y-m-d');
    }

    /**
     * @return list<string> both included
     */
    public static function dates(string $from, string $until): array
    {
        $dates = [];

        for ($date = $from; $date <= $until; $date = self::addDays($date, 1)) {
            $dates[] = $date;
        }

        return $dates;
    }

    public static function at(int $timestamp): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestampUTC($timestamp);
    }

    /**
     * The moment at which the clocks jump over this time.
     */
    private static function afterSkipped(string $date, string $time, string $zone): CarbonImmutable
    {
        $local = self::asUtc($date, $time);
        $before = null;

        foreach (self::changes($local, $zone) as ['ts' => $at, 'offset' => $offset]) {
            if ($before !== null && $local - $before >= $at && $local - $offset < $at) {
                return self::at($at);
            }

            $before = $offset;
        }

        // Only for a name that is no zone with rules, which no form takes.
        return self::at($local - (int) $before);
    }

    /**
     * The offset of the zone two days before, and each change until two days after.
     *
     * @return list<array{ts: int, offset: int}>
     */
    private static function changes(int $local, string $zone): array
    {
        return array_map(fn (array $change): array => ['ts' => $change['ts'], 'offset' => $change['offset']], new DateTimeZone($zone)->getTransitions($local - 2 * self::DAY, $local + 2 * self::DAY) ?: []);
    }

    private static function asUtc(string $date, string $time): int
    {
        return CarbonImmutable::parse("$date $time", 'UTC')->getTimestamp();
    }
}
