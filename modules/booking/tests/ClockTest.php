<?php

namespace Narvi\Booking\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Narvi\Booking\Availability\Availability;
use Narvi\Booking\Availability\Clock;
use Narvi\Booking\Availability\Start;
use Narvi\Booking\Offers\Offer;

require_once __DIR__.'/BookingTestCase.php';

/**
 * What happens on the two nights of 2027 in which the clocks of Rome change: 28 March, without 02:00 to 03:00, and 31 October, with 02:00 to 03:00 twice.
 */
class ClockTest extends BookingTestCase
{
    public function test_a_local_time_is_none_one_or_two_instants(): void
    {
        foreach ([
            '2027-03-28 01:59' => ['2027-03-28T00:59:00Z'],
            '2027-03-28 02:00' => [],
            '2027-03-28 02:30' => [],
            '2027-03-28 03:00' => ['2027-03-28T01:00:00Z'],
            '2027-10-31 01:59' => ['2027-10-30T23:59:00Z'],
            '2027-10-31 02:00' => ['2027-10-31T00:00:00Z', '2027-10-31T01:00:00Z'],
            '2027-10-31 02:30' => ['2027-10-31T00:30:00Z', '2027-10-31T01:30:00Z'],
            '2027-10-31 03:00' => ['2027-10-31T02:00:00Z'],
            '2027-06-24 15:00' => ['2027-06-24T13:00:00Z'],
        ] as $local => $instants) {
            $this->assertSame($instants, self::iso(Clock::instants(substr($local, 0, 10), substr($local, 11), 'Europe/Rome')), $local);
        }
    }

    public function test_it_agrees_with_looking_at_every_quarter_of_an_hour(): void
    {
        // Lord Howe moves by half an hour, Havana at midnight, Kathmandu never, and 2045 is after what the tables of the zones list.
        foreach ([['Europe/Rome', '2027-03-27'], ['Europe/Rome', '2045-10-28'], ['America/New_York', '2027-11-06'], ['Australia/Lord_Howe', '2027-04-03'], ['Australia/Lord_Howe', '2027-10-02'], ['America/Havana', '2027-03-13'], ['America/Havana', '2027-11-06'], ['Asia/Kathmandu', '2027-05-01'], ['UTC', '2027-05-01']] as [$zone, $first]) {
            $seen = [];

            for ($at = CarbonImmutable::parse($first, 'UTC')->subDay(), $end = $at->addDays(5); $at < $end; $at = $at->addMinutes(15)) {
                $seen[$at->setTimezone($zone)->format('Y-m-d H:i')][] = $at->toIso8601ZuluString();
            }

            foreach (Clock::dates($first, Clock::addDays($first, 2)) as $date) {
                for ($minute = 0; $minute < 1440; $minute += 15) {
                    $time = sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
                    $this->assertSame($seen["$date $time"] ?? [], self::iso(Clock::instants($date, $time, $zone)), "$zone $date $time");
                }
            }
        }
    }

    public function test_what_opens_in_the_missing_hour_opens_after_it_and_what_closes_in_the_double_hour_closes_the_second_time(): void
    {
        $this->assertSame('2027-03-28T01:00:00Z', Clock::opening('2027-03-28', '02:30', 'Europe/Rome')->toIso8601ZuluString());
        $this->assertSame('2027-03-28T01:00:00Z', Clock::closing('2027-03-28', '02:30', 'Europe/Rome')->toIso8601ZuluString());
        $this->assertSame('2027-10-31T00:30:00Z', Clock::opening('2027-10-31', '02:30', 'Europe/Rome')->toIso8601ZuluString());
        $this->assertSame('2027-10-31T01:30:00Z', Clock::closing('2027-10-31', '02:30', 'Europe/Rome')->toIso8601ZuluString());
    }

    public function test_a_bar_that_is_open_over_the_change_has_six_hours_in_spring_and_eight_in_autumn(): void
    {
        $bar = self::offer('table', ['unit_minutes' => 60], [['name' => 'Bar', 'capacity' => 5]], [['amount' => 0, 'per' => 'booking']]);
        self::hours($bar, ['opens' => '22:00', 'closes' => '05:00']);

        $this->assertSame(['22:00', '23:00', '00:00', '01:00', '03:00', '04:00'], $this->labels($bar, '2027-03-27 12:00', '2027-03-28 12:00'));
        $this->assertSame(['22:00', '23:00', '00:00', '01:00', '02:00 (UTC+2)', '02:00 (UTC+1)', '03:00', '04:00'], $this->labels($bar, '2027-10-30 12:00', '2027-10-31 12:00'));

        // Both can be sold, and the form says which one it means.
        $first = self::take($bar, CarbonImmutable::parse('2027-10-31T00:00:00Z'), 1);
        $second = self::take($bar, CarbonImmutable::parse('2027-10-31T01:00:00Z'), 1);
        $this->assertSame([['02:00', '02:00'], ['02:00', '03:00']], [[$first->starts_local, $first->ends_local], [$second->starts_local, $second->ends_local]]);
        $this->assertSame(3600, $second->starts_at->getTimestamp() - $first->starts_at->getTimestamp());
    }

