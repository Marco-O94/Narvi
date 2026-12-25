<?php

namespace Narvi\Booking\Tests;

use Carbon\CarbonImmutable;
use Narvi\Booking\Availability\Availability;
use Narvi\Booking\Availability\Clock;
use Narvi\Booking\Availability\Quote;
use Narvi\Booking\Availability\Start;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\ScheduleRow;
use Narvi\Booking\Refused;
use Narvi\Booking\Reservations\BookingStatus;

require_once __DIR__.'/BookingTestCase.php';

class AvailabilityTest extends BookingTestCase
{
    public function test_a_hotel_sells_nights_with_prices_by_date_and_a_deposit(): void
    {
        $rooms = self::rooms();
        $booking = self::take($rooms, '2027-06-24', 2, 3);

        $this->assertSame([34000, 3091, 10200, 'deposit'], [$booking->total, $booking->vat_total, $booking->due_now, $booking->payment]);
        $this->assertSame([[2, ['2027-06-24']], [1, ['2027-06-25', '2027-06-26']]], array_map(fn (array $line): array => [array_search($line['price'], $rooms->prices->modelKeys(), true), $line['dates']], $booking->lines));
        $this->assertSame(['2027-06-24', '2027-06-27', '15:00', '10:00', 'Europe/Rome'], [$booking->first_date, $booking->last_date, $booking->starts_local, $booking->ends_local, $booking->timezone]);
        $this->assertSame(['2027-06-21T13:00:00Z', '2027-06-23T13:00:00Z'], array_column($booking->cancellation, 'until'));

        $place = $booking->occupancies->sole();
        $this->assertSame(['2027-06-24T13:00:00Z', '2027-06-27T10:00:00Z', 1], [$place->from_at->toIso8601ZuluString(), $place->until_at->toIso8601ZuluString(), $place->units]);
        $this->assertSame(['Room 1'], array_values($booking->resource_names));

        // The day of departure can be let again, and the night before not. A party of three gets the only room for it.
        $room = BookingResource::query()->where('name', 'Room 1')->sole();
        $this->assertSame([false, true], array_map(fn (string $date): bool => Availability::starts($rooms, self::rome("$date 00:00"), self::rome("$date 23:59"), 2, 2, $room)[0]->isFree(), ['2027-06-26', '2027-06-27']));
        $this->assertSame(['Room 2'], array_values(self::take($rooms, '2027-06-24', 2, 3)->resource_names));
        $this->assertSame(['Room 3'], array_values(self::take($rooms, '2027-06-24', 3, 3)->resource_names));
        $this->assertRefused('full', fn () => self::take($rooms, '2027-06-24', 2, 3));

        // Closed in winter: the last night is that of 31 October, and nobody looks at the day of departure.
        $this->assertSame(['2027-10-30'], array_map(fn (Start $start): string => $start->key($rooms), Availability::starts($rooms, self::rome('2027-10-30 00:00'), self::rome('2027-11-05 00:00'), 2, 2)));
        $this->assertRefused('closed', fn () => self::take($rooms, '2027-10-31', 2, 2));
        $this->assertRefused('units', fn () => self::take($rooms, '2027-06-24', 2, 1));
        $this->assertRefused('units', fn () => self::take($rooms, '2027-06-24', 2, 15));
        $this->assertRefused('people', fn () => self::take($rooms, '2027-06-24', 4, 2));
    }

