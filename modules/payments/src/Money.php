<?php

namespace Narvi\Payments;

use NumberFormatter;

/**
 * An amount is a whole number of the smallest unit of its currency, such as cents, and is never a float.
 */
final class Money
{
    /**
     * As schema.org and the feeds want it, "129.00" for 12900 cents. The yen has no cents, and some currencies have three digits.
     */
    public static function decimal(int $amount, string $currency): string
    {
        $digits = self::digits($currency);

        return $digits === 0 ? (string) $amount : ($amount < 0 ? '-' : '').substr_replace(str_pad((string) abs($amount), $digits + 1, '0', STR_PAD_LEFT), '.', -$digits, 0);
    }

    /**
     * "129.00 EUR": as Google Merchant Center writes it, and for a message in the panel.
     */
    public static function text(int $amount, string $currency): string
    {
        return self::decimal($amount, $currency)." $currency";
    }

    /**
     * As a visitor reads it, "€129.00" in English and "129,00 €" in Italian. As text() on a server without the extension "intl".
     */
    public static function shown(int $amount, string $currency, string $language): string
    {
        if (! extension_loaded('intl')) {
            return self::text($amount, $currency);
        }

        $format = new NumberFormatter($language, NumberFormatter::CURRENCY);
        $format->setTextAttribute(NumberFormatter::CURRENCY_CODE, $currency);
        $format->setAttribute(NumberFormatter::FRACTION_DIGITS, self::digits($currency));

        // A fraction only to be written out: nobody counts with it, and it is exact for any price that the shop takes.
        return (string) $format->format((float) self::decimal($amount, $currency));
    }

    /**
     * The other way of decimal(), for what a service answers. Null when it is no amount of this currency.
     */
    public static function cents(string $decimal, string $currency): ?int
    {
        $digits = self::digits($currency);

        if (preg_match('/^(\d{1,12})(?:\.(\d+))?$/D', $decimal, $match) !== 1 || trim(substr($match[2] ?? '', $digits), '0') !== '') {
            return null;
        }

        return (int) ($match[1].str_pad(substr($match[2] ?? '', 0, $digits), $digits, '0'));
    }

    /**
     * The VAT inside an amount, rounded half up. Call it once for each rate on the sum, never for each piece.
     *
     * @param  int  $rate  in hundredths of a percent
     */
    public static function vatIn(int $gross, int $rate): int
    {
        return self::divide($gross * $rate, 10000 + $rate);
    }

    /**
     * Rounded half up, without a fraction in between.
     */
    public static function divide(int $amount, int $by): int
    {
        return intdiv(2 * $amount + $by, 2 * $by);
    }

    private static function digits(string $currency): int
    {
        /** @var array<string, int>|null $currencies */
        static $currencies = null;
        $currencies ??= json_decode((string) file_get_contents(base_path('schemas/currencies.json')), true, flags: JSON_THROW_ON_ERROR);

        return (int) ($currencies[$currency] ?? 2);
    }
}
