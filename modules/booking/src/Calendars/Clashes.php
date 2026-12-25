<?php

namespace Narvi\Booking\Calendars;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Narvi\Booking\Availability\Clock;
use Narvi\Booking\Availability\Hours;
use Narvi\Booking\Bookings;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingChanged;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Booking\Reservations\Occupancy;

/**
 * A booking whose place is busy in the calendar of another place too, which can only happen when both were booked before one site read the other. Nothing is cancelled or moved:
 * a confirmed booking gets the problem "clash", and a person decides.
 *
 * A Told is a calendar and the part of the booking that is busy there, from and until.
 *
 * A Clash is when the other calendar is busy, by the clock of the resource and without our buffers.
 *
 * @phpstan-type Told array{int, int, int}
 * @phpstan-type Clash array{booking_id: int, place: int, calendar: string, resource: string, first_date: string, last_date: string, starts: string, ends: string}
 */
final class Clashes
{
    /**
     * Those of a resource, of a booking, or all.
     *
     * @param  int|null  $most  how many a screen lists
     * @return Collection<int, Clash>
     */
    public static function of(BookingResource|Booking|null $of = null, ?int $most = null): Collection
    {
        return Occupancy::clashing()->when($of, fn ($query) => $query->where($of instanceof Booking ? 'own.booking_id' : 'own.resource_id', $of?->id))->when($most, fn ($query) => $query->limit((int) $most))
            ->orderBy('other.from_at')->orderBy('other.id')->orderBy('own.booking_id')
            ->get(['own.booking_id', 'other.id as place', 'calendar.name as calendar', 'resource.name as resource', 'resource.timezone', 'other.starts_at as from', DB::raw('coalesce(other.ends_at, other.until_at) as until')])
            ->map(fn (object $row): array => [
                'booking_id' => (int) $row->booking_id, 'place' => (int) $row->place, 'calendar' => (string) $row->calendar, 'resource' => (string) $row->resource,
                ...self::shown(CarbonImmutable::parse($row->from, 'UTC'), CarbonImmutable::parse($row->until, 'UTC'), $row->timezone ?? Bookings::settings()['timezone']),
            ]);
    }

    /**
     * @return array{first_date: string, last_date: string, starts: string, ends: string}
     */
    private static function shown(CarbonImmutable $from, CarbonImmutable $until, string $zone): array
    {
        return ['first_date' => Clock::date($from, $zone), 'last_date' => Clock::date($until, $zone), 'starts' => Clock::label($from, $zone), 'ends' => Clock::label($until, $zone)];
    }

    /**
     * Tell a person about each clash once, and take the problem away from the bookings that have none any more. Call it outside a transaction: it locks bookings, which come
     * before the resources.
     */
    public static function look(): void
    {
        // One that waits for its payment is looked at again once it is confirmed.
        $bookings = Booking::query()->where(fn (Builder $query) => $query->whereIn('id', Occupancy::clashing()->select('own.booking_id'))->where('status', BookingStatus::Confirmed)->whereNull('problem'))
            ->orWhere('problem', 'clash')->orWhereNotNull('clashes')->orderBy('id')->pluck('id');

        foreach ($bookings as $id) {
            rescue(fn () => DB::transaction(function () use ($id): void {
                $booking = Booking::locked($id);
                self::settle($booking);
                $now = self::parts($booking);
                // What is free again there is told anew when it is taken once more. What only became shorter is known.
                $told = array_values(array_filter($booking->clashes ?? [], fn (array $told): bool => array_any($now, fn (array $one): bool => $one[0] === $told[0] && $one[1] < $told[2] && $one[2] > $told[1])));

                if ($told !== ($booking->clashes ?? [])) {
                    $booking->update(['clashes' => $told ?: null]);
                }

                if ($booking->problem !== null || $booking->status !== BookingStatus::Confirmed) {
                    return;
                }

                $new = array_find($now, fn (array $one): bool => ! Hours::holds(Hours::joined(array_map(fn (array $told): array => [$told[1], $told[2]], array_values(array_filter($told, fn (array $told): bool => $told[0] === $one[0])))), $one[1], $one[2]));

                if ($new !== null) {
                    $booking->update(['clashes' => array_values(array_unique([...$told, ...$now], SORT_REGULAR))]);
                    $booking->flag('clash', ['calendar' => Calendar::query()->whereKey($new[0])->value('name')]);
                }
            }));
        }
    }

    /**
     * The listener of BookingChanged: a booking that was moved or cancelled has no clash any more.
     */
    public static function heard(BookingChanged $changed): void
    {
        if (in_array($changed->what, ['moved', 'assigned', 'cancelled'], true)) {
            self::settle($changed->booking);
        }
    }

    /**
     * The parts of a booking that are busy in other calendars. Not the rows, which are others as soon as a busy time there moves by a day.
     *
     * @return list<Told>
     */
    private static function parts(Booking $booking): array
    {
        $at = fn (string $time): int => (int) strtotime("$time UTC");

        return array_values(Occupancy::clashing()->where('own.booking_id', $booking->id)->orderBy('other.from_at')->orderBy('other.id')
            ->get(['calendar.id', 'own.from_at', 'own.until_at', 'other.from_at as from', 'other.until_at as until'])
            ->map(fn (object $row): array => [(int) $row->id, max($at($row->from_at), $at($row->from)), min($at($row->until_at), $at($row->until))])->all());
    }

    /**
     * Call it with the booking locked.
     */
    private static function settle(Booking $booking): void
    {
        if ($booking->problem === 'clash' && self::of($booking)->isEmpty()) {
            $booking->update(['problem' => null]);
            $booking->tell('problem_ended', ['problem' => 'clash']);
        }
    }
}