    public function test_a_restaurant_gives_the_smallest_table_that_fits(): void
    {
        $dinner = self::dinner();
        $booking = self::take($dinner, '2027-06-19 20:00');

        $this->assertSame([BookingStatus::Confirmed, 1001, 'B-1001', 0, 'none', []], [$booking->status, $booking->number, $booking->code(), $booking->total, $booking->money(), $booking->payments->all()]);
        $place = $booking->occupancies->sole();
        $this->assertSame(['2027-06-19T18:00:00Z', '2027-06-19T20:15:00Z', null], [$place->from_at->toIso8601ZuluString(), $place->until_at->toIso8601ZuluString(), $place->expires_at]);
        $this->assertSame(['Table 1'], array_values($booking->resource_names));

        // From 19:00 to 21:30, because the last one must end by 23:30. None on Monday.
        $this->assertSame(['19:00', '19:30', '20:00', '20:30', '21:00', '21:30'], $this->times($dinner, '2027-06-19', 2));
        $this->assertSame([], $this->times($dinner, '2027-06-21', 2));

        foreach (['Table 2', 'Table 3', 'Table 4'] as $table) {
            $this->assertSame([$table], array_values(self::take($dinner, '2027-06-19 20:00')->resource_names));
        }

        // A couple gets no table for four, and reads when there is one.
        try {
            self::take($dinner, '2027-06-19 20:00');
            $this->fail('It was booked.');
        } catch (Refused $refused) {
            $this->assertSame('full', $refused->reason);
        }

        $near = Availability::near($dinner, self::rome('2027-06-19 20:00'), 2, 1);
        $this->assertCount(6, $near);
        $this->assertNotContains('2027-06-19', array_map(fn (Start $start): string => $start->firstDate, $near));
        $this->assertSame(['Table 5'], array_values(self::take($dinner, '2027-06-19 20:00', 3)->resource_names));
    }

    public function test_a_room_with_covers_counts_people_and_can_be_taken_whole(): void
    {
        $covers = self::offer('covers', ['unit_minutes' => 60, 'max_people' => 40, 'takes' => 'people'], [['name' => 'Dining room', 'capacity' => 40]], [['amount' => 0, 'per' => 'booking']]);
        self::hours($covers, ['opens' => '19:00', 'closes' => '23:00', 'every_minutes' => 30]);
        $party = self::offer('party', ['unit_minutes' => 60, 'max_people' => 40, 'takes' => 'all'], [], [['amount' => 0, 'per' => 'booking']]);
        $party->resources()->attach($covers->resources->sole()->id);

        self::take($covers, '2027-06-19 19:00', 30);
        self::take($covers, '2027-06-19 20:00', 30);
        // Thirty until eight and thirty from eight are thirty at any moment, and not sixty.
        $this->assertSame(10, Availability::find($covers->refresh(), self::rome('2027-06-19 19:30'), 10, 1)->left);
        $this->assertRefused('full', fn () => self::take($covers, '2027-06-19 19:30', 11), left: 10);
        $this->assertRefused('full', fn () => self::take($party, '2027-06-19 20:00', 2));

        $this->assertSame(40, self::take($party, '2027-06-19 21:00', 2)->occupancies->sole()->units);
        $this->assertRefused('full', fn () => self::take($covers, '2027-06-19 21:00', 1));
    }

    public function test_a_tour_sells_places_and_its_guide_leads_one_group_at_a_time(): void
    {
        $tour = self::tour();
        $tasting = self::offer('tasting', ['unit_minutes' => 60, 'max_people' => 6, 'takes' => 'people'], [], [['amount' => 1000, 'per' => 'person']]);
        $tasting->resources()->attach($tour->resources->sole()->id);
        self::hours($tasting, ['kind' => 'start', 'weekdays' => [6], 'opens' => '11:00']);
        $this->assertSame(['11:00'], $this->times($tasting, '2027-06-26', 4));

        $booking = self::take($tour, '2027-06-26 10:00', 4);
        $this->assertSame([10000, 10000, 4], [$booking->total, $booking->due_now, $booking->occupancies->sole()->units]);
        $this->assertSame([13200, 6], [($six = self::take($tour, '2027-06-26 10:00', 6))->total, $six->occupancies->sole()->units]);
        $this->assertSame([], $this->times($tasting, '2027-06-26', 1));

        self::take($tour, '2027-06-26 10:00', 6);
        self::take($tour, '2027-06-26 10:00', 2);
        $this->assertRefused('full', fn () => self::take($tour, '2027-06-26 10:00', 4), left: 2);

        // The exception takes the place of the regular start, and the season ends.
        $this->assertSame(['08:00'], $this->times($tour, '2027-08-14', 1));
        $this->assertSame(['10:00'], $this->times($tour, '2027-08-21', 1));
        $this->assertSame([], $this->times($tour, '2027-11-06', 1));
    }

