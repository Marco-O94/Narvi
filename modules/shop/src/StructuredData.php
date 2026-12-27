<?php

namespace Narvi\Shop;

use App\Models\Media;
use App\Site;
use Closure;
use Narvi\Payments\Money;
use Narvi\Shop\Checkout\Delivery;
use Narvi\Shop\Checkout\Vat;
use Narvi\Shop\Checkout\Way;
use Narvi\Shop\Checkout\Zone;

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
        $sells = Shop::sells();
        $conditions = $sells ? self::conditions($product) : fn (int $amount): array => [];

        if ($variants->count() < 2) {
            return Blocks::filled(['@type' => 'Product', ...$shared, ...self::variant($chosen, $language, true, $sells, $conditions)]);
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
                ...self::variant($variant, $language, $variant->is($chosen), $sells, $conditions),
            ]))->all(),
        ]);
    }

    /**
     * @param  bool  $isChosen  the page shows all of it, and not only a line
     * @param  bool  $sells  only then an offer has an availability: a price is true without a checkout, and "InStock" says that one can buy
     * @param  Closure(int): array<string, mixed>  $conditions  see conditions()
     * @return array<string, mixed>
     */
    private static function variant(Variant $variant, string $language, bool $isChosen, bool $sells, Closure $conditions): array
    {
        $details = $variant->detailsIn($language);
        $currency = (string) $variant->currency;
        $offer = $isChosen ? $variant->offer() : null;
        $availability = $sells ? $variant->availability() : null;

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
                'availability' => $availability === null ? null : 'https://schema.org/'.self::AVAILABILITY[$availability],
                'availabilityStarts' => in_array($availability, ['preorder', 'backorder'], true) ? $variant->available_on : null,
                'itemCondition' => 'https://schema.org/'.self::CONDITIONS[$variant->product->condition],
                'priceValidUntil' => ($offer['until'] ?? null)?->copy()->subSecond()->setTimezone(Shop::settings()['timezone'])->toDateString(),
                'priceSpecification' => ($offer['earlier'] ?? null) === null ? null : [
                    '@type' => 'UnitPriceSpecification',
                    'priceType' => 'https://schema.org/StrikethroughPrice',
                    'price' => Money::decimal($offer['earlier'], $currency),
                    'priceCurrency' => $currency,
                ],
                ...$conditions((int) $variant->amount()),
            ]),
        ];
    }

    /**
     * How one piece arrives, for how much, and whether it can come back: what the checkout and Selling say, and only while somebody can buy.
     *
     * @see https://developers.google.com/search/docs/appearance/structured-data/merchant-listing
     *
     * @return Closure(int): array<string, mixed> by what the piece costs, because the delivery can be free from an amount
     */
    private static function conditions(Product $product): Closure
    {
        $selling = Selling::current();
        $currency = Shop::settings()['currency'];
        // Without a rate of VAT an article does not go there.
        $countries = array_keys(array_filter(Vat::charged([(int) $product->vat_rate], Delivery::countries())));
        // Google wants the days of a delivery, and a shop may not say them.
        $zones = Zone::query()->with(['ways' => fn ($ways) => $ways->where('is_active', true)->whereNotNull('days_min')->whereNotNull('days_max')])->orderBy('id')->get();
        $region = fn (array $codes): array => array_map(fn (string $code): array => ['@type' => 'DefinedRegion', 'addressCountry' => $code], $codes);

        return fn (int $amount): array => [
            'shippingDetails' => $zones->flatMap(fn (Zone $zone): array => ($codes = array_values(array_intersect($zone->countries, $countries))) === [] ? [] : $zone->ways->map(fn (Way $way): array => [
                '@type' => 'OfferShippingDetails',
                'shippingRate' => ['@type' => 'MonetaryAmount', 'value' => Money::decimal($way->costs($amount, null), $currency), 'currency' => $currency],
                'shippingDestination' => $region($codes),
                'deliveryTime' => ['@type' => 'ShippingDeliveryTime', 'transitTime' => ['@type' => 'QuantitativeValue', 'minValue' => $way->days_min, 'maxValue' => $way->days_max, 'unitCode' => 'DAY']],
            ])->all())->all(),
            'hasMerchantReturnPolicy' => $countries === [] ? null : [
                '@type' => 'MerchantReturnPolicy',
                'applicableCountry' => $countries,
                ...$product->withdrawal ? [
                    'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
                    'merchantReturnDays' => $selling['withdrawal_days'],
                    'returnMethod' => 'https://schema.org/ReturnByMail',
                    'returnFees' => 'https://schema.org/'.($selling['return_cost'] === 'shop' ? 'FreeReturn' : 'ReturnFeesCustomerResponsibility'),
                ] : ['returnPolicyCategory' => 'https://schema.org/MerchantReturnNotPermitted'],
            ],
        ];
    }
}
