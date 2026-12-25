<?php

namespace Narvi\Booking\Offers;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Narvi\Booking\Availability\Start;
use Narvi\Booking\Bookings;
use Narvi\Booking\Calendars\Calendar;
use Narvi\Booking\Reservations\Occupancy;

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
 * @property string $calendar_salt with another one the address of its calendar file is another too: see CalendarFile
 */
#[Table('booking_resources')]
#[Unguarded]
#[Hidden(['calendar_salt'])]
class BookingResource extends Model
{
    use Texts;

    /** @var array<string, mixed> */
    protected $attributes = ['texts' => null, 'capacity' => 1, 'shares' => 'any', 'min_people' => 1, 'max_people' => null, 'timezone' => null, 'is_active' => true, 'position' => 0, 'revision' => 1, 'calendar_salt' => ''];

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

    /**
     * The calendars of other places where it is sold too.
     *
     * @return HasMany<Calendar, $this>
     */
    public function calendars(): HasMany
    {
        return $this->hasMany(Calendar::class, 'resource_id')->orderBy('id');
    }

    /**
     * Its places. Only Reservations writes them.
     *
     * @return HasMany<Occupancy, $this>
     */
    public function occupancies(): HasMany
    {
        return $this->hasMany(Occupancy::class, 'resource_id');
    }

    /**
     * From when to when a stay takes it, with the buffers or without: the longest of its offers by the night. Null when it has none.
     *
     * @param  string  $first  the local date of arrival
     * @param  string  $last  that of departure
     * @return array{CarbonImmutable, CarbonImmutable}|null
     */
    public function stay(string $first, string $last, bool $withBuffers = true): ?array
    {
        $nights = (int) CarbonImmutable::parse($first, 'UTC')->diffInDays(CarbonImmutable::parse($last, 'UTC'));
        $taken = $this->offers->filter(fn (Offer $offer): bool => $offer->isByNight())->map(function (Offer $offer) use ($first, $nights, $withBuffers): array {
            $start = Start::of($offer, $first, $nights, $this->zone());

            return $withBuffers ? $start->taken($offer) : [$start->startsAt, $start->endsAt];
        })->all();

        return $taken === [] ? null : [min(array_column($taken, 0)), max(array_column($taken, 1))];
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
