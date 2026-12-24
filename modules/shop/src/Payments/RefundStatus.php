<?php

namespace Narvi\Shop\Payments;

enum RefundStatus: string
{
    /** The provider was not asked yet, or did not answer. */
    case Created = 'created';

    case Pending = 'pending';
    case Done = 'done';

    /** A bank can also return one that was done. */
    case Failed = 'failed';
}
