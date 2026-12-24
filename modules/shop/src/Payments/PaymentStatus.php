<?php

namespace Narvi\Shop\Payments;

enum PaymentStatus: string
{
    /** The provider was not asked yet, or did not answer. */
    case Created = 'created';

    /** The visitor can pay on the page of the provider. */
    case Open = 'open';

    /** The buyer did their part, and the money is on its way. */
    case Processing = 'processing';

    case Paid = 'paid';
    case Failed = 'failed';
    case Expired = 'expired';

    /** Another amount or currency arrived than was asked: a person looks at it, and the order is not paid. */
    case Review = 'review';

    /**
     * Whether nothing can change it any more. News of a payment that failed or expired can still come late.
     */
    public function isFinal(): bool
    {
        return in_array($this, [self::Paid, self::Review], true);
    }

    public function isUnderWay(): bool
    {
        return in_array($this, [self::Created, self::Open, self::Processing], true);
    }
}
