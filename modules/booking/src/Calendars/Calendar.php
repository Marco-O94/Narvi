<?php

namespace Narvi\Booking\Calendars;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Narvi\Booking\Offers\BookingResource;

/**
 * The calendar of another place where a resource is sold too, such as a portal. What is busy there takes the resource here: see Calendars.
 *
 * @property int $id
 * @property int $resource_id
 * @property string $name as the administrator calls it
 * @property string $address whoever knows it can read the calendar, so no page, log or tool shows it
 * @property int $busy how many busy times it had when it was last read
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable|null $tried_at
 * @property string|null $error why it could not be read the last time, in English. What was read before still counts
 * @property string|null $unread what is in it and could not be read, so that it counts as free here, in English
 * @property-read BookingResource $resource
 */
#[Table('booking_calendars')]
#[Unguarded]
#[Hidden(['address'])]
class Calendar extends Model
{
    /** After so many hours without being read somebody should look at it. The schedule reads it each 15 minutes. */
    public const int LATE_HOURS = 3;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['address' => 'encrypted', 'read_at' => 'immutable_datetime', 'tried_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<BookingResource, $this>
     */
    public function resource(): BelongsTo
    {
        return $this->belongsTo(BookingResource::class, 'resource_id');
    }

    /**
     * Its address, or null when it was stored with another APP_KEY.
     */
    public function known(): ?string
    {
        return rescue(fn (): string => $this->address, null, false);
    }

    /**
     * Those of a resource in use of which something may be sold here too: not read for hours, or only in part.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function needsLook(Builder $query): void
    {
        $query->whereRelation('resource', 'is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('read_at')->orWhere('read_at', '<', now()->subHours(self::LATE_HOURS))->orWhereNotNull('unread'));
    }

    /**
     * What the panel shows, without the address.
     *
     * @return array<string, mixed>
     */
    public function shown(): array
    {
        return [
            ...$this->only(['id', 'name', 'busy']),
            'unread' => $this->unread === null ? null : Calendars::said($this->unread),
            // With another APP_KEY nobody can read it, and here one types it again.
            'site' => (string) parse_url($this->known() ?? '', PHP_URL_HOST),
            // A process that ended while it read this one could write nothing.
            'error' => $this->error !== null ? Calendars::said($this->error) : ($this->read_at > now()->subHours(self::LATE_HOURS) ? null : __('It was not read for hours. Read it now. If that does not help, the log of the application says why.')),
            'read_at' => $this->read_at?->toIso8601String(),
        ];
    }
}
