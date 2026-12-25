<?php

namespace Narvi\Booking\Site;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
use Narvi\Booking\Availability\Clock;
use Narvi\Booking\Availability\Quote;
use Narvi\Booking\Availability\Start;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\Party;
use Narvi\Booking\Offers\Price;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Booking\Words;
use Narvi\Payments\Money;

/**
 * Times, prices and rules as a visitor reads them, on the pages and in the mails.
 *
 * @phpstan-import-type Line from Quote
 */
final class Shown
{
    /**
     * @param  CarbonInterface|string  $day  a local date
     */
    public static function day(CarbonInterface|string $day, string $language): string
    {
        return self::formatted($day, Words::word('day', $language), $language);
    }

    /**
     * An instant by the clock of the place.
     */
    public static function moment(CarbonInterface|string $at, string $zone, string $language): string
    {
        $at = CarbonImmutable::parse($at);

        return self::day($at->setTimezone($zone), $language).', '.Clock::label($at, $zone);
    }

    /**
     * From when to when, a line each, and by which clock.
     *
     * @return list<string>
     */
    public static function when(Start $start, bool $isByNight, string $language): array
    {
        $word = fn (string $name, string $date, CarbonImmutable $at): string => Words::word("when.$name", $language, ['day' => self::day($date, $language), 'time' => Clock::label($at, $start->timezone)]);
        $until = Clock::label($start->endsAt, $start->timezone);

        return [
            ...$isByNight ? [$word('arrival', $start->firstDate, $start->startsAt), $word('departure', $start->lastDate, $start->endsAt)] : [Words::word('when.slot', $language, [
                'day' => self::day($start->firstDate, $language), 'from' => Clock::label($start->startsAt, $start->timezone),
                'until' => $start->lastDate === $start->firstDate ? $until : self::day($start->lastDate, $language).", $until",
            ])],
            self::zone($start->timezone, $language),
        ];
    }

    public static function zone(string $zone, string $language): string
    {
        return Words::word('when.zone', $language, ['zone' => str_replace('_', ' ', $zone)]);
    }

    /**
     * "45 minutes", "2 hours", "1 hour 30 minutes" or "3 days".
     */
    public static function length(int $minutes, string $language): string
    {
        if ($minutes >= 2880 && $minutes % 1440 === 0) {
            return Words::count('days', intdiv($minutes, 1440), $language);
        }

        [$hours, $rest] = [intdiv($minutes, 60), $minutes % 60];

        return implode(' ', [...$hours === 0 ? [] : [Words::count('hours', $hours, $language)], ...$rest === 0 ? [] : [Words::count('minutes', $rest, $language)]]);
    }

    /**
     * How long an offer takes. Null when the visitor chooses it.
     */
    public static function lengthOf(Offer $offer, string $language): ?string
    {
        return $offer->isByNight() || $offer->min_units !== $offer->max_units ? null : self::length((int) $offer->unit_minutes * $offer->min_units, $language);
    }

    /**
     * How the total is made up. Nothing when it is 0.
     *
     * @param  list<Line>  $lines
     * @return list<array{text: string, total: string}>
     */
    public static function lines(array $lines, bool $isByNight, string $currency, string $language): array
    {
        // One price for all the nights needs no list of them, also with children beside it.
        $hasDates = count(array_unique(array_column($lines, 'price'))) > 1;

        return array_values(array_map(fn (array $line): array => [
            'text' => implode(' × ', [
                // The people first, then how often.
                ...match (true) {
                    isset($line['names']) => [(string) $line['people'], Party::nameOf($line['names'], $language)],
                    in_array($line['per'], ['person', 'person_unit'], true) => [Words::count(isset($line['adults']) ? 'adults' : 'people', $line['people'], $language)],
                    default => [],
                },
                ...! in_array($line['per'], ['unit', 'person_unit'], true) ? [] : ($isByNight ? [Words::count('nights', $line['units'], $language)] : ($line['units'] === 1 ? [] : [(string) $line['units']])),
                Money::shown($line['amount'], $currency, $language),
            ]).(! $hasDates || $line['dates'] === [] ? '' : ' ('.self::dates($line['dates'], $language).')'),
            'total' => Money::shown($line['total'], $currency, $language),
        ], array_filter($lines, fn (array $line): bool => $line['total'] > 0)));
    }

