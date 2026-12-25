<?php

namespace Narvi\Booking;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Narvi\Booking\Availability\Availability;
use Narvi\Booking\Availability\Clock;
use Narvi\Booking\Availability\Start;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Site\BookController;
use Narvi\Booking\Site\Shown;
use stdClass;

/**
 * What the blocks of the module show, asked on each view: the page stores only the question. The words come with the answer, so that the Markdown of the page has them too.
 */
final class Blocks
{
    /** The most offers in one list. */
    private const int OFFERS = 48;

    /** The next free starts that an offer shows, and the days in which they are looked for: first the near ones, because most offers have enough there. */
    private const int STARTS = 6;

    private const array DAYS = [0, 7, 60];

    /**
     * @return array<string, mixed>|null null while the offer is not public
     */
    public static function offer(stdClass $props, string $language): ?array
    {
        $offer = Offer::query()->public()->with(['resources', 'prices'])->firstWhere('code', $props->offer);

        if ($offer === null) {
            return null;
        }

        $currency = Bookings::settings()['currency'];

        return [
            'level' => $props->level ?? 2,
            ...self::card($offer, $currency, $language),
            ...($props->layout ?? 'card') === 'card' ? [] : self::filled([
                'description' => $offer->text('description', $language),
                'answer' => Shown::answer($offer, $language),
                'childrenTitle' => $offer->bands === [] ? null : Words::word('children.title', $language),
                'children' => Shown::children($offer, $currency, $language),
                'rulesTitle' => Words::word('cancel.title', $language),
                'rules' => Shown::rules($offer, $language),
                'free' => Bookings::opensFor(request()) ? self::free($offer, $currency, $language) : null,
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function list(stdClass $props, string $language): array
    {
        $codes = $props->offers ?? [];
        $offers = Offer::query()->public()->with('prices')->when($codes, fn (Builder $query) => $query->whereIn('code', $codes))->orderBy('position')->orderBy('id')->limit(self::OFFERS)->get();
        $currency = Bookings::settings()['currency'];

        if ($codes !== []) {
            $offers = $offers->sortBy(fn (Offer $offer): int => (int) array_search($offer->code, $codes, true))->values();
        }

        return ['offers' => $offers->map(fn (Offer $offer): array => self::card($offer, $currency, $language))->all(), 'empty' => Words::word('offers.empty', $language)];
    }

    /**
     * @return array<string, mixed>
     */
    private static function card(Offer $offer, string $currency, string $language): array
    {
        $people = $offer->min_people === $offer->max_people ? Words::count('people', $offer->max_people, $language) : Words::word('block.people', $language, ['from' => $offer->min_people, 'until' => $offer->max_people]);

        return self::filled([
            'title' => (string) $offer->text('title', $language),
            'href' => $offer->path($language),
            'image' => $offer->pictures[0]['src'] ?? null,
            'summary' => $offer->text('summary', $language),
            'price' => Shown::price($offer, $currency, $language)['text'] ?? null,
            'facts' => implode(', ', array_filter([Shown::lengthOf($offer, $language), $people])),
            'see' => Words::word('offers.see', $language),
        ]);
    }

    /**
     * The next times that a party of the usual size can book, each with the address where they choose it. A minute old at most: they promise nothing, and to look for them is slow
     * when little is free.
     *
     * @return array<string, mixed>
     */
    private static function free(Offer $offer, string $currency, string $language): array
    {
        $people = $offer->usualPeople();
        $party = ['people' => Words::count('people', $people, $language), 'nights' => Words::count('nights', $offer->min_units, $language)];

        return self::filled([
            'title' => Words::word($offer->isByNight() ? 'block.arrivals' : 'block.times', $language, $party),
            'zone' => $offer->isByNight() ? null : Shown::zone($offer->zone(), $language),
            'none' => Words::word('block.none', $language, ['days' => Words::count('days', self::DAYS[2], $language)]),
        ]) + ['starts' => Cache::remember("booking-next|$offer->id|$offer->revision|$currency|$language", 60, fn (): array => array_map(fn (Start $start): array => [
            'text' => Shown::day($start->firstDate, $language).($offer->isByNight() ? '' : ', '.Clock::label($start->startsAt, $start->timezone)),
            'href' => $offer->path($language, ['people' => $people, 'units' => $start->units, 'date' => $start->firstDate]).'#times',
        ], self::next($offer, $people, $currency)))];
    }

    /**
     * @return list<Start>
     */
    private static function next(Offer $offer, int $people, string $currency): array
    {
        $now = CarbonImmutable::now('UTC');
        $found = [];

        foreach ([[self::DAYS[0], self::DAYS[1]], [self::DAYS[1], self::DAYS[2]]] as [$from, $until]) {
            foreach (Availability::starts($offer, $now->addDays($from), $now->addDays($until), $people, $offer->min_units) as $start) {
                if ($start->isFree() && BookController::quote($offer, $start, $people, $currency) !== null && array_push($found, $start) === self::STARTS) {
                    return $found;
                }
            }
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function filled(array $values): array
    {
        return array_filter($values, fn (mixed $value): bool => ! in_array($value, [null, '', []], true));
    }
}
