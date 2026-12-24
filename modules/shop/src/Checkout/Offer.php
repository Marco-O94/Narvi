<?php

namespace Narvi\Shop\Checkout;

/**
 * What a cart costs at this moment, for the page that shows it and for the order that copies it.
 */
final readonly class Offer
{
    /**
     * @param  list<Item>  $items
     * @param  string  $seen  goes with the form: the order is refused when it is no longer that
     * @param  Discount|null  $discount  the one that counts
     * @param  string|null  $problem  why the code of the cart does not count, for the visitor
     * @param  list<Way>  $ways  how it can reach the country that was chosen
     * @param  Way|null  $way  the chosen one. Null without a country or a way
     * @param  list<string>  $staying  the titles of what cannot be sent there, because nobody entered its rate of VAT
     */
    public function __construct(
        public array $items,
        public Totals $totals,
        public string $seen,
        public ?Discount $discount,
        public ?string $problem,
        public array $ways,
        public ?Way $way,
        public array $staying,
    ) {}

    public function canBeOrdered(): bool
    {
        return $this->items !== [] && ! array_any($this->items, fn (Item $item): bool => $item->problem !== null);
    }
}
