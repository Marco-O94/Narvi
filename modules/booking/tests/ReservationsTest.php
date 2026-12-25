<?php

namespace Narvi\Booking\Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use LogicException;
use Narvi\Booking\Availability\Availability;
use Narvi\Booking\Availability\Clock;
use Narvi\Booking\Availability\Start;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Refused;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingChanged;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Booking\Reservations\Cancelling;
use Narvi\Booking\Reservations\Holds;
use Narvi\Booking\Reservations\Occupancy;
use Narvi\Booking\Reservations\Reservations;
use Narvi\Booking\Reservations\Wanted;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\Tests\PretendProvider;

require_once __DIR__.'/BookingTestCase.php';

class ReservationsTest extends BookingTestCase
{
    public function test_a_hold_takes_its_place_until_its_last_instant_without_any_job(): void
    {
        $tour = self::tour(['max_people' => 20]);
        $booking = self::take($tour, '2027-06-26 10:00', 20);
        $this->assertSame([BookingStatus::Pending, null, 'waiting', PaymentStatus::Open], [$booking->status, $booking->number, $booking->money(), $booking->payments->sole()->status]);
        $ends = $booking->occupancies->sole()->expires_at;
        $this->assertTrue($ends?->equalTo(now()->addMinutes(45)) === true && $booking->hold_until?->equalTo($ends) === true);

        $this->travelTo($ends->subSecond());
        $this->assertRefused('full', fn () => self::take($tour, '2027-06-26 10:00', 1));

        $this->travelTo($ends);
        $this->assertSame(BookingStatus::Pending, self::take($tour, '2027-06-26 10:00', 20)->status);
        $this->assertSame(BookingStatus::Pending, $booking->refresh()->status);

        // The schedule only tidies up behind it, and closes the page.
        Holds::run();
        $this->assertSame([BookingStatus::Expired, 0, ['placed', 'expired']], [$booking->refresh()->status, $booking->occupancies()->count(), self::story($booking)]);
        $this->assertSame(PaymentStatus::Expired, $booking->payments()->sole()->status);
        $this->assertContains('close', PretendProvider::$calls);
        $this->assertSame(1, Occupancy::query()->count());
    }

    public function test_it_books_only_what_the_visitor_saw(): void
    {
        $tour = self::tour();
        $wanted = self::wanted($tour, '2027-06-26 10:00');
        $tour->prices()->update(['amount' => 1]);
        $this->assertRefused('changed', fn () => Reservations::take($wanted));

        $this->assertRefused('changed', fn () => self::take($tour, '2027-06-26 10:00', values: ['seen' => null]));
        $this->assertRefused('amount', fn () => self::take($tour, '2027-06-26 10:00'));
        $tour->prices()->update(['amount' => 1000]);
        $this->assertRefused('payment', fn () => self::take($tour, '2027-06-26 10:00', values: ['provider' => null]));

        $wanted = self::wanted($tour, '2027-06-26 10:00');
        $tour->update(['published_at' => null]);
        $this->assertRefused('gone', fn () => Reservations::take($wanted));
        $this->assertSame(0, Booking::query()->count());
    }

    public function test_who_saw_a_table_gets_another_like_it_and_who_chose_a_person_does_not(): void
    {
        $dinner = self::dinner();
        [$one, $two] = [self::wanted($dinner, '2027-06-19 20:00'), self::wanted($dinner, '2027-06-19 20:00')];
        $this->assertSame([['Table 1'], ['Table 2']], [array_values(Reservations::take($one)->resource_names), array_values(Reservations::take($two)->resource_names)]);

        $consultation = self::consultation();
        $rossi = $consultation->resources[0]->id;
        [$one, $two] = [self::wanted($consultation, '2027-05-10 09:00', 1, values: ['resource' => $rossi]), self::wanted($consultation, '2027-05-10 09:00', 1, values: ['resource' => $rossi])];
        Reservations::take($one);
        $this->assertRefused('full', fn () => Reservations::take($two));

        try {
            Reservations::take($two);
        } catch (Refused $refused) {
            $this->assertSame(['10:00', '10:15'], array_map(fn ($start): string => Clock::time($start->startsAt, 'Europe/Rome'), array_slice($refused->near, 0, 2)));
        }
    }

