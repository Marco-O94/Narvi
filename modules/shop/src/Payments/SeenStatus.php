<?php

namespace Narvi\Shop\Payments;

enum SeenStatus
{
    case Open;

    /** The buyer agreed, and nothing was charged: capture() takes the money. */
    case Approved;

    case Processing;
    case Paid;
    case Failed;
    case Expired;
}
