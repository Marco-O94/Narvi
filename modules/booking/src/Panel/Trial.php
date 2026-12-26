<?php

namespace Narvi\Booking\Panel;

use App\Site;
use Carbon\CarbonImmutable;
use Narvi\Booking\Availability\Availability;
use Narvi\Booking\Availability\Clock;
use Narvi\Booking\Availability\Quote;
use Narvi\Booking\Availability\Start;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\Party;
use Narvi\Booking\Refused;
use Narvi\Booking\Reservations\Booking;

/**
 * What a person reads who tries a date: the starts of that day with their price, or why there is none. It asks Availability, so it says what visitors get.
 *
 * @phpstan-type Tried array{key: string, time: string, ends: string, refusal: string|null, says: string|null, beyond: bool, left: int, resource: string|null, resource_id: int|null, price: array<string, mixed>|null}
 */
final class Trial
{
    /** What a person in the panel may overrule. */
    private const array OVERRULED = ['people', 'units', 'late', 'early', 'closed'];

    /**
     * @param  string  $date  local, the arrival for nights
     * @param  int|Party  $people  a number when nobody is counted apart
     * @param  string|null  $time  a local time that need not be offered, null for all the starts of the day
     * @param  Booking|null  $without  one that is being moved. What it costs and its length stay, so no price is looked for
     * @return array{starts: list<Tried>, says: string|null, near: list<array{date: string, time: string}>} "says" is why there is no start at all. In each start "beyond" is whether a person may take it all the same
     */
    public static function of(Offer $offer, string $date, ?string $time, int|Party $people, int $units, ?BookingResource $resource = null, ?Booking $without = null): array
    {
        $party = $people instanceof Party ? $people : new Party($people);
        $people = $party->people;
        $zone = $offer->zone();

        if (! $offer->isByNight() && $time === null) {
            $starts = Availability::starts($offer, Clock::opening($date, '00:00', $zone), Clock::opening(Clock::addDays($date, 1), '00:00', $zone), $people, $units, $resource, $without, $without?->start()->unitMinutes());
            $tried = array_map(fn (Start $start): array => self::shown($offer, $start, $party, $start->isFree() ? null : new Refused('full', $start->left), false, $without !== null), $starts);

            return ['starts' => $tried, 'says' => $tried === [] ? self::whyNone($offer, $date, $people, $units, $resource, $without) : null, 'near' => []];
        }

        $whens = $offer->isByNight() ? [$date] : Clock::instants($date, (string) $time, $zone);
        $tried = array_map(fn (CarbonImmutable|string $when): array => self::one($offer, $when, $party, $units, $resource, $without), $whens);
        $near = $whens !== [] && in_array($tried[0]['refusal'], ['full', 'closed'], true) ? Availability::near($offer, $whens[0], $people, $units, $resource) : [];

        return [
            'starts' => $tried,
            'says' => $tried === [] ? (string) __('The clocks change on that day, and skip this time.') : null,
            'near' => array_map(fn (Start $start): array => ['date' => $start->firstDate, 'time' => Clock::label($start->startsAt, $zone)], $near),
        ];
    }

    /**
     * @return Tried
     */
    private static function one(Offer $offer, CarbonImmutable|string $when, Party $party, int $units, ?BookingResource $resource, ?Booking $without): array
    {
        $people = $party->people;
        $minutes = $without?->start()->unitMinutes();

        try {
            return self::shown($offer, Availability::find($offer, $when, $people, $units, $resource, $without, minutes: $minutes), $party, null, false, $without !== null);
        } catch (Refused $refused) {
            try {
                $beyond = in_array($refused->reason, self::OVERRULED, true) ? Availability::find($offer, $when, $people, $units, $resource, $without, isBeyond: true, minutes: $minutes) : null;
            } catch (Refused $second) {
                // It is outside of the hours, and taken too.
                [$beyond, $refused] = [null, $second->reason === 'full' ? $second : $refused];
            }

            return self::shown($offer, $beyond ?? Start::of($offer, $when, $units, minutes: $minutes), $party, $refused, $beyond !== null, $without !== null);
        }
    }

