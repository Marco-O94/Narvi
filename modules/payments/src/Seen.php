<?php

namespace Narvi\Payments;

/**
 * What the provider itself says of a payment, asked from server to server. Only look() and capture() make one, and nothing else pays an order.
 */
final readonly class Seen
{
    /**
     * @param  int|null  $amount  what arrived or is on its way, in the smallest unit of the currency. Null when nothing did
     * @param  string|null  $ours  the id of our payment, as the provider repeats it
     * @param  string|null  $charge  what a refund names
     * @param  string|null  $error  in plain words, for the panel
     * @param  string|null  $method  with what it was paid there, such as "card", when the provider tells
     * @param  bool  $mayStillPay  whether somebody is on a page behind this one, such as that of Klarna, and may finish there also after this one ended
     */
    public function __construct(
        public SeenStatus $status,
        public ?int $amount = null,
        public ?string $currency = null,
        public bool $isTest = false,
        public ?string $ours = null,
        public ?string $charge = null,
        public ?string $error = null,
        public bool $mayStillPay = false,
        public ?string $method = null,
    ) {}
}
