<?php

namespace Narvi\Core\Blocks;

use Dom\Element;
use DOMException;
use SplObjectStorage;

/**
 * How tall the style of a markup block draws an <img>, as far as it is written: no server knows how a browser lays a page out. App\PublicPage makes of
 * it the width that the first image of a page needs, so that the browser asks at once for the copy that it will show. A wrong answer costs a second
 * download or a heavier copy, and never a softer picture: "SharpImage" in resources/js/blocks/markup.tsx measures the frame.
 *
 * shortcut: a later rule wins over an earlier one whatever its selector, and a frame that only a grid or its content makes tall is not known. Read
 * more of CSS here when such a block loads its image twice.
 */
final class ImageFrame
{
    /** Images of a block, conditions of its style and characters of a height that are read. What is over them stays unknown. */
    private const int MAX_IMAGES = 20;

    private const int MAX_CONDITIONS = 12;

    private const int MAX_LENGTH = 500;

    /** What decides how tall a frame is, in a rule as StyleFilter writes it. */
    private const string DECLARATION = '~(?<=^|;)(--[\w-]+|(?:min-|max-)?height|position|inset|top|bottom|object-fit):([^;"\']+?)(?:!important)?;~';

    /** Only what "sizes" can work out, where a percentage and the size of a font mean something else or nothing. */
    private const string LENGTH = '~^(?=.*\d[a-z])(?:[\d.\s+*/(),-]|calc\(|min\(|max\(|clamp\(|(?<=[\d.])(?:px|rem|[sld]?v(?:h|w|min|max)))+$~Di';

    /** @var list<array{string, string, array<string, string>}> */
    private array $rules = [];

    /** @var list<string> the conditions that hold now, "" for the rules without one */
    private array $conditions = [];

    /** @var SplObjectStorage<Element, list<array{string, string, array<string, string>}>> the rules of each element */
    private SplObjectStorage $matched;

    /** @var SplObjectStorage<Element, array<int, string|null>> the heights found under these conditions, or a long style would be read again and again */
    private SplObjectStorage $known;

    private int $images = 0;

    public function __construct()
    {
        $this->matched = new SplObjectStorage;
        $this->known = new SplObjectStorage;
    }

    /**
     * @param  string  $condition  of the @media around the rule, "" without one
     * @param  string  $selector  as the author wrote it
     * @param  string  $declarations  as StyleFilter wrote them
     */
    public function add(string $condition, string $selector, string $declarations): void
    {
        // In "sizes" a comma ends the condition, and only a condition can be there: no "screen and".
        if (($condition === '' || preg_match('~^\([^,]+$~D', $condition) === 1) && preg_match_all(self::DECLARATION, $declarations, $found) > 0) {
            $this->rules[] = [$condition, $selector, array_combine($found[1], $found[2])];
        }
    }

    /**
     * @return list<array{string, string|null}> a condition of the style and the height of the frame where it holds, the first that holds first. The last
     *                                          has none. Empty when no height is known
     */
    public function heights(Element $image): array
    {
        if ($this->rules === [] || ++$this->images > self::MAX_IMAGES) {
            return [];
        }

        $heights = [];
        $this->conditions = [];

        foreach (array_slice(array_unique(['', ...array_column($this->rules, 0)]), 0, self::MAX_CONDITIONS) as $condition) {
            // Those before it hold too: a style goes from wide to narrow, or the other way round.
            $this->conditions[] = $condition;
            $this->known = new SplObjectStorage;
            $isFilled = in_array($this->box($image)['object-fit'] ?? 'fill', ['fill', 'cover'], true);
            $height = $isFilled ? $this->height($image, true) : null;

            if ($heights === [] || $heights[0][1] !== $height) {
                array_unshift($heights, [$condition, $height]);
            }
        }

        return array_filter(array_column($heights, 1)) === [] ? [] : $heights;
    }

    /**
     * @param  bool  $counts  whether a "min-height" alone is enough: a percentage of the element inside is not one of it, unless that one is placed
     */
    private function height(?Element $element, bool $counts): ?string
    {
        if ($element === null) {
            return null;
        }

        $known = $this->known[$element] ?? [];

        if (! array_key_exists((int) $counts, $known)) {
            $known[(int) $counts] = $this->measured($element, $counts);
            $this->known[$element] = $known;
        }

        return $known[(int) $counts];
    }

    private function measured(Element $element, bool $counts): ?string
    {
        $box = $this->box($element);
        $isPlaced = ($box['position'] ?? '') === 'absolute';
        $around = $element->parentElement;

        while ($isPlaced && $around !== null && in_array($this->box($around)['position'] ?? 'static', ['static', 'initial'], true)) {
            $around = $around->parentElement;
        }

        $of = fn (string $name): ?string => isset($box[$name]) ? $this->length($box[$name], $element, $around, $isPlaced) : null;
        $edges = [$box['inset'] ?? $box['top'] ?? '', $box['inset'] ?? $box['bottom'] ?? ''];
        $isStretched = $isPlaced && ! isset($box['height']) && $element->localName !== 'img' && array_all($edges, fn (string $edge): bool => preg_match('~^0(?:px)?$~D', $edge) === 1);
        $height = $isStretched ? $this->height($around, true) : $of('height');
        $least = $height !== null || $counts ? $of('min-height') : null;
        $height = $height !== null && $least !== null ? "max($height, $least)" : $height ?? $least;
        $most = $height === null ? null : $of('max-height');

        return $most === null ? $height : "min($height, $most)";
    }

    /**
     * A length without variables and percentages, or null when it needs something that is not known.
     */
    private function length(string $value, Element $element, ?Element $around, bool $isPlaced): ?string
    {
        for ($depth = 0; $depth < 5 && strlen($value) <= self::MAX_LENGTH && str_contains($value, 'var('); $depth++) {
            $value = (string) preg_replace_callback('~var\((--[\w-]+)(?:,([^()]*))?\)~', function (array $match) use ($element): string {
                for ($from = $element; $from !== null; $from = $from->parentElement) {
                    if (isset($this->box($from)[$match[1]])) {
                        return '('.$this->box($from)[$match[1]].')';
                    }
                }

                return $match[2] ?? 'unknown';
            }, $value);
        }

        if (strlen($value) <= self::MAX_LENGTH && str_contains($value, '%')) {
            $height = $this->height($around, $isPlaced) ?? 'unknown';
            $value = (string) preg_replace_callback('~(\d*\.?\d+)%~', fn (array $match): string => '('.round((float) $match[1] / 100, 6)." * $height)", $value);
        }

        return strlen($value) <= self::MAX_LENGTH && preg_match(self::LENGTH, $value) === 1 ? $value : null;
    }

    /**
     * What the style says of an element where the conditions hold, by property.
     *
     * @return array<string, string>
     */
    private function box(Element $element): array
    {
        if (! isset($this->matched[$element])) {
            $this->matched[$element] = array_values(array_filter($this->rules, function (array $rule) use ($element): bool {
                try {
                    return $element->matches($rule[1]);
                } catch (DOMException) {
                    // One that this parser does not know, such as ::before, is for a part or a state.
                    return false;
                }
            }));
        }

        return array_merge(...array_map(fn (array $rule): array => in_array($rule[0], $this->conditions, true) ? $rule[2] : [], $this->matched[$element]));
    }
}
