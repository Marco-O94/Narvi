<?php

namespace Narvi\Shop\Payments;

/**
 * Where the visitor pays: a page of the provider, never one of the site.
 */
final readonly class Handover
{
    /**
     * @param  string  $reference  what the provider calls the payment
     */
    public function __construct(public string $reference, public string $url) {}
}
