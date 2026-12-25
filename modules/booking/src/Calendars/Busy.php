<?php

namespace Narvi\Booking\Calendars;

/**
 * What CalendarText found in a calendar.
 */
final readonly class Busy
{
    /**
     * @param  list<array{string, string}>  $days  the first local date, and the first one that is free again
     * @param  list<array{int, int}>  $times  instants, from and until
     * @param  array<value-of<CalendarText::UNREAD>, int>  $unread  how many entries could not be read, by the reason
     */
    public function __construct(public array $days, public array $times, public array $unread) {}
}
