<?php

namespace Narvi\Booking\Tests;

use App\Events\EventConfirmed;
use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Narvi\Booking\Calendars\Busy;
use Narvi\Booking\Calendars\Calendar;
use Narvi\Booking\Calendars\Calendars;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Refused;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Booking\Reservations\Cancelling;
use Narvi\Booking\Reservations\Holds;
use Narvi\Booking\Reservations\Occupancy;
use Narvi\Booking\Reservations\Requests;
use Narvi\Booking\Reservations\Reservations;
use Narvi\Core\Modules\Modules;
use Narvi\Payments\Providers;
use Narvi\Payments\SeenStatus;
use Narvi\Payments\Tests\PretendProvider;
use Tests\AtOnce;

require_once __DIR__.'/BookingTestCase.php';

/**
 * What several processes do at the same moment, each with its own connection and with real locks.
 */
class BookingsAtOnceTest extends BookingTestCase
{
    use AtOnce;

    protected function setUp(): void
    {
        parent::setUp();
        PretendProvider::$level = 0;
    }

    public function test_the_last_room_is_booked_once(): void
    {
        $rooms = self::rooms();
        $rooms->resources()->detach(BookingResource::query()->where('name', '!=', 'Room 1')->pluck('id')->all());

        $answers = $this->atOnce('taking', array_fill(0, 2, [$rooms->id, '2027-06-24', 2, 2]));
        sort($answers);
        $this->assertSame(['full', 'pending'], $answers);
        $this->assertSame([1, 1, 1], [Booking::query()->count(), Occupancy::query()->count(), DB::table('booking_payments')->count()]);
    }

    public function test_twenty_places_take_six_of_twenty_parties_of_three(): void
    {
        $tour = self::tour();

        $answers = array_count_values($this->atOnce('taking', array_fill(0, 20, [$tour->id, '2027-06-26 10:00', 3, 1])));
        ksort($answers);
        $this->assertSame(['full' => 14, 'pending' => 6], $answers);
        $this->assertSame(18, (int) Occupancy::query()->sum('units'));
    }

    public function test_two_requests_at_once_for_the_last_room_are_one_and_two_answers_too(): void
    {
        $rooms = self::rooms(['by_request' => true]);
        $rooms->resources()->detach(BookingResource::query()->where('name', '!=', 'Room 1')->pluck('id')->all());

        $answers = $this->atOnce('taking', array_fill(0, 4, [$rooms->id, '2027-06-24', 2, 2]));
        sort($answers);
        $this->assertSame(['full', 'full', 'full', 'requested'], $answers);
        $this->assertSame([1, 1, 0], [Booking::query()->count(), Occupancy::query()->count(), DB::table('booking_payments')->count()]);

        // A yes, a no and the visitor who takes it back: one of them counts.
        $booking = Booking::query()->sole();
        $answers = $this->atOnce('either', [['accept', $booking->id, 0], ['refuse', $booking->id, 0], ['accept', $booking->id, 0]]);
        $status = $booking->refresh()->status;
        $this->assertContains($status, [BookingStatus::Pending, BookingStatus::Refused]);
        sort($answers);
        $this->assertSame(['ended', 'ended', $status->value], $answers);
        $this->assertSame($status === BookingStatus::Pending ? 1 : 0, $booking->occupancies()->count());
    }

    public function test_two_offers_that_share_two_resources_in_another_order_neither_overbook_nor_wait_for_each_other(): void
    {
        $one = self::offer('one', ['unit_minutes' => 60], [['name' => 'A'], ['name' => 'B']], [['amount' => 0, 'per' => 'booking']]);
        $two = self::offer('two', ['unit_minutes' => 60], [], [['amount' => 0, 'per' => 'booking']]);
        $two->resources()->attach([$one->resources[1]->id => ['position' => 0], $one->resources[0]->id => ['position' => 1]]);

        $answers = array_count_values($this->atOnce('taking', array_map(fn (int $number): array => [$number % 2 === 0 ? $one->id : $two->id, '2027-06-24 10:00', 1, 1], range(1, 10))));
        ksort($answers);
        $this->assertSame(['confirmed' => 2, 'full' => 8], $answers);
        $this->assertSame([1, 1], array_values(Occupancy::query()->selectRaw('resource_id, sum(units) as units')->groupBy('resource_id')->pluck('units')->map(fn ($units): int => (int) $units)->all()));
        $this->assertSame([1001, 1002], Booking::query()->orderBy('number')->pluck('number')->all());
    }