    /**
     * The VAT inside a total. Null when the offer has none written.
     */
    public static function vat(?int $rate, int $vat, string $currency, string $language): ?string
    {
        if ($rate === null || $vat === 0) {
            return null;
        }

        // Hundredths, as the cents of an amount.
        $percent = rtrim(rtrim(Money::decimal($rate, 'EUR'), '0'), '.');

        return Words::word('price.vat', $language, ['rate' => str_starts_with($language, 'en') ? $percent : str_replace('.', ',', $percent), 'amount' => Money::shown($vat, $currency, $language)]);
    }

    /**
     * What was paid for a booking, what goes back and what is still to pay, each only when there is some.
     *
     * @return list<array{name: string, amount: string}>
     */
    public static function money(Booking $booking, string $language): array
    {
        $isOpen = in_array($booking->status, BookingStatus::OPEN, true);
        $now = $booking->isWaiting() ? $booking->due_now : 0;
        $rows = array_filter([
            // Nobody pays before a person answered.
            $booking->status === BookingStatus::Requested ? 'once_accepted' : 'now' => $now,
            'paid' => $booking->paid_total,
            'paid_outside' => $booking->paid_outside,
            'refunded' => $booking->refunded_total,
            'due' => $booking->leftToGiveBack(),
            'rest' => $isOpen ? max(0, $booking->leftToPay() - $now) : 0,
        ]);

        return array_map(fn (string $name, int $amount): array => ['name' => Words::word("reservation.$name", $language), 'amount' => Money::shown($amount, $booking->currency, $language)], array_keys($rows), $rows);
    }

    /**
     * What an offer costs at least, for a place that does not know when somebody comes: the lowest amount of its price list. Null when nothing is to pay.
     *
     * @return array{amount: int, text: string}|null
     */
    public static function price(Offer $offer, string $currency, string $language): ?array
    {
        $price = $offer->prices->where('amount', '>', 0)->sortBy('amount')->first();

        if (! $price instanceof Price) {
            return null;
        }

        $isOnce = ! $offer->isByNight() && $offer->max_units === 1;
        $per = match ($price->per) {
            'unit' => $isOnce ? 'booking' : ($offer->isByNight() ? 'night' : 'slot'),
            'person_unit' => $isOnce ? 'person' : ($offer->isByNight() ? 'person_night' : 'person_slot'),
            default => $price->per,
        };
        $text = Words::word("price.per.$per", $language, ['price' => Money::shown($price->amount, $currency, $language), 'length' => $offer->isByNight() ? '' : self::length((int) $offer->unit_minutes, $language)]);

        return ['amount' => $price->amount, 'text' => $offer->prices->count() === 1 ? $text : Words::word('price.from', $language, ['price' => $text])];
    }

    /**
     * What comes back to whoever cancels, before they choose a time.
     *
     * @return list<string>
     */
    public static function rules(Offer $offer, string $language): array
    {
        if ($offer->payment === 'arrival' || ! self::costs($offer)) {
            return [Words::word('cancel.arrival', $language)];
        }

        return self::steps($offer->cancellation, $language, fn (array $step, string $kind): string => Words::word("cancel.{$kind}_before", $language, ['time' => self::length($step['hours'] * 60, $language), 'percent' => $step['percent']]));
    }

    /**
     * Whether anybody pays anything for it, also only for a child.
     */
    private static function costs(Offer $offer): bool
    {
        return $offer->prices->max('amount') !== 0 || array_any($offer->bands, fn (array $band): bool => $band['price'] === 'fixed');
    }

