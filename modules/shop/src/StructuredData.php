<?php

namespace Narvi\Shop;

use App\Models\Media;
use App\Site;

/**
 * What the page of a product says of it to machines: only what the block shop/product shows there, from the same methods. A visitor chooses one
 * variant at a time, so what is shown of that one alone, such as its MPN and the price before a reduction, is said of that one alone.
 *
 * @see https://developers.google.com/search/docs/appearance/structured-data/product-variants
 */
final class StructuredData
{
    private const array AVAILABILITY = ['in_stock' => 'InStock', 'out_of_stock' => 'OutOfStock', 'preorder' => 'PreOrder', 'backorder' => 'BackOrder'];

    private const array CONDITIONS = ['new' => 'NewCondition', 'refurbished' => 'RefurbishedCondition', 'used' => 'UsedCondition'];

    /**
     * @param  Variant  $chosen  one of the product
     * @return array<string, mixed>
     */
    public static function of(Product $product, Variant $chosen, string $language): array
    {
        $url = Site::url((string) $product->pathIn($language));
        $texts = $product->textsIn($language);
        // The JPEG, because it is also what the channels get and it says how the picture was made.
        $images = array_map(fn (array $picture): string => Media::findBySrc($picture['src'])?->shareUrl() ?? '', Blocks::pictures($chosen, $language));
        $shared = [
            '@id' => "$url#product",
            'name' => $texts['title'] ?? '',
            'description' => $texts['description'] ?? null,
            'brand' => $product->brand === null ? null : ['@type' => 'Brand', 'name' => $product->brand],
            'image' => $images,
        ];

        $variants = $product->sold();

        if ($variants->count() < 2) {
            return Blocks::filled(['@type' => 'Product', ...$shared, ...self::variant($chosen, $language, true)]);
        }

        $main = Media::findBySrc($product->pictures[0]['src'] ?? null)?->shareUrl();

        return Blocks::filled([
            '@type' => 'ProductGroup',
            ...$shared,
            'url' => $url,
            'productGroupID' => $product->code,
            'variesBy' => array_values(array_filter(array_map(fn (array $option): ?string => $option['kind'] === null ? null : "https://schema.org/{$option['kind']}", $product->options))),
            'hasVariant' => $variants->map(fn (Variant $variant): array => Blocks::filled([
                '@type' => 'Product',
                'name' => $variant->titleIn($language),
                // The picture of another variant is on the page of that one.
                'image' => $variant->is($chosen) ? $images[0] ?? null : ($variant->picture === null ? $main : null),
                ...self::variant($variant, $language, $variant->is($chosen)),
            ]))->all(),
        ]);
    }

    /**
     * @param  bool  $isChosen  the page shows all of it, and not only a line
     * @return array<string, mixed>
     */
    private static function variant(Variant $variant, string $language, bool $isChosen): array
    {
        $details = $variant->detailsIn($language);
        $currency = (string) $variant->currency;
        $offer = $isChosen ? $variant->offer() : null;
        $availability = $variant->availability();

        return [
            'sku' => $variant->sku,
            'gtin' => $variant->gtin,
            'mpn' => $isChosen ? $variant->mpn : null,
            ...array_intersect_key($details, array_flip(Product::KINDS)),
            'audience' => isset($details['gender']) ? ['@type' => 'PeopleAudience', 'suggestedGender' => $details['gender']] : null,
            'offers' => Blocks::filled([
                '@type' => 'Offer',
                'url' => Site::url((string) $variant->pathIn($language)),
                'price' => Money::decimal((int) $variant->amount(), $currency),
                'priceCurrency' => $currency,
                'availability' => 'https://schema.org/'.self::AVAILABILITY[$availability],
                'availabilityStarts' => in_array($availability, ['preorder', 'backorder'], true) ? $variant->available_on : null,
                'itemCondition' => 'https://schema.org/'.self::CONDITIONS[$variant->product->condition],
                'priceValidUntil' => ($offer['until'] ?? null)?->copy()->subSecond()->setTimezone(Shop::settings()['timezone'])->toDateString(),
                'priceSpecification' => ($offer['earlier'] ?? null) === null ? null : [
                    '@type' => 'UnitPriceSpecification',
                    'priceType' => 'https://schema.org/StrikethroughPrice',
                    'price' => Money::decimal($offer['earlier'], $currency),
                    'priceCurrency' => $currency,
                ],
            ]),
        ];
    }
}
