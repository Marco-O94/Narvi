<?php

namespace Narvi\Payments;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something happened to a payment or a refund, of any module: a listener looks first whether the payment is of its own model. It is sent inside the transaction that
 * writes it, with $payable and $payment locked, so a listener that throws undoes all of it. A listener writes what follows, and asks no service: that is for after the
 * commit.
 */
final readonly class PaymentChanged
{
    use Dispatchable;

    /**
     * @param  Model  $payable  what Payment::payable() gave
     * @param  PaymentStatus|null  $was  the state of the payment before, for Processing, Paid, Failed, Cancelled and Review
     * @param  Refund|null  $refund  for Refunded and RefundFailed, and for Unreachable when nobody knows of a refund
     * @param  bool  $isFirst  false for a refund that had been done before
     */
    public function __construct(
        public Model $payable,
        public Payment $payment,
        public PaymentNews $news,
        public ?PaymentStatus $was = null,
        public ?Refund $refund = null,
        public bool $isFirst = true,
    ) {}
}