    public function test_a_session_at_a_time_that_is_skipped_is_not_offered_and_at_one_that_comes_twice_it_is_once(): void
    {
        $tour = self::offer('night-tour', ['unit_minutes' => 60], [['name' => 'Anna']], [['amount' => 0, 'per' => 'booking']]);
        self::hours($tour, ['kind' => 'start', 'opens' => '02:30']);

        $this->assertSame(['2027-03-27T01:30:00Z', '2027-03-29T00:30:00Z'], $this->instants($tour, '2027-03-27 00:00', '2027-03-30 00:00'));
        $this->assertSame(['2027-10-30T00:30:00Z', '2027-10-31T00:30:00Z', '2027-11-01T01:30:00Z'], $this->instants($tour, '2027-10-30 00:00', '2027-11-02 00:00'));
    }

    public function test_a_night_is_one_night_whatever_its_hours(): void
    {
        $rooms = self::rooms(['min_units' => 1]);

        foreach (['2027-06-24' => 19, '2027-03-27' => 18, '2027-10-30' => 20] as $date => $hours) {
            $start = Start::of($rooms, $date, 1);
            $this->assertSame($hours * 3600, $start->endsAt->getTimestamp() - $start->startsAt->getTimestamp());
            $this->assertSame([$date, Clock::addDays($date, 1)], [$start->firstDate, $start->lastDate]);
        }
    }

    public function test_a_tour_over_the_change_lasts_its_real_minutes(): void
    {
        $tour = self::offer('night-tour', ['unit_minutes' => 180], [['name' => 'Anna']], [['amount' => 0, 'per' => 'booking']]);
        self::hours($tour, ['kind' => 'start', 'opens' => '01:00']);
        $booking = self::take($tour, '2027-03-28 01:00', 1);

        $this->assertSame(['01:00', '05:00', 3 * 3600], [$booking->starts_local, $booking->ends_local, $booking->ends_at->getTimestamp() - $booking->starts_at->getTimestamp()]);
    }

    public function test_free_until_so_many_hours_before_are_real_hours(): void
    {
        $tour = self::offer('tour', ['unit_minutes' => 60, 'cancellation' => [['hours' => 48, 'percent' => 100]]], [['name' => 'Anna']], [['amount' => 0, 'per' => 'booking']]);

        $this->assertSame('2027-03-26T09:00:00Z', self::take($tour, '2027-03-28 11:00', 1)->cancellation[0]['until']);
        $this->assertSame('10:00', Clock::time(CarbonImmutable::parse('2027-03-26T09:00:00Z'), 'Europe/Rome'));
    }

    public function test_no_code_adds_time_to_a_local_clock(): void
    {
        foreach (File::allFiles(__DIR__.'/../src') as $file) {
            $this->assertDoesNotMatchRegularExpression('/(->|::)(modify|setTime|setHours?|setHour|addRealMinutes)\(|DateInterval|strtotime\([\'"]\+/', $file->getContents(), $file->getFilename());
        }
    }

    /**
     * @return list<string>
     */
    private function labels(Offer $offer, string $from, string $until): array
    {
        return array_map(fn (Start $start): string => Clock::label($start->startsAt, 'Europe/Rome'), Availability::starts($offer, self::rome($from), self::rome($until), 1, 1));
    }

    /**
     * @return list<string>
     */
    private function instants(Offer $offer, string $from, string $until): array
    {
        return array_map(fn (Start $start): string => $start->key($offer), Availability::starts($offer, self::rome($from), self::rome($until), 1, 1));
    }

    /**
     * @param  list<CarbonImmutable>  $instants
     * @return list<string>
     */
    private static function iso(array $instants): array
    {
        return array_map(fn (CarbonImmutable $at): string => $at->toIso8601ZuluString(), $instants);
    }
}
