<?php

namespace Narvi\Booking\Calendars;

use RuntimeException;

/**
 * An entry of a calendar that CalendarText does not read, for one of its reasons.
 */
final class Unread extends RuntimeException
{
    /**
     * @param  value-of<CalendarText::UNREAD>  $reason
     */
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
