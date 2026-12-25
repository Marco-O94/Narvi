<?php

namespace Narvi\Booking\Reservations;

enum BookingStatus: string
{
    /** Those that hold a place, also only for a while. */
    public const array OPEN = [self::Requested, self::Pending, self::Confirmed];

    /** A visitor asks for it, and its place is held until a person answers. Nothing is paid before that. */
    case Requested = 'requested';

    /** It waits for a payment, and its place is held for a while. */
    case Pending = 'pending';

    case Confirmed = 'confirmed';

    /** Its end has passed. */
    case Completed = 'completed';

    case Cancelled = 'cancelled';

    /** A person did not accept what the visitor asked for. */
    case Refused = 'refused';

    /** Nobody paid in time, or nobody answered: see Booking::isUnanswered(). */
    case Expired = 'expired';

    /**
     * Where a booking can go from here. Money that comes late still confirms an expired one when its place is free, and never a cancelled one.
     *
     * @return list<self>
     */
    public function next(): array
    {
        return match ($this) {
            self::Requested => [self::Pending, self::Confirmed, self::Refused, self::Cancelled, self::Expired],
            self::Pending => [self::Confirmed, self::Cancelled, self::Expired],
            self::Confirmed => [self::Completed, self::Cancelled],
            self::Expired => [self::Confirmed],
            self::Completed, self::Cancelled, self::Refused => [],
        };
    }
}
