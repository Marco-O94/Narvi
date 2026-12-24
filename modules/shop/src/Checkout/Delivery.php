<?php

namespace Narvi\Shop\Checkout;

use Illuminate\Database\Eloquent\Builder;
use Narvi\Shop\Product;
use Narvi\Shop\Selling;

/**
 * Where the shop sends its articles, and how.
 */
final class Delivery
{
    /**
     * The countries of the zones that have a way.
     *
     * @return list<string>
     */
    public static function countries(): array
    {
        $countries = Zone::query()->whereHas('ways', fn (Builder $ways) => $ways->where('is_active', true))->pluck('countries')->flatten()->all();

        // The country of the shop may have changed since.
        return array_values(array_intersect(Selling::countries(), $countries));
    }

    /**
     * @return list<Way>
     */
    public static function pickups(): array
    {
        return array_values(Way::query()->where('kind', 'pickup')->where('is_active', true)->orderBy('id')->get()->all());
    }

    /**
     * The deliveries to a country, the cheapest first.
     *
     * @return list<Way>
     */
    public static function to(string $country): array
    {
        $zone = in_array($country, Selling::countries(), true) ? Zone::query()->whereJsonContains('countries', $country)->first() : null;

        return $zone === null ? [] : array_values($zone->ways()->where('is_active', true)->get()->all());
    }

    /**
     * Whether an article can go somewhere with a known rate of VAT. Without one a country is closed, and the others stay open.
     */
    public static function hasRates(): bool
    {
        $rates = Product::public()->distinct()->pluck('vat_rate')->all();

        return $rates === [] || self::pickups() !== [] || array_any(Vat::charged($rates, self::countries()), fn (array $charged): bool => $charged !== []);
    }
}
