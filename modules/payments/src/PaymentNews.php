<?php

namespace Narvi\Payments;

/**
 * What PaymentChanged says.
 */
enum PaymentNews: string
{
    /** The money is on its way, which can take days. Said once. */
    case Processing = 'processing';

    /** What was asked for arrived. */
    case Paid = 'paid';

    /** The provider refused it. */
    case Failed = 'failed';

    /** Its page ended, or was closed, and nobody paid. Money can still come late, and is then Paid. */
    case Cancelled = 'cancelled';

    /** Something else than what was asked for arrived: another amount or currency, or test money. A person looks at it. */
    case Review = 'review';

    case Refunded = 'refunded';

    /** Also one that was done and that the bank returned. */
    case RefundFailed = 'refund_failed';

    /** Who paid wants the money back through their bank or the provider. */
    case Disputed = 'disputed';

    /** Nobody knows what became of a payment, or of a refund, for about a day. Said at each try. */
    case Unreachable = 'unreachable';
}
