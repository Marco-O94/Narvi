<?php

namespace Narvi\Booking\Offers;

use App\Site;
use Narvi\Booking\Refused;
use Narvi\Booking\Words;

/**
 * Who comes: the adults, and how many of each band of children that the offer names.
 *
 * @phpstan-type Band array{id: int, names: array<string, string>, counts: bool, price: 'fixed'|'percent'|'free', amount: int|null, percent: int|null}
 * @phpstan-type Children array{id: int, names: array<string, string>, counts: bool, price: 'fixed'|'percent'|'free', amount: int|null, percent: int|null, count: int}
 */
final readonly class Party
{
    /** Who takes a place, and counts for the fewest and the most people and for the price list: the adults, and the children of the bands that count. */
    public int $people;

    /**
     * @param  list<Children>|null  $children  a copy of each band of which somebody comes. Null when the offer counts nobody apart
     */
    public function __construct(public int $adults, public ?array $children = null)
    {
        $this->people = $adults + array_sum(array_map(fn (array $band): int => $band['counts'] ? $band['count'] : 0, $children ?? []));
    }

    /**
     * @param  array<int, int>  $counts  how many come, by the id of the band
     * @param  bool  $isBeyond  a person goes beyond the limits of the offer
     *
     * @throws Refused without an adult, with a band that the offer does not have, or with more children of one than people can come
     */
    public static function of(Offer $offer, int $adults, array $counts = [], bool $isBeyond = false): self
    {
        $counts = array_filter($counts);

        // Nobody would notice free children who take no place.
        if ($adults < 1 || array_diff_key($counts, array_column($offer->bands, null, 'id')) !== [] || array_any($counts, fn (int $count): bool => $count < 0 || (! $isBeyond && $count > $offer->max_people))) {
            throw new Refused('people');
        }

        return new self($adults, $offer->bands === [] ? null : array_values(array_map(
            fn (array $band): array => [...$band, 'count' => $counts[$band['id']]], array_filter($offer->bands, fn (array $band): bool => isset($counts[$band['id']])),
        )));
    }

    /**
     * What an address or a form says of the children. A number that is none becomes -1, which of() refuses.
     *
     * @return array<int, int>
     */
    public static function counts(mixed $asked): array
    {
        $counts = [];

        foreach (is_array($asked) ? $asked : [] as $id => $count) {
            $counts[(int) $id] = is_scalar($count) && preg_match('/^\d{0,4}$/D', (string) $count) === 1 ? (int) $count : -1;
        }

        return array_filter($counts);
    }

    /**
     * "2 adults, 1 × Children 3 to 12", or "3 people" when the offer counts nobody apart.
     *
     * @param  string|null  $names  the language of the names, null for the same
     */
    public function text(string $language, ?string $names = null): string
    {
        return $this->children === null ? Words::count('people', $this->people, $language)
            : implode(', ', [Words::count('adults', $this->adults, $language), ...array_map(fn (array $band): string => "{$band['count']} × ".self::nameOf($band['names'], $names ?? $language), $this->children)]);
    }

    /**
     * @param  array<string, string>  $names  by language
     */
    public static function nameOf(array $names, string $language): string
    {
        return $names[$language] ?? $names[Site::current()->language] ?? array_values($names)[0] ?? '';
    }
}
