<?php

namespace Narvi\Booking\Reservations;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/**
 * A resource that a booking takes, from an instant to another, with the buffers. These rows alone decide whether a place is free, and only Reservations writes them.
 *
 * @property int $id
 * @property int $booking_id
 * @property int $resource_id
 * @property int|null $offer_id with "starts_at" the session, for a resource that only one session can share
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $from_at
 * @property CarbonImmutable $until_at the first instant at which it is free again
 * @property int $units
 * @property CarbonImmutable|null $expires_at from this instant a hold takes nothing any more, also when nobody deletes it. Null when it is firm
 */
#[Table('booking_occupancies')]
#[Unguarded]
class Occupancy extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return array_fill_keys(['starts_at', 'from_at', 'until_at', 'expires_at'], 'immutable_datetime');
    }
}