    public function test_the_same_form_twice_makes_one_booking(): void
    {
        $tour = self::tour();
        $values = ['formKey' => 'form-1', 'email' => 'anna@example.com'];
        $first = self::take($tour, '2027-06-26 10:00', values: $values);
        // Also when the browser remembers the booking of the first click.
        $second = self::take($tour, '2027-06-26 10:00', values: [...$values, 'former' => $first]);

        $this->assertTrue($second->is($first));
        $this->assertSame([1, 1, BookingStatus::Pending], [Booking::query()->count(), $first->payments()->count(), $second->status]);
        $this->assertRefused('changed', fn () => self::take($tour, '2027-06-26 10:00', 3, values: $values));

        // Another form of the same browser gives the first one up, and its place.
        $third = self::take($tour, '2027-06-26 10:00', values: ['formKey' => 'form-2', 'former' => $first]);
        $this->assertSame([BookingStatus::Cancelled, 2], [$first->refresh()->status, (int) Occupancy::query()->sum('units')]);

        // While nobody knows whether the first one is being paid, there is no second one.
        PretendProvider::$isDown = true;
        $this->assertRefused('busy', fn () => self::take($tour, '2027-06-26 10:00', values: ['formKey' => 'form-3', 'former' => $third]));
        $this->assertSame(BookingStatus::Pending, $third->refresh()->status);
    }

    public function test_an_email_can_hold_three_places_at_a_time(): void
    {
        $tour = self::tour();

        foreach (['Anna@example.com', 'anna@example.com ', 'anna@example.com'] as $email) {
            self::take($tour, '2027-06-26 10:00', values: ['email' => $email]);
        }

        $this->assertRefused('many', fn () => self::take($tour, '2027-06-26 10:00', values: ['email' => 'anna@example.com']));
        $this->travel(46)->minutes();
        $this->assertSame(BookingStatus::Pending, self::take($tour, '2027-06-26 10:00', values: ['email' => 'anna@example.com'])->status);
    }

    public function test_a_person_goes_beyond_the_hours_and_the_limits_and_never_beyond_the_capacity(): void
    {
        $dinner = self::dinner();
        $table = BookingResource::query()->where('name', 'Table 8')->sole();
        $byHand = fn (array $values): Booking => Reservations::take(new Wanted(...['offer' => $dinner->id, 'when' => self::rome('2027-06-21 13:00'), 'people' => 6, 'units' => 1, 'language' => 'it', 'isByHand' => true, 'name' => 'Rossi', ...$values]));

        $this->assertRefused('people', fn () => $byHand([]));
        $this->assertRefused('closed', fn () => $byHand(['people' => 2]));
        $booking = $byHand(['isBeyond' => true, 'resource' => $table->id]);
        $this->assertSame([BookingStatus::Confirmed, 'panel', 6, ['Table 8'], null], [$booking->status, $booking->source, $booking->people, array_values($booking->resource_names), $booking->email]);
        $this->assertRefused('full', fn () => $byHand(['isBeyond' => true, 'resource' => $table->id]));

        // Asked to pay until a day, and the place waits as long. Nobody chose a payment service yet.
        $tour = self::tour();
        $asked = Reservations::take(new Wanted($tour->id, self::rome('2027-06-26 10:00'), 2, 1, 'en', isByHand: true, payUntil: now()->addDays(3)));
        $this->assertSame([BookingStatus::Pending, 5000, 0], [$asked->status, $asked->due_now, $asked->payments()->count()]);
        $this->assertTrue($asked->occupancies->sole()->expires_at?->equalTo(now()->addDays(3)) === true);
        // Confirmed by hand, nothing is due online.
        $this->assertSame([BookingStatus::Confirmed, 0, 'on_arrival'], [($sure = Reservations::take(new Wanted($tour->id, self::rome('2027-06-26 10:00'), 2, 1, 'en', isByHand: true)))->status, $sure->due_now, $sure->money()]);
    }

