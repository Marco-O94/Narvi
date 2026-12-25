<?php

namespace Narvi\Booking\Offers;

use Carbon\CarbonImmutable;

/**
 * For a row that counts only on some local dates.
 *
 * @property string|null $from_date the first one, null for no limit
 * @property string|null $until_date the last one
 * @property list<int>|null $weekdays Monday is 1. Null for all
 */
trait OnDates
{
    public function isOn(string $date): bool
    {
        return ($this->from_date === null || $date >= $this->from_date) && ($this->until_date === null || $date <= $this->until_date)
            && (blank($this->weekdays) || in_array(CarbonImmutable::parse($date, 'UTC')->dayOfWeekIso, $this->weekdays, true));
    }
}
