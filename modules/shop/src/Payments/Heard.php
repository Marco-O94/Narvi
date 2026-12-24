<?php

namespace Narvi\Shop\Payments;

/**
 * A message of a provider whose signature was checked. It says what to ask about, and never what is true.
 */
final readonly class Heard
{
    /**
     * @param  string  $id  the one of the message, by which a second copy is known
     * @param  string|null  $ours  the id of our payment
     * @param  string|null  $refund  what the provider calls the refund, when it is about one
     */
    public function __construct(
        public string $id,
        public string $type,
        public ?string $ours = null,
        public ?string $reference = null,
        public ?string $charge = null,
        public bool $isDispute = false,
        public ?string $refund = null,
    ) {}
}