    public function test_an_appointment_is_with_who_was_chosen_or_with_the_cheapest(): void
    {
        $consultation = self::consultation();
        [$rossi, $bianchi] = $consultation->resources;
        $booking = self::take($consultation, '2027-05-10 09:15', 1, values: ['resource' => $rossi->id]);

        $this->assertSame([8000, 0, 'arrival', $rossi->id, 'on_arrival'], [$booking->total, $booking->due_now, $booking->payment, $booking->resource_id, $booking->money()]);
        $place = $booking->occupancies->sole();
        $this->assertSame(['2027-05-10T07:15:00Z', '2027-05-10T08:15:00Z'], [$place->from_at->toIso8601ZuluString(), $place->until_at->toIso8601ZuluString()]);
        $this->assertSame('10:15', $this->times($consultation, '2027-05-10', 1, $rossi)[0]);
        // The last one ends by 13:00.
        $this->assertSame('12:15', array_last($this->times($consultation, '2027-05-10', 1, $rossi)));
        $this->assertSame([], $this->times($consultation, '2027-05-10', 1, $bianchi));

        // Both are there on this Wednesday, and nobody asked for one of them.
        self::hours($bianchi, ['weekdays' => [3], 'opens' => '09:00', 'closes' => '13:00']);
        $anybody = self::take($consultation, '2027-05-12 09:00', 1);
        $this->assertSame([7000, null, ['Bianchi']], [$anybody->total, $anybody->resource_id, array_values($anybody->resource_names)]);
        $this->assertSame(['Rossi'], array_values(self::take($consultation, '2027-05-12 09:00', 1)->resource_names));

        self::hours($rossi, ['kind' => 'closed', 'from_date' => '2027-05-17', 'until_date' => '2027-05-19']);
        $this->assertSame([], $this->times($consultation, '2027-05-17', 1, $rossi));
        $this->assertSame(BookingStatus::Confirmed, $booking->refresh()->status);
    }

    public function test_the_hours_of_the_site_the_offer_and_the_resource_must_all_be_open(): void
    {
        $offer = self::offer('court', ['unit_minutes' => 60, 'max_units' => 3], [['name' => 'Court']], [['amount' => 1500, 'per' => 'unit']]);
        $court = $offer->resources->sole();
        // Nobody said when: always, on the hour.
        $this->assertCount(24, $this->times($offer, '2027-05-10', 1));

        // Those of the resource make the list when the offer has none.
        self::hours($court, ['opens' => '08:30', 'closes' => '11:30']);
        $this->assertSame(['08:30', '09:30', '10:30'], $this->times($offer, '2027-05-10', 1));
        $this->assertSame(['08:30', '09:30'], array_map(fn (Start $start): string => Clock::time($start->startsAt, 'Europe/Rome'), Availability::starts($offer, self::rome('2027-05-10 00:00'), self::rome('2027-05-11 00:00'), 1, 2)));

        // A slot may go over two periods that touch.
        self::hours($court, ['opens' => '11:30', 'closes' => '12:30']);
        $this->assertContains('10:30', array_map(fn (Start $start): string => Clock::time($start->startsAt, 'Europe/Rome'), Availability::starts($offer, self::rome('2027-05-10 00:00'), self::rome('2027-05-11 00:00'), 1, 2)));

        self::hours($offer, ['opens' => '09:00', 'closes' => '12:00', 'every_minutes' => 30]);
        $this->assertSame(['09:00', '09:30', '10:00', '10:30', '11:00'], $this->times($offer, '2027-05-10', 1));

        // A closing wins over all, and one with hours closes only these.
        $pause = self::hours(null, ['kind' => 'closed', 'from_date' => '2027-05-10', 'until_date' => '2027-05-10', 'opens' => '10:00', 'closes' => '10:30']);
        $this->assertSame(['09:00', '10:30', '11:00'], $this->times($offer, '2027-05-10', 1));
        self::hours($offer, ['is_exception' => true, 'from_date' => '2027-05-10', 'until_date' => '2027-05-10', 'opens' => '09:30', 'closes' => '11:30', 'every_minutes' => 30]);
        $this->assertSame(['10:30'], $this->times($offer, '2027-05-10', 1));
        $pause->update(['opens' => null, 'closes' => null]);
        $this->assertSame([], $this->times($offer, '2027-05-10', 1));
        $this->assertSame(['09:00', '09:30', '10:00', '10:30', '11:00'], $this->times($offer, '2027-05-11', 1));
    }

