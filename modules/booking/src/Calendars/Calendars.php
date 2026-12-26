<?php

namespace Narvi\Booking\Calendars;

use App\FetchRefused;
use App\PublicFetch;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Narvi\Booking\Availability\Clock;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Reservations\Reservations;
use Throwable;

/**
 * Reads the calendars of other places. What is busy there takes the resource here through Reservations, so nobody can book it, and what is gone there is free again.
 */
final class Calendars
{
    /** How many one resource can have. */
    public const int MOST = 5;

    private const int BYTES = 2_000_000;

    /** The busy times of one calendar that are still to come. */
    private const int BUSY = 2000;

    /** How long one run of the schedule may take, because other tasks wait for it. The others are read first by the next one. */
    private const int SECONDS = 90;

    /**
     * What an address holds for a resource. It asks another site, so call it outside a transaction.
     *
     * @throws FetchRefused
     */
    public static function look(string $address, BookingResource $resource): Busy
    {
        $now = CarbonImmutable::now('UTC');

        return CalendarText::read(app(PublicFetch::class)->read($address, self::BYTES), $resource->zone(), CalendarFile::mark($resource), $now, $now->addDays(CalendarFile::DAYS), self::BUSY);
    }

    /**
     * The form of an address that is stored. Apple gives one that begins with webcal://, which is the same with another program to open it.
     *
     * @throws FetchRefused
     */
    public static function check(string $address): string
    {
        return PublicFetch::check((string) preg_replace('~^webcal://~i', 'https://', trim($address)));
    }

    /**
     * Read it now. What goes wrong is written down, and then what was read before still counts.
     */
    public static function read(Calendar $calendar): void
    {
        try {
            $busy = self::inEnglish(fn (): Busy => self::look($calendar->known() ?? throw new FetchRefused(__('The address cannot be read any more, because the key of the application changed. Type it again.')), $calendar->resource));
            self::apply($calendar, $busy);
        } catch (Throwable $exception) {
            $isRefused = $exception instanceof FetchRefused;
            $isRefused || report($exception);
            $calendar->update(['tried_at' => now(), 'error' => $isRefused ? $exception->getMessage() : self::inEnglish(fn (): string => __('It could not be read. The log of the application says why.'))]);
        }
    }

    /**
     * Take the resource as look() found it.
     */
    public static function apply(Calendar $calendar, Busy $busy): void
    {
        DB::transaction(function () use ($calendar, $busy): void {
            $resource = BookingResource::query()->lockForUpdate()->find($calendar->resource_id);
            $present = Calendar::query()->lockForUpdate()->find($calendar->id);

            // Somebody deleted it, or gave it another address, while the other site answered.
            if ($resource === null || $present === null || $present->known() !== $calendar->known()) {
                return;
            }

            $zone = $resource->zone();
            $midnights = fn (array $days): array => [Clock::opening($days[0], '00:00', $zone), Clock::opening($days[1], '00:00', $zone)];
            // From when to when each takes the resource, and then the same without our buffers.
            $periods = [
                // The end of a stay and the arrival of the next one are on the same date.
                ...array_map(fn (array $days): array => [...$resource->stay(...$days) ?? $midnights($days), ...$resource->stay($days[0], $days[1], withBuffers: false) ?? $midnights($days)], $busy->days),
                ...array_map(fn (array $times): array => [$from = Clock::at($times[0]), $until = Clock::at($times[1]), $from, $until], $busy->times),
            ];
            $periods = self::joined($periods);
            Reservations::mirror($present, $periods);
            $present->update(['busy' => count($periods), 'read_at' => now(), 'tried_at' => now(), 'error' => null, 'unread' => self::inEnglish(fn (): ?string => self::says($busy->unread))]);
        });
        $calendar->refresh();
        Clashes::look();
    }

    /**
     * Those that overlap are one, because each page that shows what is free looks at every row. Stays that only touch are two, also when our buffers overlap: the other
     * calendar is free in between.
     *
     * @param  list<array{CarbonImmutable, CarbonImmutable, CarbonImmutable, CarbonImmutable}>  $periods
     * @return list<array{CarbonImmutable, CarbonImmutable, CarbonImmutable, CarbonImmutable}>
     */
    private static function joined(array $periods): array
    {
        usort($periods, fn (array $one, array $other): int => $one[2] <=> $other[2]);
        $joined = [];

        foreach ($periods as $period) {
            $last = array_key_last($joined);

            if ($last !== null && $period[2] < $joined[$last][3]) {
                $joined[$last] = [$joined[$last][0]->min($period[0]), $joined[$last][1]->max($period[1]), $joined[$last][2], $joined[$last][3]->max($period[3])];
            } elseif ($period[0] < $period[1]) {
                $joined[] = $period;
            }
        }

        return $joined;
    }

    /**
     * For the schedule. One that goes wrong stops no other.
     */
    public static function readAll(): void
    {
        $end = microtime(true) + self::SECONDS;

        foreach (Calendar::query()->orderByRaw('tried_at nulls first')->orderBy('id')->pluck('id') as $id) {
            if (microtime(true) > $end) {
                break;
            }

            $calendar = Calendar::query()->with('resource')->firstWhere('id', $id);

            if ($calendar !== null) {
                // Before it is read: one that ends the process is then the last of the next run, and not the first again.
                $calendar->update(['tried_at' => now()]);
                rescue(fn () => self::read($calendar));
            }
        }

        // Also what another problem of a booking kept back, and what is solved.
        Clashes::look();
    }

    /**
     * What is stored of a calendar, in the language of who looks at it. A text with a number in it is found again by its words.
     */
    public static function said(string $stored): string
    {
        $unread = [];
        preg_match_all('/(\d+) (?:repeat|(?:has|have) (?:a time zone|no time))/', $stored, $parts, PREG_SET_ORDER);

        foreach ($parts as [$part, $number]) {
            $unread[match (true) {
                str_ends_with($part, 'repeat') => 'repeats',
                str_ends_with($part, 'zone') => 'zone',
                default => 'broken',
            }] = (int) $number;
        }

        return match (true) {
            $unread !== [] => (string) self::says($unread),
            preg_match('/^It answered with the error (\d+)\.$/D', $stored, $part) === 1 => __('It answered with the error :status.', ['status' => $part[1]]),
            preg_match('/^It has more than (\d+) busy times to come\.$/D', $stored, $part) === 1 => __('It has more than :number busy times to come.', ['number' => $part[1]]),
            default => __($stored),
        };
    }

    /**
     * What is stored does not depend on the language of who asked for it.
     *
     * @template T
     *
     * @param  Closure(): T  $do
     * @return T
     */
    private static function inEnglish(Closure $do): mixed
    {
        $before = App::getLocale();
        App::setLocale('en');

        try {
            return $do();
        } finally {
            App::setLocale($before);
        }
    }

    /**
     * @param  array<value-of<CalendarText::UNREAD>, int>  $unread
     */
    private static function says(array $unread): ?string
    {
        $why = array_map(fn (string $reason, int $number): string => match ($reason) {
            'repeats' => trans_choice('{1} :count repeats in a way that is not read|[2,*] :count repeat in a way that is not read', $number),
            'zone' => trans_choice('{1} :count has a time zone that nobody knows here|[2,*] :count have a time zone that nobody knows here', $number),
            'broken' => trans_choice('{1} :count has no time that can be read|[2,*] :count have no time that can be read', $number),
        }, array_keys($unread), $unread);

        return $unread === [] ? null : (string) __('Some of its entries were not read, so their times are free here: :why. Write those times under Closing days.', ['why' => implode(', ', $why)]);
    }
}