    public function test_the_same_form_at_once_makes_one_booking(): void
    {
        $answers = $this->atOnce('taking', array_fill(0, 4, [self::tour()->id, '2027-06-26 10:00', 2, 1, 'form-1']));

        $this->assertCount(1, array_unique($answers));
        $this->assertSame([1, 1], [Booking::query()->count(), DB::table('booking_payments')->count()]);
    }

    public function test_late_money_and_somebody_else_for_the_last_place(): void
    {
        $rooms = self::rooms();
        $rooms->resources()->detach(BookingResource::query()->where('name', '!=', 'Room 1')->pluck('id')->all());

        // At the same moment, and one a little before the other.
        foreach (['2027-06-24' => [0, 0], '2027-07-01' => [80, 0], '2027-07-08' => [0, 80], '2027-07-15' => [5, 0], '2027-07-22' => [10, 0]] as $date => [$ofOther, $ofLate]) {
            $late = self::take($rooms, $date, 2, 2);
            $this->travel(46)->minutes();

            [$other, $paid] = $this->atOnce('either', [['take', $rooms->id, $ofOther, $date], ['pay', $late->id, $ofLate]]);
            $late->refresh();
            $this->assertContains([$other, $paid], [['pending', 'expired'], ['full', 'confirmed']], $date);
            $this->assertSame($paid === 'confirmed' ? null : 'no_place', $late->problem);
            $this->assertSame(1, Occupancy::query()->where('from_at', '>=', $date)->where('from_at', '<', "$date 23:00")->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count());
            $this->assertSame($late->paid_total, $late->due_now);
        }
    }

    public function test_the_same_message_four_times_confirms_once(): void
    {
        $booking = self::take(self::tour(), '2027-06-26 10:00', values: ['visit' => ['tools' => ['demo/counter'], 'address' => 'https://example.com/', 'ip' => null, 'agent' => 'x', 'cookies' => []]]);

        $answers = $this->atOnce('message', array_fill(0, 4, ['evt_1', $booking->payments->sole()->id]));
        $this->assertSame([200, 200, 200, 200], array_column($answers, 'status'));
        $this->assertSame([0, 0, 0, 1], collect($answers)->pluck('purchases')->sort()->values()->all());
        $booking->refresh();
        $this->assertSame([BookingStatus::Confirmed, 1001, 5000, null, ['placed', 'confirmed']], [$booking->status, $booking->number, $booking->paid_total, $booking->problem, self::story($booking)]);
        $this->assertNull($booking->occupancies->sole()->expires_at);
    }

    public function test_the_end_of_a_hold_the_money_and_a_cancellation_at_once_leave_one_truth(): void
    {
        $tour = self::tour();

        foreach (['2027-06-26 10:00' => [0, 0], '2027-07-03 10:00' => [80, 0], '2027-07-10 10:00' => [0, 80], '2027-07-17 10:00' => [0, 5]] as $when => [$ofMoney, $ofOthers]) {
            $booking = self::take($tour, $when);
            $this->travel(46)->minutes();
            $this->atOnce('either', [['expire', $booking->id, $ofOthers], ['pay', $booking->id, $ofMoney], ['cancel', $booking->id, $ofOthers]]);
            $booking->refresh();
            $places = $booking->occupancies()->whereNull('expires_at')->count();

            // It ended before the money came, or after it, or it is confirmed. Money is never lost, and only who is confirmed has a place.
            $this->assertContains([$booking->status, $booking->problem, $booking->paid_total, $places], [
                [BookingStatus::Confirmed, null, 5000, 1],
                [BookingStatus::Cancelled, 'after_end', 0, 0],
                [BookingStatus::Cancelled, null, 5000, 0],
            ], $when);
            $this->assertSame($places, $booking->occupancies()->count());
            $this->assertSame('paid', $booking->payments()->sole()->status->value);
        }
    }

