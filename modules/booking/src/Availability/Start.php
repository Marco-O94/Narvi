<?php

namespace Narvi\Booking\Availability;

use Carbon\CarbonImmutable;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;

/**
 * A time for which an offer can be booked, from its start to its end, without the buffers.
 */
final readonly class Start
{
    /** The length of a slot, in minutes, that is a whole local day: 23 or 25 hours when the clocks change. */
    public const int DAY = 1440;

    /**
     * @param  CarbonImmutable  $startsAt  in UTC, as $endsAt
     * @param  string  $firstDate  local, as $lastDate, which for nights is the day of departure
     * @param  list<BookingResource>  $resources  those that have room for the party, the one to take first in front
     * @param  int  $left  the most units that are free in one resource. For an offer that takes one for each person these are the places left
     */
    public function __construct(
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public string $timezone,
        public string $firstDate,
        public string $lastDate,
        public int $units,
        public array $resources = [],
        public int $left = 0,
    ) {}

    /**
     * @param  CarbonImmutable|string  $when  the instant for a slot, the local date of arrival for nights
     * @param  string|null  $zone  of the offer, for whoever makes many and knows it
     * @param  int|null  $minutes  the length of one slot, null for that of the offer
     */
    public static function of(Offer $offer, CarbonImmutable|string $when, int $units, ?string $zone = null, ?int $minutes = null): self
    {
        $zone ??= $offer->zone();

        if (is_string($when)) {
            $last = Clock::addDays($when, $units);

            return new self(Clock::opening($when, (string) $offer->check_in, $zone), Clock::closing($last, (string) $offer->check_out, $zone), $zone, $when, $last, $units);
        }

        $startsAt = $when->utc();
        $minutes ??= (int) $offer->unit_minutes;
        $date = Clock::date($startsAt, $zone);
        $endsAt = $minutes === self::DAY ? Clock::opening(Clock::addDays($date, $units), self::timeOf($startsAt, $date, $zone), $zone) : $startsAt->addMinutes($units * $minutes);

        return new self($startsAt, $endsAt, $zone, $date, Clock::date($endsAt, $zone), $units);
    }

    /**
     * The length of one slot as it is here. The offer can have another one by now.
     */
    public function unitMinutes(): int
    {
        $isWholeDays = Clock::addDays($this->firstDate, $this->units) === $this->lastDate
            && Clock::opening($this->lastDate, self::timeOf($this->startsAt, $this->firstDate, $this->timezone), $this->timezone)->getTimestamp() === $this->endsAt->getTimestamp();

        return $isWholeDays ? self::DAY : intdiv($this->endsAt->getTimestamp() - $this->startsAt->getTimestamp(), 60 * $this->units);
    }

    /**
     * In some zones the clocks jump over midnight, and the day begins at 01:00.
     */
    private static function timeOf(CarbonImmutable $startsAt, string $date, string $zone): string
    {
        return $startsAt->getTimestamp() === Clock::opening($date, '00:00', $zone)->getTimestamp() ? '00:00' : Clock::time($startsAt, $zone);
    }

    /**
     * What key() wrote, read again. Null when it is no such time.
     */
    public static function read(Offer $offer, string $when): CarbonImmutable|string|null
    {
        $format = $offer->isByNight() ? 'Y-m-d' : 'Y-m-d\TH:i:s\Z';
        $at = CarbonImmutable::hasFormat($when, $format) ? CarbonImmutable::createFromFormat("!$format", $when, 'UTC') : null;

        return $at === null || $at->format($format) !== $when ? null : ($offer->isByNight() ? $when : $at);
    }

    /**
     * @param  list<BookingResource>  $resources
     */
    public function with(array $resources, int $left): self
    {
        return new self($this->startsAt, $this->endsAt, $this->timezone, $this->firstDate, $this->lastDate, $this->units, $resources, $left);
    }

    public function isFree(): bool
    {
        return $this->resources !== [];
    }

    /**
     * What a form sends to choose it: "2027-10-31T00:00:00Z", or a date for nights. Never a local time, which can come twice.
     */
    public function key(Offer $offer): string
    {
        return $offer->isByNight() ? $this->firstDate : $this->startsAt->format('Y-m-d\TH:i:s\Z');
    }

    /**
     * When the resource is taken, with the buffers.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public function taken(Offer $offer): array
    {
        return [$this->startsAt->subMinutes($offer->buffer_before), $this->endsAt->addMinutes($offer->buffer_after)];
    }
}