    public function test_a_person_moves_a_booking_to_another_time_or_room(): void
    {
        $rooms = self::rooms();
        $booking = self::pay(self::take($rooms, '2027-06-24', 2, 3));
        $other = self::pay(self::take($rooms, '2027-07-01', 2, 2));

        $moved = Reservations::move($booking, '2027-06-25');
        $this->assertSame(['2027-06-25', '2027-06-28', 34000, ['Room 1']], [$moved->first_date, $moved->last_date, $moved->total, array_values($moved->resource_names)]);
        $this->assertSame(['2027-06-22T13:00:00Z', '2027-06-24T13:00:00Z'], array_column($moved->cancellation, 'until'));
        $this->assertSame(['placed', 'confirmed', 'moved'], self::story($moved));

        // It takes the room that is free, and stays where it is when the wanted one is not.
        $this->assertSame(['Room 2'], array_values(Reservations::move($booking, '2027-07-01')->resource_names));
        $this->assertRefused('full', fn () => Reservations::move($booking, '2027-07-01', $other->occupancies->sole()->resource_id));
        $this->assertSame([['Room 2'], 1], [array_values($booking->refresh()->resource_names), $booking->occupancies()->count()]);
        $this->assertRefused('closed', fn () => Reservations::move($booking, '2027-12-24'));
        $this->assertSame('2027-12-24', Reservations::move($booking, '2027-12-24', isBeyond: true)->first_date);

        Cancelling::cancel($booking, isByVisitor: false);
        $this->assertRefused('ended', fn () => Reservations::move($booking, '2027-07-10'));
    }

    public function test_a_person_gives_a_party_two_tables(): void
    {
        $dinner = self::dinner();
        $tables = BookingResource::query()->orderBy('id')->pluck('id', 'name');
        $booking = self::take($dinner, '2027-06-19 20:00');
        self::take($dinner, '2027-06-19 20:00');

        $this->assertRefused('full', fn () => Reservations::assign($booking, [$tables['Table 1'], $tables['Table 2']]));
        $this->assertSame(['Table 7', 'Table 8'], array_values(Reservations::assign($booking, [$tables['Table 7'], $tables['Table 8']])->resource_names));
        $this->assertSame(['Table 1'], array_values(self::take($dinner, '2027-06-19 20:00')->resource_names));

        BookingResource::query()->whereKey($tables['Table 6'])->update(['is_active' => false]);
        $this->assertRefused('resource', fn () => Reservations::assign($booking, [$tables['Table 6']]));
        BookingResource::query()->whereKey($tables['Table 6'])->update(['is_active' => true, 'timezone' => 'Europe/Lisbon']);
        $this->assertRefused('resource', fn () => Reservations::assign($booking, [$tables['Table 6']]));
    }

    public function test_what_is_over_is_completed_and_a_state_goes_only_where_it_can(): void
    {
        $dinner = self::dinner();
        $booking = self::take($dinner, '2027-06-19 20:00');
        $this->travelTo(self::rome('2027-06-19 21:59'));
        Reservations::complete();
        $this->assertSame(BookingStatus::Confirmed, $booking->refresh()->status);
        $this->travelTo(self::rome('2027-06-19 22:00'));
        Reservations::complete();
        $this->assertSame([BookingStatus::Completed, 1], [$booking->refresh()->status, $booking->occupancies()->count()]);

        $this->expectException(LogicException::class);
        $booking->move(BookingStatus::Cancelled);
    }