    public function test_it_begins_neither_too_soon_nor_too_late(): void
    {
        $dinner = self::dinner(['lead_minutes' => 60, 'horizon_days' => 30]);
        $this->travelTo(self::rome('2027-06-19 18:30'));

        $this->assertSame(['19:30', '20:00', '20:30', '21:00', '21:30'], $this->times($dinner, '2027-06-19', 2));
        $this->assertRefused('late', fn () => self::take($dinner, '2027-06-19 19:00'));
        $this->assertSame(BookingStatus::Confirmed, self::take($dinner, '2027-06-19 19:30')->status);
        $this->assertNotSame([], $this->times($dinner, '2027-07-18', 2));
        $this->assertRefused('early', fn () => self::take($dinner, '2027-07-20 20:00'));
        $this->assertRefused('closed', fn () => self::take($dinner, '2027-06-19 20:10'));
        $this->assertRefused('closed', fn () => Availability::find($dinner, '2027-06-19', 2, 1));
    }

    public function test_the_first_price_that_matches_counts_and_a_missing_one_is_never_zero(): void
    {
        $rooms = self::rooms(['min_units' => 1, 'max_units' => 5]);
        $rooms->prices()->delete();
        $rooms->prices()->createMany([
            ['position' => 0, 'from_date' => '2027-06-01', 'until_date' => '2027-06-10', 'min_units' => 3, 'amount' => 9000, 'per' => 'unit'],
            ['position' => 1, 'from_date' => '2027-06-01', 'until_date' => '2027-06-10', 'amount' => 3000, 'per' => 'person_unit'],
            ['position' => 2, 'from_date' => '2027-06-11', 'until_date' => '2027-06-12', 'amount' => 20000, 'per' => 'booking'],
        ]);

        $this->assertSame([27000, 12000, 20000, 26000], array_map(fn (array $stay): ?int => $this->price($rooms, ...$stay)?->total, [['2027-06-01', 3], ['2027-06-01', 2], ['2027-06-11', 2], ['2027-06-10', 2]]));
        $this->assertNull($this->price($rooms, '2027-06-12', 2));
        $this->assertRefused('price', fn () => self::take($rooms, '2027-06-12', 2, 2));

        $court = self::offer('court', ['unit_minutes' => 60, 'max_units' => 3, 'max_people' => 4], [['name' => 'Court']], [
            ['from_time' => '18:00', 'until_time' => '22:00', 'amount' => 2500, 'per' => 'unit'], ['from_time' => '22:00', 'until_time' => '06:00', 'amount' => 1000, 'per' => 'unit'], ['amount' => 1500, 'per' => 'unit'],
        ]);
        // The start decides for all units.
        $this->assertSame([3000, 5000, 2000, 1000], array_map(fn (array $slot): ?int => Quote::of($court, $court->resources->sole(), Start::of($court, self::rome("2027-06-01 $slot[0]"), $slot[1]), 2)?->total, [['17:00', 2], ['18:00', 2], ['22:00', 2], ['05:00', 1]]));
    }

