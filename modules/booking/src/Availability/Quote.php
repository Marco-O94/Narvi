<?php

namespace Narvi\Booking\Availability;

use App\Models\Page;
use Narvi\Booking\Bookings;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\Party;
use Narvi\Booking\Offers\Price;
use Narvi\Payments\Money;
use Narvi\Payments\Seller;

/**
 * What a booking costs, what is paid at once, and until when it is given back.
 *
 * @phpstan-type Line array{price: int, per: string, amount: int, people: int, units: int, dates: list<string>, total: int, adults?: true, names?: array<string, string>}
 */
final readonly class Quote
{
    /** What a payment service takes at least and at most, in the smallest unit of the currency. */
    public const int LEAST = 50;

    public const int MOST = 99_999_999;

    /**
     * @param  list<Line>  $lines  "price" is the id of the row of the price list. "units" is how many times the amount counts, and "dates" are its nights. One of children has the
     *                             "names" of their band by language, and one of the adults beside them says "adults"
     * @param  int  $total  with VAT, as everything here
     * @param  int  $due  what is paid online at once
     * @param  list<array{until: string, percent: int}>  $cancellation  the instants in ISO, the earliest first
     */
    private function __construct(
        public string $currency,
        public array $lines,
        public int $total,
        public ?int $vatRate,
        public int $vat,
        public string $payment,
        public int $due,
        public array $cancellation,
    ) {}

    /**
     * Null when the price list has no row for the start, or for one of its nights: a price that is missing is never zero.
     *
     * @param  int|Party  $people  a number when nobody is counted apart
     * @param  string|null  $currency  that of the settings, for whoever computes many and read it
     */
    public static function of(Offer $offer, BookingResource $resource, Start $start, int|Party $people, ?string $currency = null): ?self
    {
        $party = $people instanceof Party ? $people : new Party($people);
        $prices = $offer->prices;
        $row = fn (string $date, ?string $time): ?Price => $prices->first(fn (Price $price): bool => $price->matches($resource->id, $date, $time, $party->people, $start->units));
        $lines = [];

        if ($offer->isByNight()) {
            $hasOnce = false;

            foreach (Clock::dates($start->firstDate, Clock::addDays($start->lastDate, -1)) as $night) {
                $price = $row($night, null);

                if ($price === null) {
                    return null;
                }

                $isOnce = in_array($price->per, ['booking', 'person'], true);

                if (isset($lines[$price->id])) {
                    $lines[$price->id]['dates'][] = $night;
                    $lines[$price->id]['units'] += $isOnce ? 0 : 1;
                } elseif (! $isOnce || ! $hasOnce) {
                    // What does not count by the night is taken once, from the first night that has it.
                    $lines[$price->id] = self::line($price, $party, 1, [$night]);
                    $hasOnce = $hasOnce || $isOnce;
                }
            }
        } else {
            $price = $row($start->firstDate, Clock::time($start->startsAt, $start->timezone));

            if ($price === null) {
                return null;
            }

            $lines[] = self::line($price, $party, in_array($price->per, ['booking', 'person'], true) ? 1 : $start->units, []);
        }

        // Now that each line knows how many nights it has.
        $lines = array_merge(...array_map(fn (array $line): array => [$line, ...self::ofChildren($line, $party)], array_values($lines)));
        $lines = array_map(fn (array $line): array => [...$line, 'total' => $line['amount'] * $line['people'] * $line['units']], $lines);
        $total = array_sum(array_column($lines, 'total'));
        $steps = array_map(fn (array $step): array => ['until' => $start->startsAt->subHours($step['hours'])->format('Y-m-d\TH:i:s\Z'), 'percent' => $step['percent']], $offer->cancellation);
        usort($steps, fn (array $a, array $b): int => $a['until'] <=> $b['until']);

        return new self(
            $currency ?? Bookings::settings()['currency'], $lines, $total, $offer->vat_rate, Money::vatIn($total, $offer->vat_rate ?? 0), $offer->payment,
            match ($offer->payment) {
                'full' => $total,
                'deposit' => min($total, max(self::LEAST, $offer->deposit_percent === null ? (int) $offer->deposit_amount : Money::divide($total * $offer->deposit_percent, 100))),
                default => 0,
            },
            $steps,
        );
    }

    /**
     * What the visitor saw in few characters, which the form sends back: when it is another one now, they look again before they book.
     */
    public function seen(Offer $offer, BookingResource $resource, Start $start, int|Party $people, string $language): string
    {
        return hash('sha256', (string) json_encode([
            // Which table it is nobody saw, and it may be another one by now.
            $offer->id, $offer->chooses_resource ? $resource->id : null, $start->startsAt->getTimestamp(), $start->endsAt->getTimestamp(), $people instanceof Party ? [$people->adults, $people->children] : [$people, null],
            $offer->by_request ? $offer->answer_hours : null,
            array_map(fn (array $line): array => array_diff_key($line, ['price' => 0]), $this->lines), $this->currency, $this->total, $this->vatRate, $this->payment, $this->due, $this->cancellation, $offer->withdrawal,
            // What the visitor accepts.
            array_map(fn (Page $page): array => [$page->id, $page->revision], Seller::pages($language)),
        ]));
    }

    /**
     * Whether a payment service takes what is due.
     */
    public static function canBePaid(int $amount): bool
    {
        return $amount >= self::LEAST && $amount <= self::MOST;
    }

    /**
     * @param  list<string>  $dates
     * @return Line
     */
    private static function line(Price $price, Party $party, int $units, array $dates): array
    {
        $isEach = in_array($price->per, ['person', 'person_unit'], true);

        return ['price' => $price->id, 'per' => $price->per, 'amount' => $price->amount, 'people' => $isEach ? $party->adults : 1, 'units' => $units, 'dates' => $dates, 'total' => 0, ...$isEach && $party->children !== null ? ['adults' => true] : []];
    }

    /**
     * What the children cost beside a line, as often as that one counts. A price for the whole booking, or for a night, is for all who come: there is no price of an adult of
     * which they could pay a part, and only a fixed price is added.
     *
     * @param  Line  $line
     * @return list<Line>
     */
    private static function ofChildren(array $line, Party $party): array
    {
        $isEach = isset($line['adults']);
        $lines = [];

        foreach ($party->children ?? [] as $band) {
            $amount = match ($band['price']) {
                'fixed' => (int) $band['amount'],
                // Of one child, so that two brothers pay twice what one pays.
                'percent' => $isEach ? Money::divide($line['amount'] * (int) $band['percent'], 100) : 0,
                'free' => 0,
            };

            if ($amount > 0) {
                $lines[] = ['price' => $line['price'], 'per' => in_array($line['per'], ['unit', 'person_unit'], true) ? 'person_unit' : 'person', 'amount' => $amount, 'people' => $band['count'], 'units' => $line['units'], 'dates' => $line['dates'], 'total' => 0, 'names' => $band['names']];
            }
        }

        return $lines;
    }
}