    /**
     * What each kind of children pays. Nothing when the offer counts nobody apart.
     *
     * @return list<string>
     */
    public static function children(Offer $offer, string $currency, string $language): array
    {
        $isEach = $offer->prices->map(fn (Price $price): bool => in_array($price->per, ['person', 'person_unit'], true))->unique();
        // As Quote does it: beside a price for all who come, a part of the price of an adult is nothing.
        $percent = match (true) {
            ! $isEach->contains(true) => 'free',
            $isEach->contains(false) => 'percent_some',
            default => 'percent',
        };

        return array_map(fn (array $band): string => Words::word('children.'.($band['price'] === 'percent' ? $percent : $band['price']), $language, [
            'band' => Party::nameOf($band['names'], $language), 'percent' => (string) $band['percent'], 'price' => Money::shown((int) $band['amount'], $currency, $language),
        ]), $offer->bands);
    }

    /**
     * That a person answers first, and in what time. Null when one books at once.
     */
    public static function answer(Offer $offer, string $language): ?string
    {
        return $offer->by_request ? Words::word('request.offer', $language, ['time' => self::length($offer->answer_hours * 60, $language)]) : null;
    }

    /**
     * The same with the moments and the amounts of one booking.
     *
     * @param  list<array{until: string, percent: int}>  $steps
     * @param  int  $online  what is paid online for it
     * @return list<string>
     */
    public static function cancellation(array $steps, int $online, string $zone, string $currency, string $language): array
    {
        if ($online === 0) {
            return [Words::word('cancel.arrival', $language)];
        }

        return self::steps($steps, $language, fn (array $step, string $kind): string => Words::word("cancel.$kind", $language, [
            'moment' => self::moment($step['until'], $zone, $language), 'percent' => $step['percent'], 'amount' => Money::shown(Money::divide($online * $step['percent'], 100), $currency, $language),
        ]));
    }

    /**
     * What it is called in a sentence and in the subject of a mail, which never holds a name.
     */
    public static function nameOf(Booking $booking, string $language): string
    {
        return $booking->code() === null ? Words::word('reservation.title', $language) : Words::word('reservation.number', $language, ['number' => $booking->code()]);
    }

    /**
     * The name of what the visitor chose, such as a person. Null when any would do.
     */
    public static function resourceOf(Booking $booking, string $language): ?string
    {
        return $booking->resource_id === null ? null
            : BookingResource::query()->whereKey(array_keys($booking->resource_names))->orderBy('id')->get()->map(fn (BookingResource $resource): string => $resource->shownAs($language))->implode(', ');
    }

    /**
     * @param  list<array<string, mixed>>  $steps  the earliest first
     * @param  callable(array<string, mixed>, 'all'|'part'): string  $say
     * @return list<string>
     */
    private static function steps(array $steps, string $language, callable $say): array
    {
        return $steps === [] ? [Words::word('cancel.never', $language)]
            : [...array_map(fn (array $step): string => $say($step, $step['percent'] === 100 ? 'all' : 'part'), $steps), Words::word('cancel.after', $language)];
    }

    /**
     * Some nights, those in a row as one: "24 Jun – 26 Jun, 1 Jul".
     *
     * @param  list<string>  $dates
     */
    private static function dates(array $dates, string $language): string
    {
        $runs = [];

        foreach ($dates as $date) {
            $last = array_key_last($runs);

            if ($last !== null && Clock::addDays($runs[$last][1], 1) === $date) {
                $runs[$last][1] = $date;
            } else {
                $runs[] = [$date, $date];
            }
        }

        return implode(', ', array_map(fn (array $run): string => implode(' – ', array_map(fn (string $date): string => self::formatted($date, 'D MMM', $language), array_unique($run))), $runs));
    }

    /**
     * @param  string  $format  see https://carbon.nesbot.com/docs/#iso-format-available-replacements
     */
    public static function formatted(CarbonInterface|string $day, string $format, string $language): string
    {
        $day = Date::parse($day)->settings(['locale' => $language]);

        // Carbon leaves words out in a language that it does not have.
        return trim(str_contains($day->isoFormat('LL'), $day->format('Y')) ? $day->isoFormat($format) : $day->toDateString());
    }
}
