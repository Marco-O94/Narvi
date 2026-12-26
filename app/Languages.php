<?php

namespace App;

use Locale;

/**
 * The languages that a site can choose: those of ISO 639-1, and the common ones with a region or a script. App\Rules\LanguageTag accepts no
 * other tag, but for one that the site has from before this list. The panel reads the same file in resources/js/lib/language.ts.
 */
final class Languages
{
    /** @var array<string, string>|null */
    private static ?array $names = null;

    /** @var array<string, string>|null */
    private static ?array $ownNames = null;

    /**
     * @return array<string, string> the names in English, by tag
     */
    public static function names(): array
    {
        return self::$names ??= json_decode((string) file_get_contents(base_path('schemas/languages.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function name(string $tag): string
    {
        return self::names()[$tag] ?? $tag;
    }

    /**
     * The same inside a sentence of the panel, in its language where PHP knows the names: the extension "intl" is not required.
     */
    public static function inPanel(string $tag): string
    {
        return app()->isLocale('en') || ! extension_loaded('intl') ? self::name($tag) : (string) Locale::getDisplayName($tag, app()->getLocale());
    }

    /**
     * What those who speak a language call it, such as "Italiano", for a visitor who looks for it on a page in another one.
     */
    public static function ownName(string $tag): string
    {
        self::$ownNames ??= json_decode((string) file_get_contents(base_path('schemas/language-own-names.json')), true, flags: JSON_THROW_ON_ERROR);

        return self::$ownNames[$tag] ?? $tag;
    }
}
