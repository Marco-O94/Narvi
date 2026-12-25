<?php

namespace Narvi\Booking\Reservations;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * What somebody asks to book, once its form is checked. Nothing in it is a price.
 */
final readonly class Wanted
{
    /**
     * @param  int  $people  the adults, when the offer counts children apart
     * @param  CarbonImmutable|string  $when  the instant for a slot, the local date of arrival for nights
     * @param  int  $units  nights, or slots in a row
     * @param  int|null  $resource  the one that was chosen, null for any
     * @param  string|null  $formKey  drawn when the form was shown: the same form sent twice makes one booking
     * @param  string|null  $seen  Quote::seen() as the page showed it. A visitor must have seen something
     * @param  string|null  $provider  with which the visitor pays what is due
     * @param  string|null  $terms  the conditions that the visitor accepted, as they are now
     * @param  array{tools: list<string>, address: string, ip: string|null, agent: string, cookies: array<string, string>}|null  $visit  from Measurement::visit()
     * @param  Booking|null  $former  one that waits for a payment in the same browser: it is given up first
     * @param  bool  $isByHand  a person makes it in the panel. It is confirmed at once and nothing is paid online, but with $payUntil
     * @param  bool  $isBeyond  that person saw that it is outside of the hours or the limits of the offer, and wants it all the same
     * @param  CarbonInterface|null  $payUntil  that person asks for the payment, and keeps the place until then
     * @param  array<int, int>  $children  how many, by the id of the band of the offer
     */
    public function __construct(
        public int $offer,
        public CarbonImmutable|string $when,
        public int $people,
        public int $units,
        public string $language,
        public ?int $resource = null,
        public ?string $name = null,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $note = null,
        public ?string $formKey = null,
        public ?string $seen = null,
        public ?string $provider = null,
        public bool $isTest = false,
        public ?string $terms = null,
        public ?array $visit = null,
        public ?Booking $former = null,
        public bool $isByHand = false,
        public bool $isBeyond = false,
        public ?CarbonInterface $payUntil = null,
        public ?int $userId = null,
        public array $children = [],
    ) {}

    /**
     * What was asked in few characters, to tell a second click from another form.
     */
    public function print(): string
    {
        return hash('sha256', (string) json_encode([
            $this->offer, is_string($this->when) ? $this->when : $this->when->getTimestamp(), $this->people, $this->units, $this->language, $this->resource, $this->name, $this->email,
            $this->phone, $this->note, $this->seen, $this->provider, $this->isTest, $this->isByHand, $this->isBeyond, $this->payUntil?->getTimestamp(), $this->children,
        ]));
    }
}