    /**
     * @return Tried
     */
    private static function shown(Offer $offer, Start $start, Party $party, ?Refused $refused, bool $isBeyond, bool $isMoved): array
    {
        $chosen = null;

        if ($start->isFree() && ! $isMoved) {
            try {
                $chosen = Availability::choose($offer, $start, $party);
            } catch (Refused $noPrice) {
                [$refused, $isBeyond] = [$noPrice, false];
            }
        }

        $resource = $chosen[0] ?? $start->resources[0] ?? null;

        return [
            'key' => $start->key($offer),
            'time' => Clock::label($start->startsAt, $start->timezone),
            'ends' => Clock::label($start->endsAt, $start->timezone),
            'refusal' => $refused?->reason,
            'says' => $refused === null ? null : self::says($refused, $offer),
            'beyond' => $isBeyond,
            'left' => $start->left,
            'resource' => $resource?->name,
            'resource_id' => $resource?->id,
            'price' => $chosen === null ? null : self::price($offer, $chosen[1]),
        ];
    }

    /**
     * @return array<string, mixed> "row" is the number of the row of the price list, as the person who wrote it sees them
     */
    private static function price(Offer $offer, Quote $quote): array
    {
        $rows = array_flip($offer->prices->modelKeys());
        $language = Site::current()->language;

        return [
            'currency' => $quote->currency, 'total' => $quote->total, 'due' => $quote->due,
            'lines' => array_map(fn (array $line): array => [...array_diff_key($line, ['price' => 0, 'names' => 0]), ...isset($line['names']) ? ['band' => Party::nameOf($line['names'], $language)] : [], 'row' => $rows[$line['price']] + 1], $quote->lines),
        ];
    }

    private static function whyNone(Offer $offer, string $date, int $people, int $units, ?BookingResource $resource, ?Booking $without): string
    {
        try {
            // The last minute of the day: too late for that is too late for all of it.
            Availability::find($offer, Clock::opening(Clock::addDays($date, 1), '00:00', $offer->zone())->subMinute(), $people, $units, $resource, $without);
        } catch (Refused $refused) {
            if (! in_array($refused->reason, ['closed', 'full'], true)) {
                return self::says($refused, $offer);
            }
        }

        return __('Nothing begins on this day, or it is too late to book it.');
    }

    /**
     * For a person in the panel, with what they can do about it.
     */
    public static function says(Refused $refused, ?Offer $offer = null): string
    {
        return match ($refused->reason) {
            'gone' => __('This offer is not published, so nobody can book it.'),
            'people' => match (true) {
                $offer === null => __('No place is for so many people.'),
                $offer->min_people === $offer->max_people => trans_choice('It is for :count people, and nothing that serves it has room for this party.|It is for :count people, and nothing that serves it has room for this party.', $offer->min_people),
                default => __('It is for :from to :until people, and nothing that serves it has room for this party.', ['from' => $offer->min_people, 'until' => $offer->max_people]),
            },
            'units' => $offer === null ? __('Its length is another one.') : self::length($offer),
            'late' => __('It is too late to book it.'),
            'early' => __('It cannot be booked so early.'),
            'closed' => __('It does not begin then, or it is closed.'),
            'full' => $refused->left > 0 ? __('There is not enough room: :left left.', ['left' => $refused->left]) : __('It is taken.'),
            'price' => __('No row of the price list is for this.'),
            'changed' => __('This form was sent already, with something else in it. Look at the list of the bookings.'),
            'amount' => __('No payment service takes this amount.'),
            'busy' => __('The payment service does not answer, and somebody may be paying it now. Try again in some minutes.'),
            'ended' => __('It is over, or it was paid just now. Look at it again.'),
            'resource' => __('It is turned off, is in another time zone, or cannot be combined with the others.'),
            'many' => __('This email has too many bookings that are not paid.'),
            'payment' => __('Connect Stripe or PayPal first.'),
        };
    }

    private static function length(Offer $offer): string
    {
        $isOne = $offer->min_units === $offer->max_units;
        $values = ['from' => $offer->min_units, 'until' => $offer->max_units, 'minutes' => (int) $offer->unit_minutes];

        return match (true) {
            $offer->isByNight() && $isOne => trans_choice('Its length is :count nights.|Its length is :count nights.', $offer->min_units),
            $offer->isByNight() => __('Its length is :from to :until nights.', $values),
            $isOne => trans_choice('Its length is :count times :minutes minutes.|Its length is :count times :minutes minutes.', $offer->min_units, $values),
            default => __('Its length is :from to :until times :minutes minutes.', $values),
        };
    }
}
