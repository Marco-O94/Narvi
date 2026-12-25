<?php

namespace Narvi\Booking;

use Narvi\Booking\Availability\Start;
use RuntimeException;

/**
 * Why something cannot be booked, moved or paid. A page says it in words of its own.
 */
final class Refused extends RuntimeException
{
    /**
     * "gone": the offer is not public any more. "people", "units": it takes no such party, or length. "late": too soon before the start. "early": too long before. "closed": it
     * does not begin then. "full": no place is left. "price": the price list has no row for it. "changed": it is no longer as the visitor saw it. "many": this email has too
     * many bookings that wait for a payment, or for which nothing was paid. "amount": less or more than a payment service takes. "payment": no payment service was chosen. "busy": an earlier payment may
     * still be open, and its service does not answer. "ended": the booking is over, or was just paid. "resource": it is turned off, in another time zone, or cannot be combined.
     */
    public const array REASONS = ['gone', 'people', 'units', 'late', 'early', 'closed', 'full', 'price', 'changed', 'many', 'amount', 'payment', 'busy', 'ended', 'resource'];

    /**
     * @param  value-of<self::REASONS>  $reason
     * @param  int  $left  with "full", the most units that are left in one resource
     * @param  list<Start>  $near  with "full" and "closed", what is free around that time
     */
    public function __construct(public readonly string $reason, public readonly int $left = 0, public readonly array $near = [])
    {
        parent::__construct("Refused: $reason.");
    }
}
