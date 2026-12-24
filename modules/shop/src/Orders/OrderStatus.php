<?php

namespace Narvi\Shop\Orders;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    /**
     * Where an order can go from here. Money that comes late still pays an expired order, and never a cancelled one.
     *
     * @return list<self>
     */
    public function next(): array
    {
        return match ($this) {
            self::Pending => [self::Paid, self::Expired, self::Cancelled],
            self::Paid => [self::Shipped, self::Cancelled],
            // A person undoes a mark made by mistake.
            self::Shipped, self::Expired => [self::Paid],
            self::Cancelled => [],
        };
    }
}