    public function test_nothing_is_ever_above_the_capacity_whatever_people_do(): void
    {
        mt_srand(7);
        $tour = self::offer('tour', ['unit_minutes' => 60, 'max_units' => 3, 'max_people' => 6, 'takes' => 'people', 'payment' => 'full', 'buffer_after' => 15], [['name' => 'Boat', 'capacity' => 10], ['name' => 'Bus', 'capacity' => 7]], [['amount' => 1000, 'per' => 'person']]);
        self::hours($tour, ['opens' => '08:00', 'closes' => '20:00', 'every_minutes' => 30]);
        $lesson = self::offer('lesson', ['unit_minutes' => 90, 'max_people' => 4, 'takes' => 'people'], [['name' => 'Anna', 'capacity' => 5, 'shares' => 'same']], [['amount' => 0, 'per' => 'booking']]);
        $lesson->resources()->attach($tour->resources[1]->id, ['position' => 1]);
        self::hours($lesson, ['opens' => '08:00', 'closes' => '20:00', 'every_minutes' => 30]);
        $done = array_fill_keys(['take', 'move', 'cancel', 'pay', 'wait', 'refused'], 0);

        for ($step = 0; $step < 150; $step++) {
            $offer = mt_rand(0, 1) === 0 ? $tour : $lesson;
            $at = self::rome('2027-06-19 '.sprintf('%02d:%02d', mt_rand(8, 13), 30 * mt_rand(0, 1)));
            $booking = Booking::query()->orderBy('id')->skip(mt_rand(0, max(0, Booking::query()->count() - 1)))->first();
            $what = ['take', 'take', 'take', 'move', 'cancel', 'pay', 'wait'][mt_rand(0, 6)];

            try {
                match (true) {
                    $what === 'take' => self::take($offer, $at, mt_rand(1, 4), $offer->is($tour) ? mt_rand(1, 3) : 1),
                    $what === 'wait' => $this->travel(20)->minutes(),
                    $booking === null => null,
                    $what === 'move' => Reservations::move($booking, $at),
                    $what === 'cancel' => Cancelling::cancel($booking, isByVisitor: true),
                    default => $booking->payments()->exists() ? self::pay($booking) : null,
                };
                $done[$what]++;
            } catch (Refused) {
                $done['refused']++;
            }

            // The provider goes on with a page on which nobody paid yet.
            PretendProvider::reset();
            $this->assertCapacity("Step $step, $what");
        }

        $this->assertGreaterThan(5, min($done), (string) json_encode($done));

        // Every place belongs to a booking that has one.
        $this->assertSame(0, DB::table('booking_occupancies as o')->join('booking_bookings as b', 'b.id', '=', 'o.booking_id')->whereIn('b.status', ['cancelled', 'expired'])->count());
        $this->assertSame(0, Booking::query()->where('status', BookingStatus::Confirmed)->whereDoesntHave('occupancies', fn ($query) => $query->whereNull('expires_at'))->count());
    }

    public function test_each_change_is_said_once_inside_its_transaction(): void
    {
        $said = [];
        Event::listen(function (BookingChanged $event) use (&$said): void {
            $said[] = $event->what;
            $this->assertGreaterThan(1, DB::transactionLevel());
        });
        $booking = self::take(self::dinner(), '2027-06-19 20:00');
        Cancelling::cancel($booking, isByVisitor: true);

        $this->assertSame(['placed', 'confirmed', 'cancelled'], $said);
        // A form that somebody opened before knows that it is old.
        $this->assertSame(4, $booking->refresh()->revision);
    }

    public function test_a_whole_day_is_a_day_of_the_clock_also_when_it_has_23_or_25_hours(): void
    {
        $parking = self::offer('parking', ['unit_minutes' => 1440, 'max_units' => 3, 'max_people' => 2], [['name' => 'Place 1']], [['amount' => 1000, 'per' => 'unit']]);
        $on = fn (string $date): array => Availability::starts($parking, Clock::opening($date, '00:00', 'Europe/Rome'), Clock::opening(Clock::addDays($date, 1), '00:00', 'Europe/Rome'), 2, 1);

        foreach (['2027-03-28' => 23, '2027-10-31' => 25] as $date => $hours) {
            $booking = self::take($parking, "$date 00:00");
            $this->assertSame([$hours, '00:00', '00:00', Clock::addDays($date, 1)], [(int) $booking->starts_at->diffInHours($booking->ends_at), $booking->starts_local, $booking->ends_local, $booking->last_date]);
            $this->assertCount(1, $on($date));
            $this->assertFalse($on($date)[0]->isFree());
            // The days around it are free, and each has one start.
            foreach ([-1, 1] as $days) {
                $this->assertSame([true], array_map(fn (Start $start): bool => $start->isFree(), $on(Clock::addDays($date, $days))));
            }
        }

        // Three days across the change, moved there by a person.
        $long = Reservations::move(self::take($parking, '2027-06-01 00:00', units: 3), self::rome('2028-10-28 00:00'), isBeyond: true);
        $this->assertSame(['2028-10-31', '00:00', 73], [$long->last_date, $long->ends_local, (int) $long->starts_at->diffInHours($long->ends_at)]);
    }

