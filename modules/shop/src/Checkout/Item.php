<?php

namespace Narvi\Shop\Checkout;

use Narvi\Shop\Blocks;
use Narvi\Shop\Variant;

/**
 * One thing of a cart as it is now, in the language of the visitor. An order copies it.
 */
final readonly class Item
{
    /**
     * @param  int  $line  the id of the line of the cart
     * @param  list<array{name: string, value: string}>  $options
     * @param  int  $unit  the price of one, with VAT
     * @param  int|null  $before  the price before the reduction, null without one
     * @param  int  $vatRate  that of the country of the shop, in hundredths of a percent
     * @param  string|null  $availableOn  the day on which it is sent, when not all pieces are there now
     * @param  string|null  $problem  why it cannot be bought, for the visitor
     */
    public function __construct(
        public int $line,
        public int $variantId,
        public int $quantity,
        public int $unit = 0,
        public int $vatRate = 0,
        public ?int $before = null,
        public ?int $productId = null,
        public string $sku = '',
        public string $title = '',
        public array $options = [],
        public ?string $picture = null,
        public ?string $href = null,
        public string $currency = '',
        public bool $withdrawal = true,
        public ?string $availableOn = null,
        public ?string $problem = null,
    ) {}

    /**
     * @param  Variant|null  $variant  null when visitors cannot see it any more
     * @param  int  $reserved  how many pieces wait for the payment of others
     */
    public static function of(CartLine $line, ?Variant $variant, int $reserved, string $language): self
    {
        $offer = $variant?->offer();
        $product = $variant?->product;

        if ($variant === null || $product === null || $offer === null) {
            return new self($line->id, $line->variant_id, $line->quantity, title: Blocks::word('cart.gone_title', $language), problem: Blocks::word('cart.gone', $language));
        }

        return new self(
            line: $line->id,
            variantId: $variant->id,
            quantity: $line->quantity,
            unit: $offer['amount'],
            vatRate: (int) $product->vat_rate,
            before: $offer['earlier'],
            productId: $product->id,
            sku: $variant->sku,
            title: (string) ($product->textsIn($language)['title'] ?? ''),
            options: array_map(fn (array $option, string $value): array => ['name' => $product->word($option['name'], $language), 'value' => $product->word($value, $language)], $product->options, $variant->options),
            picture: $variant->picture ?? $product->pictures[0]['src'] ?? null,
            href: $variant->pathIn($language),
            currency: $offer['currency'],
            withdrawal: $product->withdrawal,
            availableOn: $line->quantity > $variant->stock - $reserved && $variant->owes() ? $variant->available_on : null,
            problem: Stock::refusal($variant, $line->quantity, $reserved, $language),
        );
    }

    public function total(): int
    {
        return $this->unit * $this->quantity;
    }
}