    public function test_a_booking_and_the_calendar_of_a_portal_for_the_same_room(): void
    {
        $offer = self::offer('one', ['unit_minutes' => 60], [['name' => 'A']], [['amount' => 0, 'per' => 'booking']]);
        $calendar = $offer->resources[0]->calendars()->create(['name' => 'Portal', 'address' => 'https://portal.example.com/a.ics']);

        foreach (['2027-06-24 10:00' => [0, 0], '2027-06-25 10:00' => [80, 0], '2027-06-26 10:00' => [0, 80], '2027-06-27 10:00' => [5, 0], '2027-06-28 10:00' => [0, 5]] as $when => [$ofBooking, $ofPortal]) {
            [$booked] = $this->atOnce('either', [['take', $offer->id, $ofBooking, $when], ['portal', $calendar->id, $ofPortal, $when]]);
            $booking = Booking::query()->firstWhere('starts_at', self::rome($when));

            // Whoever came first has it here. When that was the booking, a person is told of the other.
            $this->assertContains([$booked, $booking?->problem], [['full', null], ['confirmed', 'clash']], $when);
            $this->assertSame($booking === null ? 1 : 2, Occupancy::query()->where('starts_at', self::rome($when))->count());
        }
    }

    /**
     * @return Closure(): string
     */
    public static function taking(Application $app, int $offer, string $when, int $people, int $units, ?string $form = null): Closure
    {
        self::prepare($app);
        $offer = Offer::query()->findOrFail($offer);
        $wanted = self::wanted($offer, $when, $people, $units, $form === null ? [] : ['formKey' => $form, 'email' => 'anna@example.com']);

        return function () use ($wanted): string {
            try {
                $booking = Reservations::take($wanted);

                return $wanted->formKey === null ? $booking->status->value : "$booking->id";
            } catch (Refused $refused) {
                return $refused->reason;
            }
        };
    }

    /**
     * @param  int  $id  of the offer to take, of the calendar of a portal, or else of the booking
     * @param  int  $wait  milliseconds after the others
     * @return Closure(): string
     */
    public static function either(Application $app, string $what, int $id, int $wait, string $date = ''): Closure
    {
        $take = null;

        if ($what === 'take') {
            $take = self::taking($app, $id, $date, ...Offer::query()->findOrFail($id)->isByNight() ? [2, 2] : [1, 1]);
        } else {
            self::prepare($app);
            // Only the money is there: who looks at the page before sees it open.
            PretendProvider::$status = $what === 'pay' ? SeenStatus::Paid : SeenStatus::Open;
        }

        PretendProvider::$delay = 0;

        return function () use ($what, $id, $wait, $take, $date): string {
            usleep($wait * 1000);

            if ($what === 'portal') {
                $at = self::rome($date)->getTimestamp();
                Calendars::apply(Calendar::query()->findOrFail($id), new Busy([], [[$at, $at + 3600]], []));

                return 'read';
            }

            try {
                match ($what) {
                    'pay' => self::pay(Booking::query()->findOrFail($id)),
                    'cancel' => Cancelling::cancel(Booking::query()->findOrFail($id), isByVisitor: true),
                    'expire' => Holds::run(),
                    'accept' => Requests::accept(Booking::query()->findOrFail($id), now()->addDay()),
                    'refuse' => Requests::refuse(Booking::query()->findOrFail($id), 'No.'),
                    default => null,
                };
            } catch (Refused $refused) {
                return $refused->reason;
            }

            return $take !== null ? $take() : Booking::query()->findOrFail($id)->status->value;
        };
    }

    /**
     * @return Closure(): array{status: int, purchases: int}
     */
    public static function message(Application $app, string $id, string $payment): Closure
    {
        self::prepare($app);
        PretendProvider::$status = SeenStatus::Paid;
        $purchases = 0;
        Event::listen(function (EventConfirmed $event) use (&$purchases): void {
            $purchases++;
        });

        return function () use ($app, $id, $payment, &$purchases): array {
            $answer = $app->make(Kernel::class)->handle(Request::create('/shop/payments/pretend/messages', 'POST', ['id' => $id, 'payment' => $payment]));

            return ['status' => $answer->getStatusCode(), 'purchases' => $purchases];
        };
    }

    private static function prepare(Application $app): void
    {
        $app->make(Modules::class)->load($app, 'booking');
        $app->make(Providers::class)->add('pretend', PretendProvider::class);
        [PretendProvider::$level, PretendProvider::$delay] = [0, 100];
    }
}
