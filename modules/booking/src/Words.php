<?php

namespace Narvi\Booking;

use Illuminate\Support\Facades\Lang;

/**
 * What visitors read, from lang/<language>/site.php, in English when the module has none in their language.
 */
final class Words
{
    /**
     * @param  array<string, string|int>  $values
     */
    public static function word(string $name, string $language, array $values = []): string
    {
        return (string) Lang::get("booking::site.$name", $values, self::known($name, $language));
    }

    /**
     * A word that depends on how many there are, such as "1 night" and "2 nights".
     */
    public static function count(string $name, int $count, string $language): string
    {
        return Lang::choice("booking::site.$name", $count, ['count' => $count], self::known($name, $language));
    }

    /**
     * All the words of a part, for a page that sends them to the browser.
     *
     * @return array<string, mixed>
     */
    public static function words(string $part, string $language): array
    {
        return (array) Lang::get("booking::site.$part", [], self::known($part, $language));
    }

    private static function known(string $name, string $language): string
    {
        $short = strtolower(explode('-', $language)[0]);

        return Lang::hasForLocale("booking::site.$name", $short) ? $short : 'en';
    }
}
