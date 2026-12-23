<?php

namespace Narvi\Core\Blocks;

/**
 * A text that may hold bold, italic and links: the value of a prop with "format": "inline".
 *
 * Bold and italic are always valid, because a marker without its pair is ordinary text, so only the links are read here.
 * resources/js/lib/inline.ts reads all of it, to show it. tests/fixtures/inline.json holds both to the same grammar.
 */
final class InlineText
{
    /**
     * The same addresses as "href" of core/styled-text, without parentheses, which end the address.
     *
     * The spaces of Unicode are named, because \s has them in JavaScript and not here.
     */
    private const string ADDRESS = '~^((https://[^\s\p{Z}\x{FEFF}/\\\\]|/(?![/\\\\]))[^\s\p{Z}\x{FEFF}\\\\()]*|mailto:[^\s\p{Z}\x{FEFF}@?&/\\\\()]+@[^\s\p{Z}\x{FEFF}@?&/\\\\()]+|tel:\+?[0-9-]+)$~Du';

    /**
     * The address of every complete [text](address), as it is written.
     *
     * @return list<string>
     */
    public static function links(string $text): array
    {
        $links = [];

        // No pair crosses a blank line.
        foreach (preg_split('/\n[ \t\r\n]*\n/', $text) ?: [] as $paragraph) {
            $open = [];
            $length = strlen($paragraph);
            $lastEnd = (int) strrpos($paragraph, ')');

            for ($index = strcspn($paragraph, '\\[]'); $index < $length; $index += 1 + strcspn($paragraph, '\\[]', $index + 1)) {
                if ($paragraph[$index] === '\\') {
                    $index += strspn($paragraph, '*[]()\\', $index + 1, 1);
                } elseif ($paragraph[$index] === '[') {
                    $open[] = $index;
                } elseif (($start = array_pop($open)) !== null
                    && ($paragraph[$index + 1] ?? '') === '('
                    && $lastEnd > $index
                    && strspn($paragraph, " \t\r\n", $start + 1) < $index - $start - 1) {
                    $end = (int) strpos($paragraph, ')', $index);
                    $links[] = substr($paragraph, $index + 2, $end - $index - 2);
                    $index = $end;
                    // A link is never inside another one.
                    $open = [];
                }
            }
        }

        return $links;
    }

    public static function isValid(string $text): bool
    {
        return self::violation($text) === null;
    }

    /**
     * Why the text is not valid, or null when it is.
     */
    public static function violation(string $text): ?string
    {
        $refused = array_find(self::links($text), fn (string $address): bool => preg_match(self::ADDRESS, $address) !== 1);

        if ($refused === null) {
            return null;
        }

        $refused = mb_strimwidth($refused, 0, 100, '...');

        return "The link to \"$refused\" is not accepted. A link is [text](address), and the address is a path of this site such as \"/contact\" or \"/about#team\", or starts with \"https://\", \"mailto:\" or \"tel:\", with no spaces and no parentheses: write %20, %28 and %29. To show the brackets as they are, write \\[ in place of [.";
    }
}