    public function test_a_deposit_is_at_least_what_a_payment_service_takes_and_at_most_the_total(): void
    {
        foreach ([[['deposit_percent' => 30], 10000, 3000], [['deposit_percent' => 1], 1000, 50], [['deposit_amount' => 5000], 10000, 5000], [['deposit_amount' => 5000], 2000, 2000], [['deposit_percent' => 50], 0, 0], [['deposit_percent' => 33], 101, 50]] as [$deposit, $amount, $due]) {
            $offer = self::offer('offer-'.uniqid(), ['unit_minutes' => 60, 'payment' => 'deposit', ...$deposit], [['name' => 'One']], [['amount' => $amount, 'per' => 'booking']]);
            $this->assertSame($due, Quote::of($offer, $offer->resources->sole(), Start::of($offer, self::rome('2027-06-01 10:00'), 1), 1)?->due);
        }
    }

    public function test_the_peak_is_what_one_gets_by_looking_at_every_moment(): void
    {
        mt_srand(1);

        for ($round = 0; $round < 2000; $round++) {
            $taken = array_map(function (): array {
                $from = mt_rand(0, 20);

                return [$from, $from + mt_rand(1, 8), mt_rand(1, 5)];
            }, range(1, mt_rand(1, 8)));
            [$from, $until] = [$at = mt_rand(0, 20), $at + mt_rand(1, 10)];
            $highest = max(array_map(fn (int $moment): int => array_sum(array_map(fn (array $row): int => $row[0] <= $moment && $moment < $row[1] ? $row[2] : 0, $taken)), range($from, $until - 1)));

            $this->assertSame($highest, Availability::peak($taken, $from, $until), (string) json_encode([$taken, $from, $until]));
        }
    }

    public function test_the_zone_is_that_of_the_resource(): void
    {
        $offer = self::offer('surf', ['unit_minutes' => 60], [['name' => 'Beach', 'timezone' => 'Europe/Lisbon']], [['amount' => 0, 'per' => 'booking']]);
        self::hours($offer, ['opens' => '09:00', 'closes' => '10:00']);
        $start = Availability::starts($offer, CarbonImmutable::parse('2027-05-10', 'UTC'), CarbonImmutable::parse('2027-05-11', 'UTC'), 1, 1)[0];

        $this->assertSame(['2027-05-10T08:00:00Z', 'Europe/Lisbon'], [$start->key($offer), $start->timezone]);
        $this->assertSame(['09:00', '10:00', 'Europe/Lisbon'], [($booking = self::take($offer, $start->startsAt, 1))->starts_local, $booking->ends_local, $booking->timezone]);
    }

    public function test_a_month_of_fifty_resources_is_read_with_the_same_few_queries(): void
    {
        $offer = self::offer('desk', ['unit_minutes' => 60], array_map(fn (int $desk): array => ['name' => "Desk $desk"], range(1, 50)), [['amount' => 0, 'per' => 'booking']]);
        self::hours($offer, ['opens' => '09:00', 'closes' => '18:00']);
        ScheduleRow::query()->insert($offer->resources->map(fn (BookingResource $desk): array => ['kind' => 'hours', 'resource_id' => $desk->id, 'opens' => '08:00', 'closes' => '20:00'])->all());
        $offer->load('resources');
        $queries = 0;
        $offer->getConnection()->listen(function () use (&$queries): void {
            $queries++;
        });

        $this->assertCount(30 * 9, Availability::starts($offer, self::rome('2027-04-01 00:00'), self::rome('2027-05-01 00:00'), 1, 1));
        $this->assertLessThanOrEqual(5, $queries);
    }

    /**
     * The free times of a day, on the clock of Rome.
     *
     * @return list<string>
     */
    private function times(Offer $offer, string $date, int $people, ?BookingResource $resource = null): array
    {
        $free = array_filter(Availability::starts($offer->refresh(), self::rome("$date 00:00"), self::rome(Clock::addDays($date, 1).' 00:00'), $people, 1, $resource), fn (Start $start): bool => $start->isFree());

        return array_values(array_map(fn (Start $start): string => Clock::time($start->startsAt, 'Europe/Rome'), $free));
    }

    private function price(Offer $rooms, string $date, int $nights): ?Quote
    {
        $rooms->refresh();

        return Quote::of($rooms, $rooms->resources[0], Start::of($rooms, $date, $nights), 2);
    }
}
