<?php

namespace Narvi\Booking\Offers;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Narvi\Booking\Bookings;

/**
 * What a booking occupies, such as a room, a table, a guide or a dining room. Its row is the lock of its places: see Reservations.
 *
 * @property int $id
 * @property string $name for the panel. Visitors read "name" in its texts, when there is one
 * @property int $capacity the units that can be taken at the same moment
 * @property string $shares "any": who overlaps shares it up to the capacity. "same": only bookings of the same offer with the same start
 * @property int $min_people the party that fits
 * @property int|null $max_people null for no limit but the capacity
 * @property string|null $timezone null for that of the settings
 * @property bool $is_active one that had bookings is turned off and never deleted
 * @property int $position
 * @property int $revision
 */
#[Table('booking_resources')]
#[Unguarded]
class BookingResource extends Model
{
    use Texts;

    /** @var array<string, mixed> */
    protected $attributes = ['texts' => null, 'capacity' => 1, 'shares' => 'any', 'min_people' => 1, 'max_people' => null, 'timezone' => null, 'is_active' => true, 'position' => 0, 'revision' => 1];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['texts' => 'array', 'is_active' => 'boolean'];
    }

    /**
     * Its name for visitors, or that of the panel when it has no other.
     */
    public function shownAs(string $language): string
    {
        return $this->text('name', $language) ?? $this->name;
    }

    /**
     * @return BelongsToMany<Offer, $this>
     */
    public function offers(): BelongsToMany
    {
        return $this->belongsToMany(Offer::class, 'booking_offer_resource', 'resource_id', 'offer_id')->orderBy('booking_offers.position');
    }

    /**
     * Its own rows, without the closing days.
     *
     * @return HasMany<ScheduleRow, $this>
     */
    public function hours(): HasMany
    {
        return $this->hasMany(ScheduleRow::class, 'resource_id')->where('kind', '!=', 'closed')->orderBy('id');
    }

    public function zone(): string
    {
        return $this->timezone ?? Bookings::settings()['timezone'];
    }

    public function fits(int $people): bool
    {
        return $people >= $this->min_people && ($this->max_people === null || $people <= $this->max_people);
    }
}
