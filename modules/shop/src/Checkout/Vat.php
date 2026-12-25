<?php

namespace Narvi\Shop\Checkout;

use Collator;
use Illuminate\Support\Facades\DB;
use Locale;
use Narvi\Payments\Money;
use Narvi\Shop\Selling;

/**
 * The VAT of a sale to a consumer. The rates of the other countries are those that a person entered: none is made up, and the home rate never stands in for one.
 */
final class Vat
{
    /** The countries of the European Union, as addresses write them. */
    public const array EU = ['AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK'];

    /**
     * The standard rates in hundredths of a percent, only to propose them to a person: Your Europe of the European Commission, looked at on 13 July 2026.
     */
    public const array STANDARD = [
        'AT' => 2000, 'BE' => 2100, 'BG' => 2000, 'CY' => 1900, 'CZ' => 2100, 'DE' => 1900, 'DK' => 2500, 'EE' => 2400, 'ES' => 2100, 'FI' => 2550, 'FR' => 2000, 'GR' => 2400, 'HR' => 2500, 'HU' => 2700,
        'IE' => 2300, 'IT' => 2200, 'LT' => 2100, 'LU' => 1700, 'LV' => 2100, 'MT' => 1800, 'NL' => 2100, 'PL' => 2300, 'PT' => 2300, 'RO' => 2100, 'SE' => 2500, 'SI' => 2200, 'SK' => 2300,
    ];

    /**
     * How the postcodes begin of the places that are in an address of these countries and outside the VAT of the EU, checked on 24 December 2026 against the
     * Commission's page "Territorial status of EU countries and certain territories". That page has no postcodes: they are from other sources.
     *
     * Greenland. Büsingen and Heligoland. The Canary Islands, Ceuta and Melilla. Åland. The French overseas departments and territories, and not Monaco (980),
     * which counts as France. Mount Athos. Livigno and Campione d'Italia.
     *
     * shortcut: the Faroe Islands have three digits, which begin like Danish ones. An address there under "Denmark" is not found.
     */
    private const array OUTSIDE = [
        'DK' => ['39'], 'DE' => ['78266', '27498'], 'ES' => ['35', '38', '51', '52'], 'FI' => ['22'], 'FR' => ['97', '984', '986', '987', '988'], 'GR' => ['63086', '63087'], 'IT' => ['23041', '22061'],
    ];

    /**
     * The VAT inside an amount, rounded half up. Call it once for each rate on the sum, never for each piece.
     *
     * @param  int  $rate  in hundredths of a percent
     */
    public static function in(int $gross, int $rate): int
    {
        return Money::vatIn($gross, $rate);
    }

    /**
     * Rounded half up, without a fraction in between.
     */
    public static function divide(int $amount, int $by): int
    {
        return Money::divide($amount, $by);
    }

    /**
     * What is charged in each country for what has these rates at home. A rate that nobody entered is not there, and its articles cannot go to that country.
     *
     * @param  array<int, int>  $homeRates
     * @param  list<string>  $countries
     * @return array<string, array<int, int>> by country, the rate by the home rate
     */
    public static function charged(array $homeRates, array $countries): array
    {
        ['vat_mode' => $mode, 'country' => $home] = Selling::current();
        $abroad = $mode === 'destination' ? array_values(array_diff($countries, [$home])) : [];
        $rows = $abroad === [] ? collect() : DB::table('shop_vat_rates')->whereIn('country', $abroad)->whereIn('home_rate', $homeRates)->get()->groupBy('country');
        $charged = [];

        foreach ($countries as $country) {
            $charged[$country] = in_array($country, $abroad, true) ? ($rows->get($country)?->pluck('rate', 'home_rate')->all() ?? []) : array_combine($homeRates, $homeRates);
        }

        return $charged;
    }

    public static function isOutside(string $country, string $postcode): bool
    {
        $digits = (string) preg_replace('/\D/', '', $postcode);

        return array_any(self::OUTSIDE[$country] ?? [], fn (string $start): bool => str_starts_with($digits, $start));
    }

    /**
     * The countries by code, with their names in alphabetical order. The codes alone on a server without the extension "intl".
     *
     * @param  list<string>  $codes
     * @return array<string, string>
     */
    public static function countries(string $language, array $codes = self::EU): array
    {
        $names = array_combine($codes, $codes);

        if (extension_loaded('intl')) {
            $names = array_map(fn (string $code): string => (string) Locale::getDisplayRegion("-$code", $language), $names);
            (new Collator($language))->asort($names);
        }

        return $names;
    }
}
