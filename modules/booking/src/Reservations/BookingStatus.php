<?php

namespace Narvi\Booking\Reservations;

enum BookingStatus: string
{
    /** It waits for a payment, and its place is held for a while. */
    case Pending = 'pending';

    case Confirmed = 'confirmed';

    /** Its end has passed. */
    case Completed = 'completed';

    case Cancelled = 'cancelled';

    /** Nobody paid in time. */
    case Expired = 'expired';

    /**
     * Where a booking can go from here. Money that comes late still confirms an expired one when its place is free, and never a cancelled one.
     *
     * @return list<self>
     */
    public function next(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::Cancelled, self::Expired],
            self::Confirmed => [self::Completed, self::Cancelled],
            self::Expired => [self::Confirmed],
            self::Completed, self::Cancelled => [],
        };
    }
}
