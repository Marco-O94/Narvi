<?php

namespace Narvi\Payments;

/**
 * What a provider shows to who pays, and where it sends them afterwards.
 */
final readonly class Asked
{
    /**
     * @param  string  $description  what it is for, in the language of who pays
     * @param  string  $return  the path to which who paid comes back
     * @param  string  $cancel  the path for who did not
     * @param  array{name: string, line1: string, line2: string|null, postcode: string, city: string, region: string|null, country: string}|null  $address  where something is sent to
     * @param  bool|null  $klarna  whether Klarna may pay it, from Klarna::offers(). Null leaves it to what the owner turned on at Stripe
     * @param  bool  $atOnce  leave out what takes days to pay
     */
    public function __construct(
        public string $language,
        public string $description,
        public ?string $email,
        public string $return,
        public string $cancel,
        public ?array $address = null,
        public ?bool $klarna = null,
        public bool $atOnce = false,
    ) {}
}
