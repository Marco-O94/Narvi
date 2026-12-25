<?php

namespace Narvi\Booking\Offers;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/**
 * A row of the price list of an offer. The first one that matches counts, in the order that a person gave them.
 *
 * @property int $id
 * @property int $offer_id
 * @property int $position
 * @property int|null $resource_id null for all
 * @property string|null $from_time local time of the start, only for slots
 * @property string|null $until_time no longer this one. One that is not after "from_time" is on the next day
 * @property int|null $min_people
 * @property int|null $max_people
 * @property int|null $min_units
 * @property int $amount in cents, with VAT
 * @property string $per "booking", "unit", "person" or "person_unit"
 */
#[Table('booking_prices')]
#[Unguarded]
class Price extends Model
{
    use OnDates;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['weekdays' => 'array'];
    }

    /**
     * @param  string|null  $time  "HH:MM", null for a night
     */
    public function matches(int $resource, string $date, ?string $time, int $people, int $units): bool
    {
        return ($this->resource_id === null || $this->resource_id === $resource)
            && $this->isOn($date)
            && ($time === null || $this->isAt($time))
            && ($this->min_people === null || $people >= $this->min_people)
            && ($this->max_people === null || $people <= $this->max_people)
            && ($this->min_units === null || $units >= $this->min_units);
    }

    /**
     * As a form shows it.
     *
     * @return array<string, mixed>
     */
    public function shown(): array
    {
        $time = fn (?string $time): ?string => $time === null ? null : substr($time, 0, 5);

        return [...$this->only(['resource_id', 'from_date', 'until_date', 'weekdays', 'min_people', 'max_people', 'min_units', 'amount', 'per']), 'from_time' => $time($this->from_time), 'until_time' => $time($this->until_time)];
    }

    private function isAt(string $time): bool
    {
        $isAfter = $this->from_time === null || $time >= substr($this->from_time, 0, 5);
        $isBefore = $this->until_time === null || $time < substr($this->until_time, 0, 5);

        return $this->from_time !== null && $this->until_time !== null && $this->until_time <= $this->from_time ? $isAfter || $isBefore : $isAfter && $isBefore;
    }
}
