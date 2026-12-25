<?php

namespace Narvi\Payments;

/**
 * What a provider can do as it is built here. Nothing else may be taken for granted.
 */
final readonly class Capabilities
{
    /**
     * @param  bool  $hostedPage  it has a page of its own on which one pays
     * @param  bool  $takesByItself  the money moves on that page, and capture() is never called
     * @param  bool  $holdsForLater  it can hold the money now and take it days later
     * @param  bool  $closesPage  close() makes the page useless at once
     * @param  bool  $canBeSlow  some of its means of payment take days
     * @param  bool  $canRefuseSlow  it leaves those out when it is asked to
     */
    public function __construct(
        public bool $hostedPage,
        public bool $takesByItself,
        public bool $holdsForLater,
        public bool $closesPage,
        public bool $refunds,
        public bool $refundsInPart,
        public bool $canBeSlow,
        public bool $canRefuseSlow,
    ) {}
}
