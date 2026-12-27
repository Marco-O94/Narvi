<?php

namespace Narvi\Core\Pages;

use Narvi\Core\Blocks\BlockRegistry;
use stdClass;

/**
 * The blocks of a page as Markdown, for a reader that does not run the components. A block says in block.json what each prop is,
 * with "role". One that says nothing gives the texts that its schema describes.
 */
final readonly class Markdown
{
    public function __construct(private BlockRegistry $registry) {}

    /**
     * @param  string  $title  written first when no block is a title of level 1
     * @param  list<stdClass>  $blocks  valid, with composites expanded and the answers of the sources, as App\LiveData::expand() gives them
     */
    public function of(string $title, array $blocks): string
    {
        $parts = $this->blocks($blocks);

        if (! array_any($parts, fn (string $part): bool => str_starts_with($part, '# '))) {
            array_unshift($parts, self::title(self::escape($title), 1));
        }

        return implode("\n\n", $parts)."\n";
    }

    /**
     * @param  list<stdClass>  $blocks
     * @return list<string>
     */
    private function blocks(array $blocks): array
    {
        $parts = [];

        foreach ($blocks as $block) {
            // Nor what visitors do not see: a source that answered nothing.
            if (($definition = $this->registry->blocks[$block->type] ?? null) === null || ($definition->data !== null && property_exists($block, 'data') && $block->data === null)) {
                continue;
            }

            // The props of a block with a source are the question, and visitors see the answer.
            array_push($parts, ...self::object($block->props, $definition->props, self::hasRoles($definition->props), $definition->data === null, titleLevel: $block->type === 'core/dialog' ? 2 : 3));

            if (($block->data ?? null) !== null && $definition->data !== null) {
                array_push($parts, ...self::object($block->data, $definition->data->schema, self::hasRoles($definition->data->schema)));
            }

            // Such as the labels of the tabs, one for each child block.
            $name = array_find_key((array) $definition->props->properties, fn (stdClass $prop): bool => ($prop->role ?? null) === 'heading' && isset($prop->items));
            $titles = $name === null ? [] : $block->props->{$name} ?? [];

            foreach ($block->children as $index => $child) {
                if (isset($titles[$index])) {
                    $parts[] = self::title(self::escape((string) $titles[$index]), 3);
                }

                array_push($parts, ...$this->blocks([$child]));
            }
        }

        return $parts;
    }

    /**
     * @param  bool  $hasRoles  the block says what its props are, so those without a role are left out
     * @param  bool  $guess  without roles, take the texts
     * @param  bool  $inList  the object is an item of a list, on one line
     * @param  int  $titleLevel  of the titles of a block that has no prop for it
     * @return list<string>
     */
    private static function object(stdClass $values, stdClass $schema, bool $hasRoles, bool $guess = true, bool $inList = false, int $titleLevel = 3): array
    {
        $roles = [];
        $found = [];

        foreach ((array) ($schema->properties ?? []) as $name => $prop) {
            $value = $values->{$name} ?? null;
            $role = $hasRoles ? $prop->role ?? null : ($guess ? self::guess((string) $name, $prop, $value) : null);

            // What the component shows when the prop is left out.
            if ($value === null && $hasRoles && $role !== null) {
                $value = $prop->default ?? null;
            }

            $roles[$name] = [$role, $value, $prop];
            $found[$role ?? ''] ??= $value;
        }

        $link = self::address($found['link'] ?? null);
        // The words of the link, of which only the first gets it.
        $linked = $link === null ? null : (isset($found['label']) ? 'label' : (isset($found['heading']) ? 'heading' : null));
        // A block whose titles have a level writes a sentence where it is left out.
        $level = in_array('level', array_column($roles, 0), true) ? (int) ($found['level'] ?? 0) : $titleLevel;
        $parts = [];

        foreach ($roles as [$role, $value, $prop]) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            $text = is_scalar($value) ? self::escape((string) $value, ($prop->format ?? null) === 'inline') : '';

            if ($role === $linked && $text !== '') {
                $text = '['.self::oneLine($text)."]($link)";
                $linked = null;
            }

            $part = match (true) {
                // The titles of the child blocks: blocks() writes them.
                $role === 'heading' => $text === '' ? null : ($level === 0 || $inList ? $text : self::title($text, min($level, 6))),
                $role === 'text', $role === 'label' => $text,
                $role === 'quote' => (string) preg_replace('/^/m', '> ', $text),
                $role === 'image' => self::image((string) $value, $found['alt'] ?? null, in_array('alt', array_column($roles, 0), true)),
                // Only when nothing says where it leads.
                $role === 'link' => $link === null || isset($found['label']) || isset($found['heading']) ? null : "[$link]($link)",
                $role === 'list' && is_array($value) => implode("\n", array_map(fn (string $item): string => "- $item", array_filter(array_map(
                    fn (mixed $item): string => self::oneLine($item instanceof stdClass
                        ? implode(' – ', self::object($item, $prop->items, $hasRoles, $guess, true))
                        : self::escape((string) $item, ($prop->items->format ?? null) === 'inline')),
                    $value,
                ), fn (string $item): bool => $item !== ''))),
                default => null,
            };

            if ($part !== null && $part !== '') {
                $parts[] = $part;
            }

            // What the props inside are, they say themselves.
            foreach ($role === null ? (is_array($value) ? $value : [$value]) : [] as $item) {
                if ($item instanceof stdClass) {
                    array_push($parts, ...self::object($item, is_array($value) ? $prop->items : $prop, $hasRoles, $guess, $inList, $titleLevel));
                }
            }
        }

        return $parts;
    }

    private static function hasRoles(stdClass $schema): bool
    {
        return isset($schema->role)
            || array_any((array) ($schema->properties ?? []), self::hasRoles(...))
            || (isset($schema->items) && self::hasRoles($schema->items));
    }

    /**
     * What a prop likely is, in a block that does not say it. Not a style choice, an address or an id.
     */
    private static function guess(string $name, stdClass $prop, mixed $value): ?string
    {
        return match (true) {
            isset($prop->enum) || property_exists($prop, 'const') => null,
            is_array($value) => is_string($value[0] ?? null) && ! isset($prop->items->enum) ? 'list' : null,
            ! is_string($value) => null,
            ($prop->format ?? null) === 'image' => 'image',
            $name === 'alt' => 'alt',
            ($prop->format ?? null) === 'uuid', preg_match('~^(https?://|mailto:|tel:|/)\S*$~D', $value) === 1 => null,
            default => 'text',
        };
    }

    private static function image(string $address, mixed $alt, bool $takesAlt): ?string
    {
        // An empty one says that the image is a decoration.
        if (($address = self::address($address)) === null || ($takesAlt && trim((string) $alt) === '')) {
            return null;
        }

        return '!['.self::oneLine(self::escape((string) $alt))."]($address)";
    }

    /**
     * An address that a browser of the site would follow, as safeUrl() in resources/js/lib/safe-url.ts decides. Null for any other.
     */
    private static function address(mixed $address): ?string
    {
        return is_string($address) && preg_match('~^(https://|/(?![/\\\\])|mailto:|tel:)[^\p{Cc}]*$~Du', $address) === 1
            ? strtr($address, [' ' => '%20', '(' => '%28', ')' => '%29', '<' => '%3C', '>' => '%3E', '\\' => '%5C'])
            : null;
    }

    private static function title(string $escaped, int $level): string
    {
        // A "#" at the end, as in "Learn C #", would close the title and not show.
        return str_repeat('#', $level).' '.preg_replace('/(?<!\S)(?=#+$)/', '\\\\', self::oneLine($escaped));
    }

    private static function oneLine(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * A text that shows in Markdown what it shows on the page.
     *
     * @param  bool  $isInline  it holds the markers of Narvi\Core\Blocks\InlineText, which mean the same in Markdown
     */
    private static function escape(string $text, bool $isInline = false): string
    {
        // In an inline text a backslash is one only before these. Any other is an ordinary character, which Markdown would take.
        $text = $isInline ? (string) preg_replace('/\\\\[*\[\]()\\\\](*SKIP)(*FAIL)|\\\\/', '\\\\\\\\', $text) : addcslashes($text, '\\*[]');
        $text = (string) preg_replace(['/[ \t]*(\R)[ \t]*/u', '/\R{3,}/u'], ['$1', "\n\n"], trim($text));
        $text = (string) preg_replace('/[`<~]|!(?=\[)|&(?=#?\w+;)|(?<!\w)_|_(?!\w)/u', '\\\\$0', $text);

        // What means something only at the start of a line: a title, a quotation, a list, a line across, the second row of a table.
        return (string) preg_replace(['/^(?=#{1,6}(\s|$)|>|[-+*]\s|([-=*])\2*$|[|:\h]*-[|:\h-]*$)/mu', '/^(\d+)(?=[.)](\s|$))/mu'], ['\\\\', '$1\\\\'], $text);
    }
}
