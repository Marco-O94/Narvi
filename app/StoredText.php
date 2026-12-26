<?php

namespace App;

use Illuminate\Support\Facades\Lang;

/**
 * What reaches the panel already in English: an answer that was stored, such as the outcome of an update, which ran where nobody chose a language, and what src/
 * says of the blocks, which needs no Laravel. Its keys are in lang/keys/: see docs/panel-language.md.
 */
final class StoredText
{
    /** What the browser puts in words for the person at the field, by the English: resources/js/lib/error-words.ts and findings.ts. */
    private const string SAID_IN_THE_BROWSER = '/^(The (data|string|value|required properties|page is public)\b|The text does not have |Maximum |Minimum |Array |Number )/';

    /**
     * It in the language of the panel, with its values: "Could not copy a.txt." comes from the key "Could not copy :path." As it is when no key fits.
     *
     * @return ($text is null ? null : string)
     */
    public static function inPanel(?string $text): ?string
    {
        if ($text === null || app()->isLocale('en')) {
            return $text;
        }

        // Several texts can stand in one, such as what is wrong and what to do about it: the longest start that is one goes first.
        $sentences = preg_split('/(?<=\.) (?=\p{Lu})/u', $text) ?: [$text];
        $said = [];

        while ($sentences !== []) {
            $length = count($sentences);

            while ($length > 1 && self::said(implode(' ', array_slice($sentences, 0, $length))) === null) {
                $length--;
            }

            $start = implode(' ', array_splice($sentences, 0, $length));
            $said[] = self::said($start) ?? $start;
        }

        return implode(' ', $said);
    }

    /**
     * The same for the message of a violation in the blocks of a page or in the settings of the site.
     */
    public static function ofViolation(string $message): string
    {
        return preg_match(self::SAID_IN_THE_BROWSER, $message) === 1 ? $message : self::inPanel($message);
    }

    private static function said(string $text): ?string
    {
        // Not Lang::has(), which would look for a file with the name of any other text.
        $words = self::words();

        if (isset($words[$text])) {
            return $words[$text];
        }

        foreach (self::templates() as $key => $pattern) {
            if (preg_match($pattern, $text, $values) === 1) {
                $values = array_filter($values, is_string(...), ARRAY_FILTER_USE_KEY);

                // These hold a text of Narvi too, and not what a person wrote.
                foreach (array_intersect_key($values, ['reason' => null, 'module' => null]) as $name => $value) {
                    $values[$name] = self::inPanel($value);
                }

                return __($key, $values);
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private static function words(): array
    {
        $language = app()->getLocale();

        return once(fn (): array => Lang::getLoader()->load($language, '*', '*'));
    }

    /**
     * @return array<string, string> a pattern by each key that has values and words, the one with the most words first: the others fit more than they mean
     */
    private static function templates(): array
    {
        $language = app()->getLocale();

        return once(function () use ($language): array {
            $words = [];

            foreach (array_keys(Lang::getLoader()->load($language, '*', '*')) as $key) {
                $rest = preg_replace('/(?<![\w\/]):[a-z]\w*/', '', $key, count: $count);

                // A name that comes twice cannot be a group twice.
                if ($count > 0 && preg_match('/\p{L}{2,} \p{L}{2,}/u', (string) $rest) === 1 && preg_match('/(:[a-z]\w*)\b.*\1\b/s', $key) !== 1) {
                    $words[$key] = strlen((string) $rest);
                }
            }

            arsort($words);

            // Only the last value can hold more than one sentence: any other would take the one after it.
            return array_combine(array_keys($words), array_map(fn (string $key): string => '/^'.preg_replace(
                ['/(?<![\w\/])\\\\:([a-z]\w*)$/', '/(?<![\w\/])\\\\:([a-z]\w*)/'],
                ['(?<$1>.+)', '(?<$1>(?:(?!\. ).)+?)'],
                preg_quote($key, '/'),
            ).'$/Dsu', array_keys($words)));
        });
    }
}