    public function test_one_that_is_moved_keeps_its_length_when_the_offer_has_another_by_now(): void
    {
        $court = self::offer('court', ['unit_minutes' => 120, 'max_people' => 2], [['name' => 'Court 1'], ['name' => 'Court 2']], [['amount' => 0, 'per' => 'booking']]);
        self::hours($court, ['opens' => '10:00', 'closes' => '20:00']);
        $booking = self::take($court, '2027-06-01 10:00');
        $court->update(['unit_minutes' => 60]);

        $moved = Reservations::move($booking, self::rome('2027-06-01 15:00'));
        $this->assertSame(['15:00', '17:00'], [$moved->starts_local, $moved->ends_local]);
        $this->assertSame(120, (int) $moved->occupancies->sole()->from_at->diffInMinutes($moved->occupancies->sole()->until_at));
        // The last hour is long enough for a new booking, and not for this one.
        $this->assertRefused('closed', fn () => Reservations::move($booking, self::rome('2027-06-01 19:00')));
        $this->assertSame('20:00', self::take($court, '2027-06-01 19:00')->ends_local);
    }

    public function test_a_place_that_a_person_gave_is_not_changed_for_another(): void
    {
        $rooms = self::rooms();
        $booking = self::take($rooms, '2027-06-24', 2, 2);
        $second = $rooms->resources[1];
        $booking = Reservations::assign($booking, [$second->id]);
        $this->travel(46)->minutes();
        self::take($rooms, '2027-06-24', 2, 2, ['isByHand' => true, 'provider' => null, 'resource' => $second->id]);
        $late = self::pay($booking);
        $this->assertSame([BookingStatus::Expired, 'no_place'], [$late->status, $late->problem]);
    }

    public function test_an_email_can_have_five_bookings_for_which_nothing_was_paid(): void
    {
        $dinner = self::dinner();
        $times = ['2027-06-01', '2027-06-02', '2027-06-03', '2027-06-04', '2027-06-05', '2027-06-06'];
        $mine = ['email' => 'anna@example.com'];

        foreach (array_slice($times, 0, 5) as $date) {
            $this->assertSame(BookingStatus::Confirmed, self::take($dinner, "$date 20:00", values: $mine)->status);
        }

        $this->assertRefused('many', fn () => self::take($dinner, '2027-06-06 20:00', values: ['email' => 'Anna@Example.com']));
        $this->assertSame(BookingStatus::Confirmed, self::take($dinner, '2027-06-06 20:00', values: ['email' => 'mario@example.com'])->status);
        // A person at the telephone knows who calls, and what is over counts no more.
        $this->assertSame(BookingStatus::Confirmed, self::take($dinner, '2027-06-06 20:00', values: [...$mine, 'isByHand' => true])->status);
        $this->travelTo('2027-06-02 10:00:00');
        $this->assertSame(BookingStatus::Confirmed, self::take($dinner, '2027-06-06 20:00', values: $mine)->status);
    }

    /**
     * Counted minute by minute from the rows, and not with the code of the module.
     */
    private function assertCapacity(string $when): void
    {
        foreach (BookingResource::query()->get() as $resource) {
            $rows = Occupancy::query()->where('resource_id', $resource->id)->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->get();

            foreach ($rows as $row) {
                $there = $rows->filter(fn (Occupancy $one): bool => $one->from_at <= $row->from_at && $one->until_at > $row->from_at);
                $this->assertLessThanOrEqual($resource->capacity, $there->sum('units'), "$when: $resource->name");

                if ($resource->shares === 'same') {
                    $this->assertCount(1, $there->unique(fn (Occupancy $one): string => "$one->offer_id $one->starts_at"), "$when: $resource->name");
                }
            }
        }
    }
}
