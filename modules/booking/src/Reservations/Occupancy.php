<?php

namespace Narvi\Booking\Reservations;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Narvi\Booking\Calendars\Calendar;
use Narvi\Booking\Offers\BookingResource;

/**
 * A resource that a booking takes, or something in the calendar of another place, from an instant to another, with the buffers. These rows alone decide whether a place is free, and only Reservations writes them.
 *
 * @property int $id
 * @property int|null $booking_id null for what a calendar takes
 * @property int|null $calendar_id then the calendar
 * @property int $resource_id
 * @property int|null $offer_id with "starts_at" the session, for a resource that only one session can share
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $ends_at only for what a calendar takes: with "starts_at" when it is busy there, without our buffers
 * @property CarbonImmutable $from_at
 * @property CarbonImmutable $until_at the first instant at which it is free again
 * @property int $units
 * @property CarbonImmutable|null $expires_at from this instant a hold takes nothing any more, also when nobody deletes it. Null when it is firm
 * @property-read Calendar|null $calendar
 * @property-read BookingResource $resource
 */
#[Table('booking_occupancies')]
#[Unguarded]
class Occupancy extends Model
{
    public $timestamps = false;

    /**
     * What still takes its resource, or will. A hold that is over takes nothing.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function live(Builder $query): void
    {
        $query->where('until_at', '>', now())->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * What other calendars take between two instants.
     *
     * @param  list<int>|null  $resources  null for all
     * @return Collection<int, self>
     */
    public static function elsewhere(CarbonImmutable $from, CarbonImmutable $until, ?array $resources = null): Collection
    {
        return self::query()->with(['calendar', 'resource.offers'])->whereNotNull('calendar_id')->when($resources !== null, fn (Builder $query) => $query->whereIn('resource_id', $resources ?? []))
            ->where('from_at', '<', $until)->where('until_at', '>', $from)->orderBy('from_at')->orderBy('id')->get();
    }

    /**
     * The places of bookings, "own", with what another calendar takes at the same time, "other". Calendars\Clashes reads them.
     */
    public static function clashing(): QueryBuilder
    {
        return DB::table('booking_occupancies as own')
            ->join('booking_occupancies as other', fn ($join) => $join->on('other.resource_id', 'own.resource_id')->whereNotNull('other.calendar_id')->on('other.from_at', '<', 'own.until_at')->on('other.until_at', '>', 'own.from_at'))
            ->join('booking_calendars as calendar', 'calendar.id', 'other.calendar_id')
            ->join('booking_resources as resource', 'resource.id', 'own.resource_id')
            ->whereNotNull('own.booking_id')->where('own.until_at', '>', now())->where('other.until_at', '>', now())
            ->where(fn ($query) => $query->whereNull('own.expires_at')->orWhere('own.expires_at', '>', now()));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return array_fill_keys(['starts_at', 'ends_at', 'from_at', 'until_at', 'expires_at'], 'immutable_datetime');
    }

    /**
     * @return BelongsTo<Calendar, $this>
     */
    public function calendar(): BelongsTo
    {
        return $this->belongsTo(Calendar::class);
    }

    /**
     * @return BelongsTo<BookingResource, $this>
     */
    public function resource(): BelongsTo
    {
        return $this->belongsTo(BookingResource::class, 'resource_id');
    }
}
