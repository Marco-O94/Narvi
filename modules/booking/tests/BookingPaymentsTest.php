<?php

namespace Narvi\Booking\Tests;

use App\Events\EventConfirmed;
use App\Models\Integration;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Narvi\Booking\Bookings;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Payments\Payment;
use Narvi\Booking\Payments\Payments;
use Narvi\Booking\Payments\Refunds;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingChanged;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Booking\Reservations\Cancelling;
use Narvi\Booking\Reservations\Holds;
use Narvi\Booking\Reservations\Occupancy;
use Narvi\Booking\Reservations\Reservations;
use Narvi\Booking\Reservations\Wanted;
use Narvi\Payments\Payments as Engine;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\Refunds as RefundEngine;
use Narvi\Payments\RefundStatus;
use Narvi\Payments\SeenRefund;
use Narvi\Payments\SeenStatus;
use Narvi\Payments\Tests\PretendProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

require_once __DIR__.'/BookingTestCase.php';

class BookingPaymentsTest extends BookingTestCase
{
    public function test_only_the_answer_of_the_provider_confirms_and_twice_changes_nothing(): void
    {
        $booking = self::take(self::rooms(), '2027-06-24', 2, 3, ['visit' => ['tools' => ['demo/counter'], 'address' => 'https://example.com/', 'ip' => null, 'agent' => 'x', 'cookies' => []]]);
        $payment = $booking->payments->sole();
        $this->assertSame([10200, 'EUR', "https://pay.example.com/$payment->id"], [$payment->amount, $payment->currency, $payment->url]);
        $purchases = [];
        Event::listen(function (EventConfirmed $event) use (&$purchases): void {
            $purchases[] = [$event->id, json_decode((string) json_encode($event->fields), true)];
        });

        // Whoever comes back only makes the server ask.
        $this->assertSame(BookingStatus::Pending, self::pay($booking, SeenStatus::Open)->status);

        foreach ([1, 2] as $time) {
            $booking = self::pay($payment);
            $this->assertSame([BookingStatus::Confirmed, 'B-1001', 10200, 'part', null, null, null], [$booking->status, $booking->code(), $booking->paid_total, $booking->money(), $booking->problem, $booking->hold_until, $booking->visit]);
            $this->assertNull($booking->occupancies->sole()->expires_at);
        }

        $this->assertSame(['placed', 'confirmed'], self::story($booking));
        $this->assertSame([['B-1001', ['order' => 'B-1001', 'items' => [['sku' => 'double-room', 'quantity' => 1, 'value' => 34000]], 'value' => 34000, 'currency' => 'EUR']]], $purchases);
        $booking->update(['paid_outside' => 23800]);
        $this->assertSame('paid', $booking->money());
    }

    public function test_the_message_of_a_provider_confirms_once_while_the_shop_is_off(): void
    {
        $booking = self::take(self::tour(), '2027-06-26 10:00');
        $message = ['id' => 'evt_1', 'payment' => $booking->payments->sole()->id];
        PretendProvider::$status = SeenStatus::Paid;

        $this->postJson('/shop/payments/pretend/messages', $message)->assertOk();
        $this->postJson('/shop/payments/pretend/messages', $message)->assertOk();
        $this->postJson('/shop/payments/pretend/messages', [...$message, 'id' => 'evt_2'])->assertOk();

        $this->assertSame([BookingStatus::Confirmed, 1001, ['placed', 'confirmed']], [$booking->refresh()->status, $booking->number, self::story($booking)]);
    }

    public function test_a_test_booking_gets_no_number(): void
    {
        Integration::query()->where('name', 'shop/pretend')->update(['settings' => json_encode(['environment' => 'test'])]);
        $booking = self::pay(self::take(self::tour(), '2027-06-26 10:00', values: ['isTest' => true]));

        $this->assertSame([BookingStatus::Confirmed, null], [$booking->status, $booking->number]);
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function ended(): array
    {
        return ['still pending' => [false], 'already expired' => [true]];
    }

    #[DataProvider('ended')]
    public function test_late_money_takes_the_place_when_it_is_still_free(bool $isExpired): void
    {
        $booking = self::take(self::tour(['max_people' => 20]), '2027-06-26 10:00', 20);
        $this->travel(46)->minutes();
        $isExpired && Holds::run();

        $booking = self::pay($booking);
        $this->assertSame([BookingStatus::Confirmed, 20, null, 0], [$booking->status, $booking->occupancies->sole()->units, $booking->problem, $booking->to_give_back]);
        $this->assertNull($booking->occupancies->sole()->expires_at);
        $this->assertNull($booking->ended_at);
    }

    #[DataProvider('ended')]
    public function test_late_money_never_takes_the_place_of_somebody_else(bool $isExpired): void
    {
        $tour = self::tour(['max_people' => 20]);
        $booking = self::take($tour, '2027-06-26 10:00', 20);
        $this->travel(46)->minutes();
        $isExpired && Holds::run();
        $other = self::take($tour, '2027-06-26 10:00', 1);

        $booking = self::pay($booking);
        $this->assertSame([BookingStatus::Expired, 'no_place', null, 0], [$booking->status, $booking->problem, $booking->number, $booking->occupancies()->count()]);
        $this->assertSame([44000, 44000, 44000, 'paid'], [$booking->paid_total, $booking->to_give_back, $booking->leftToGiveBack(), $booking->money()]);
        $this->assertSame(['placed', 'expired', 'problem no_place'], self::story($booking));
        $this->assertSame(BookingStatus::Confirmed, self::pay($other)->status);

        // An administrator gives it back, and it stays what it is.
        PretendProvider::reset();
        $this->assertSame(RefundStatus::Done, Refunds::make($booking, 0, $booking->total, 'no_place', null)->status);
        $this->assertSame(['refunded', 0, BookingStatus::Expired], [$booking->refresh()->money(), $booking->leftToGiveBack(), $booking->status]);
        // The same message once more brings nothing back to life.
        $this->assertSame([BookingStatus::Expired, 1], [self::pay($booking)->status, Occupancy::query()->count()]);
    }

    public function test_late_money_gets_another_room_only_at_the_same_price_and_when_nobody_chose(): void
    {
        $rooms = self::rooms();
        $first = self::take($rooms, '2027-06-24', 2, 2);
        $this->travel(46)->minutes();
        self::pay(self::take($rooms, '2027-06-24', 2, 2));
        $this->assertSame([BookingStatus::Confirmed, ['Room 2']], [($booking = self::pay($first))->status, array_values($booking->resource_names)]);

        // The next one waits for room 1 too, and the others now cost more.
        PretendProvider::reset();
        $second = self::take($rooms, '2027-07-01', 2, 2);
        $this->travel(46)->minutes();
        self::pay(self::take($rooms, '2027-07-01', 2, 2));
        $rooms->prices()->create(['position' => 0, 'amount' => 13000, 'per' => 'unit', 'resource_id' => BookingResource::query()->where('name', 'Room 2')->sole()->id]);
        $rooms->prices()->create(['position' => 0, 'amount' => 13000, 'per' => 'unit', 'resource_id' => BookingResource::query()->where('name', 'Room 3')->sole()->id]);
        $rooms->prices()->whereNull('resource_id')->increment('position', 5);
        $this->assertSame([BookingStatus::Expired, 'no_place'], [($booking = self::pay($second))->status, $booking->problem]);

        // Who chose a room wants that one.
        PretendProvider::reset();
        $rooms->prices()->whereNotNull('resource_id')->delete();
        $room = BookingResource::query()->where('name', 'Room 1')->sole()->id;
        $third = self::take($rooms, '2027-07-10', 2, 2, ['resource' => $room]);
        $this->travel(46)->minutes();
        self::pay(self::take($rooms, '2027-07-10', 2, 2, ['resource' => $room]));
        $this->assertSame([BookingStatus::Expired, 'no_place'], [($booking = self::pay($third))->status, $booking->problem]);
    }

    public function test_money_after_the_start_confirms_nothing(): void
    {
        $booking = self::take(self::tour(), '2027-06-26 10:00');
        $this->travelTo(self::rome('2027-06-26 10:00'));

        $this->assertSame([BookingStatus::Expired, 'no_place', 5000], [($booking = self::pay($booking))->status, $booking->problem, $booking->to_give_back]);
    }

    public function test_money_for_a_cancelled_booking_or_a_second_time_goes_to_a_person(): void
    {
        $tour = self::tour();
        $cancelled = self::take($tour, '2027-06-26 10:00');
        $payment = $cancelled->payments->sole();
        $this->assertSame([BookingStatus::Cancelled, 0], [Cancelling::cancel($cancelled, isByVisitor: true)->status, $cancelled->occupancies()->count()]);
        $this->assertSame([BookingStatus::Cancelled, 'after_end', 0], [($booking = self::pay($payment))->status, $booking->problem, $booking->paid_total]);
        PretendProvider::reset();
        $this->assertSame(5000, Refunds::giveBack($payment, 0, null)->amount);
        $this->assertRefundRefused(fn () => Refunds::giveBack($payment, 1, null));

        // Two pages were open, because the visitor tried again.
        $twice = self::take($tour, '2027-06-26 10:00');
        $first = $twice->payments->sole();
        $second = Payments::tryAgain($twice, 'pretend');
        $this->assertSame([PaymentStatus::Expired, PaymentStatus::Open], [$first->refresh()->status, $second?->status]);
        self::pay($first);
        $booking = self::pay($twice);
        $this->assertSame([BookingStatus::Confirmed, 'twice', 5000, 1001], [$booking->status, $booking->problem, $booking->paid_total, $booking->number]);
        PretendProvider::reset();
        $this->assertTrue($booking->paidBy()?->is($first) === true);
        Refunds::giveBack($booking->payments()->firstOrFail(), 0, null);
        $this->assertSame(['paid', 0], [$booking->refresh()->money(), $booking->refunded_total]);
    }

    public function test_the_place_is_kept_while_the_money_is_taken_or_nothing_is_taken(): void
    {
        $tour = self::tour(['max_people' => 20]);
        $booking = self::take($tour, '2027-06-26 10:00', 20);
        $this->travel(44)->minutes();
        // Whoever approves in the last minute has ten more.
        $payment = $booking->payments->sole();
        PretendProvider::$isDown = true;
        PretendProvider::$status = SeenStatus::Approved;
        rescue(fn () => Engine::settle($payment), report: false);
        PretendProvider::$isDown = false;
        $this->assertSame(BookingStatus::Confirmed, self::pay($payment, SeenStatus::Approved)->status);
        $this->assertContains('capture', PretendProvider::$calls);

        PretendProvider::reset();
        $late = self::take($tour, '2027-07-03 10:00', 20);
        $this->travel(46)->minutes();
        self::take($tour, '2027-07-03 10:00', 1);
        $late = self::pay($late, SeenStatus::Approved);
        $this->assertNotContains('capture', PretendProvider::$calls);
        $this->assertSame([BookingStatus::Pending, 0, PaymentStatus::Expired], [$late->status, $late->paid_total, $late->payments->sole()->status]);
        Holds::run();
        $this->assertSame(BookingStatus::Expired, $late->refresh()->status);
    }

    public function test_money_on_its_way_holds_the_place_until_the_lead_time_at_most(): void
    {
        $tour = self::tour(['lead_minutes' => 1440]);
        $booking = self::pay(self::take($tour, '2027-03-06 10:00'), SeenStatus::Processing);
        $this->assertSame([BookingStatus::Pending, 'on_its_way', '2027-03-05T09:00:00Z'], [$booking->status, $booking->money(), $booking->occupancies->sole()->expires_at?->toIso8601ZuluString()]);
        $this->assertSame(BookingStatus::Confirmed, self::pay($booking)->status);

        $far = self::pay(self::take($tour, '2027-06-26 10:00', values: [], people: 2), SeenStatus::Processing);
        $this->assertTrue($far->hold_until?->equalTo(now()->addDays(14)) === true);
        $this->assertRefusedCancel($far);
        $failed = self::pay($far, SeenStatus::Failed);
        $this->assertTrue($failed->hold_until?->equalTo(now()->addMinutes(45)) === true && $failed->occupancies->sole()->expires_at?->equalTo($failed->hold_until) === true);
        $this->assertSame(['placed', 'processing', 'payment_failed'], self::story($failed));
    }

    public function test_a_payment_that_fails_leaves_time_to_try_again(): void
    {
        $tour = self::tour();
        $booking = self::pay(self::take($tour, '2027-06-26 10:00'), SeenStatus::Failed);
        $this->assertSame([BookingStatus::Pending, ['placed'], 1], [$booking->status, self::story($booking), $booking->occupancies()->count()]);
        PretendProvider::reset();
        $this->travel(40)->minutes();
        $this->assertSame(PaymentStatus::Open, Payments::tryAgain($booking, 'pretend')?->status);
        $this->assertTrue($booking->refresh()->hold_until?->equalTo(now()->addMinutes(45)) === true);

        // The hold ran out and others came: there is nothing to pay any more.
        $this->travel(46)->minutes();
        self::take($tour, '2027-06-26 10:00', 6);
        self::take($tour, '2027-06-26 10:00', 6);
        self::take($tour, '2027-06-26 10:00', 6);
        $this->assertNotNull(Payments::tryAgain($booking, 'pretend'));
        $this->travel(46)->minutes();

        foreach ([6, 6, 6, 1] as $people) {
            self::take($tour, '2027-06-26 10:00', $people);
        }

        $this->assertNull(Payments::tryAgain($booking, 'pretend'));

        // Asked by a person, it is the first payment of the booking.
        $asked = Reservations::take(new Wanted($tour->id, self::rome('2027-07-03 10:00'), 2, 1, 'en', isByHand: true, payUntil: now()->addDays(3)));
        $this->assertSame(PaymentStatus::Open, Payments::tryAgain($asked, 'pretend')?->status);
        $this->assertTrue($asked->refresh()->hold_until?->equalTo(now()->addDays(3)) === true);
        $this->assertSame(BookingStatus::Confirmed, self::pay($asked)->status);
    }

    public function test_another_amount_a_dispute_and_silence_go_to_a_person(): void
    {
        Exceptions::fake();
        $tour = self::tour();
        PretendProvider::$amount = 1;
        $booking = self::pay(self::take($tour, '2027-06-26 10:00'));
        $this->assertSame([BookingStatus::Pending, 'amount', 0], [$booking->status, $booking->problem, $booking->paid_total]);
        $this->assertTrue($booking->hold_until?->equalTo(now()->addDay()) === true);
        $this->travel(25)->hours();
        Holds::run();
        $this->assertSame([BookingStatus::Expired, 0], [$booking->refresh()->status, $booking->occupancies()->count()]);

        PretendProvider::reset();
        $silent = self::take($tour, '2027-06-26 10:00');
        PretendProvider::$isDown = true;
        $this->travel(46)->minutes();
        Holds::run();
        // Its place is free, and it is asked about again.
        $this->assertSame([BookingStatus::Pending, null], [$silent->refresh()->status, $silent->problem]);
        $this->assertSame(0, Occupancy::query()->where('expires_at', '>', now())->count());
        $this->assertTrue($silent->hold_until?->equalTo(now()->addHour()) === true);
        $this->travel(25)->hours();
        Holds::run();
        $this->assertSame([BookingStatus::Expired, 'unreachable'], [$silent->refresh()->status, $silent->problem]);
        // The money was there all the same.
        PretendProvider::$isDown = false;
        PretendProvider::$status = SeenStatus::Paid;
        $this->travel(61)->minutes();
        Payments::checkAll();
        $this->assertSame([BookingStatus::Confirmed, 5000], [$silent->refresh()->status, $silent->paid_total]);
        Engine::dispute($silent->payments()->sole());
        $this->assertSame('dispute', $silent->refresh()->problem);
        Exceptions::assertNothingReported();
    }

    public function test_the_schedule_ends_what_nobody_paid_and_one_fault_stops_no_other(): void
    {
        $tour = self::tour();
        $paid = self::take($tour, '2027-06-26 10:00');
        $this->travel(6)->minutes();
        // It was paid, and no message came.
        PretendProvider::$status = SeenStatus::Paid;
        Payments::checkAll();
        $this->assertSame(BookingStatus::Confirmed, $paid->refresh()->status);

        PretendProvider::reset();
        [$bad, $good] = [self::take($tour, '2027-07-03 10:00'), self::take($tour, '2027-07-03 10:00')];
        Exceptions::fake();
        Event::listen(function (BookingChanged $event) use ($bad): void {
            throw_if($event->booking->is($bad) && $event->what === 'expired', new RuntimeException('It cannot.'));
        });
        $this->travel(46)->minutes();
        Holds::run();
        $this->assertSame([BookingStatus::Pending, BookingStatus::Expired], [$bad->refresh()->status, $good->refresh()->status]);
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_cancelling_by_the_conditions_that_were_accepted(): void
    {
        $rooms = self::rooms();

        foreach (['2027-06-21 15:00' => 10200, '2027-06-21 15:01' => 5100, '2027-06-23 15:00' => 5100, '2027-06-23 15:01' => 0, '2027-06-24 14:59' => 0] as $at => $back) {
            $this->travelTo('2027-03-01 10:00:00');
            $booking = self::pay(self::take($rooms, '2027-06-24', 2, 3));
            // The offer may say something else by now.
            $rooms->update(['cancellation' => []]);
            $this->travelTo(self::rome($at));
            $booking = Cancelling::cancel($booking, isByVisitor: true);
            $this->assertSame([BookingStatus::Cancelled, $back, $back, 0, 10200], [$booking->status, $booking->to_give_back, $booking->leftToGiveBack(), $booking->occupancies()->count(), $booking->paid_total], $at);
            $rooms->update(['cancellation' => [['hours' => 72, 'percent' => 100], ['hours' => 24, 'percent' => 50]]]);
            // Nothing goes back by itself.
            $this->assertSame(0, $booking->refunds()->count());
            PretendProvider::reset();
        }

        $this->travelTo('2027-03-01 10:00:00');
        $booking = self::pay(self::take($rooms, '2027-06-24', 2, 3));
        $this->travelTo(self::rome('2027-06-24 15:00'));
        $this->assertRefused('ended', fn () => Cancelling::cancel($booking, isByVisitor: true));
        $this->assertSame(10200, Cancelling::cancel($booking, isByVisitor: false)->to_give_back);
        $this->assertRefused('ended', fn () => Cancelling::cancel($booking, isByVisitor: false));
    }

    public function test_a_refund_never_gives_back_more_than_what_came(): void
    {
        $booking = self::pay(self::take(self::rooms(), '2027-06-24', 2, 3));
        PretendProvider::reset();
        $this->assertRefundRefused(fn () => Refunds::make($booking, 0, 10201, 'agreement', null));
        $this->assertRefundRefused(fn () => Refunds::make($booking, 0, 0, 'agreement', null));
        $this->assertSame(RefundStatus::Done, Refunds::make($booking, 0, 5000, 'agreement', null)->status);
        $this->assertSame([5000, 'part_refunded', BookingStatus::Confirmed], [$booking->refresh()->refunded_total, $booking->money(), $booking->status]);
        // A double click.
        $this->assertRefundRefused(fn () => Refunds::make($booking, 0, 5000, 'agreement', null));

        // Without an answer it counts as given back, and the same one is asked again.
        PretendProvider::$isDown = true;
        $lost = Refunds::make($booking, 1, 5200, 'agreement', null);
        $this->assertSame([RefundStatus::Created, 5000], [$lost->status, $booking->refresh()->refunded_total]);
        $this->assertRefundRefused(fn () => Refunds::make($booking, 2, 1, 'agreement', null));
        PretendProvider::$isDown = false;
        $this->travel(6)->minutes();
        Refunds::checkAll();
        $this->assertSame([RefundStatus::Done, 10200, 'refunded'], [$lost->refresh()->status, $booking->refresh()->refunded_total, $booking->money()]);

        // The bank returned one.
        PretendProvider::$refund = new SeenRefund((string) $lost->reference, RefundStatus::Failed, 5200, 'Returned.');
        RefundEngine::settle($lost->payment()->firstOrFail(), (string) $lost->reference);
        $this->assertSame([5000, 'refund'], [$booking->refresh()->refunded_total, $booking->problem]);
        $this->assertSame([RefundStatus::Done, true], [($cash = Refunds::make($booking, 2, 1000, 'other', null, isElsewhere: true))->status, $cash->is_outside]);

        // One that somebody made on the site of the provider.
        PretendProvider::$refund = new SeenRefund('outside-1', RefundStatus::Done, 200);
        RefundEngine::settle($lost->payment()->firstOrFail(), 'outside-1');
        $this->assertSame(6200, $booking->refresh()->refunded_total);

        $free = self::take(self::dinner(), '2027-06-19 20:00');
        $this->assertRefundRefused(fn () => Refunds::make($free, 0, 100, 'agreement', null));
    }

    public function test_stripe_is_asked_for_what_answers_at_once_and_for_klarna_only_when_it_fits(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.stripe.com/v1/payment_method_configurations*' => Http::response(['data' => [['is_default' => true, 'active' => true, 'application' => null, 'klarna' => ['available' => true, 'display_preference' => ['value' => 'on']]]]]),
            'api.stripe.com/v1/checkout/sessions/cs_1*' => Http::response(['id' => 'cs_1', 'status' => 'open', 'livemode' => true]),
            'api.stripe.com/v1/checkout/sessions' => Http::sequence(array_map(fn (string $id): array => ['id' => $id, 'object' => 'checkout.session', 'url' => "https://checkout.stripe.com/c/pay/$id", 'status' => 'open', 'livemode' => true], ['cs_1', 'cs_2'])),
        ]);
        $stripe = Integration::query()->create(['name' => 'shop/stripe', 'settings' => (object) ['klarna' => 'yes'], 'secrets' => ['key' => 'rk_live_1', 'webhook' => 'whsec_1'], 'connected_at' => now()]);
        $tour = self::tour(['texts' => ['en' => ['title' => 'Tour']]]);
        $rooms = self::rooms();
        $ask = function (string $on, string $when, $offer) {
            Bookings::save([...Bookings::settings(), 'klarna' => $on === 'yes']);

            return Payment::klarna(self::take($offer, $when, 2, $offer->min_units, ['provider' => 'pretend']));
        };

        $this->assertSame([true, false, false, false], [$ask('yes', '2027-03-27 10:00', $tour), $ask('no', '2027-03-27 10:00', $tour), $ask('yes', '2027-04-03 10:00', $tour), $ask('yes', '2027-03-10', $rooms)]);

        Bookings::save([...Bookings::settings(), 'klarna' => true]);
        $booking = self::take($tour, '2027-03-27 10:00', values: ['provider' => 'stripe']);
        $this->assertSame([PaymentStatus::Open, 'https://checkout.stripe.com/c/pay/cs_1'], [$booking->payments->sole()->status, $booking->payments->sole()->url]);
        Http::assertSent(function (Request $request) use ($booking): bool {
            $sent = json_encode($request->data()).$request->body();

            return str_ends_with($request->url(), '/checkout/sessions') && str_contains(urldecode($sent), 'sepa_debit') && ($request->data()['excluded_payment_method_types'][0] ?? null) === 'klarna' && ($request->data()['wallet_options'] ?? null) === ['link' => ['display' => 'never']] && str_contains(urldecode($sent), "/booking/reservations/$booking->secret/return") && str_contains(urldecode($sent), 'Booking at Rossi');
        });

        // Klarna is a choice of its own.
        $paid = Payments::tryAgain($booking, 'klarna');
        $this->assertSame([PaymentStatus::Open, 'stripe', 'klarna'], [$paid?->status, $paid?->provider, $paid?->method]);
        Http::assertSent(fn (Request $request): bool => ($request->data()['allowed_payment_method_types'] ?? null) === ['klarna'] && ! isset($request->data()['excluded_payment_method_types']));

        // A connection of 0.2.0 leaves it to the Dashboard, and that is a no for a booking.
        $stripe->update(['settings' => (object) []]);
        $this->assertFalse(Payment::klarna($booking));
    }

    private function assertRefusedCancel(Booking $booking): void
    {
        // Its money is on the way.
        $this->assertRefused('ended', fn () => Cancelling::cancel($booking, isByVisitor: true));
    }

    private function assertRefundRefused(callable $try): void
    {
        try {
            $try();
        } catch (ValidationException $refused) {
            $this->assertArrayHasKey('refund', $refused->errors());

            return;
        }

        $this->fail('The refund was not refused.');
    }

    public function test_a_longer_hold_that_a_person_promised_is_not_made_shorter(): void
    {
        $rooms = self::rooms();
        $asked = fn (string $date): Booking => self::take($rooms, $date, 2, 2, ['isByHand' => true, 'provider' => 'pretend', 'payUntil' => now()->addDays(10)]);
        $until = now()->addDays(10)->startOfSecond();

        $review = $asked('2027-06-24');
        [PretendProvider::$amount] = [1];
        $review = self::pay($review);
        PretendProvider::$amount = null;
        $this->assertSame('amount', $review->problem);
        $this->assertTrue($review->hold_until?->equalTo($until) === true);

        $failed = self::pay($asked('2027-07-10'), SeenStatus::Processing);
        $this->assertTrue($failed->hold_until?->equalTo(now()->addDays(14)) === true);
        $failed = self::pay($failed, SeenStatus::Failed);
        $this->assertTrue($failed->hold_until?->equalTo($until) === true);
    }

    public function test_money_on_its_way_for_one_made_inside_the_lead_time_keeps_the_place(): void
    {
        $tour = self::tour(['lead_minutes' => 10080]);
        $booking = self::pay(self::take($tour, '2027-03-13 10:00', values: ['provider' => 'pretend']));
        $booking->update(['status' => BookingStatus::Pending, 'paid_total' => 0, 'hold_until' => now()->addHour()]);
        $booking->payments()->update(['status' => PaymentStatus::Open, 'paid_at' => null]);
        $this->travelTo('2027-03-08 10:00:00');
        $booking = self::pay($booking, SeenStatus::Processing);
        $this->assertTrue($booking->hold_until?->equalTo($booking->starts_at) === true);
    }

    public function test_whoever_pays_again_while_others_are_asked_about_keeps_the_new_page(): void
    {
        $rooms = self::rooms();
        self::take($rooms, '2027-07-10', 2, 2);
        $second = self::take($rooms, '2027-06-24', 2, 2);
        $this->travel(46)->minutes();
        $isFirst = true;
        // While the provider is asked about the first one.
        Event::listen(function (BookingChanged $event) use (&$isFirst, $second): void {
            if ($isFirst && $event->what === 'expired') {
                $isFirst = false;
                DB::afterCommit(fn () => Payments::tryAgain($second->refresh(), 'pretend'));
            }
        });
        Holds::run();
        $this->assertSame([BookingStatus::Pending, PaymentStatus::Open], [$second->refresh()->status, $second->payments()->firstOrFail()->status]);
    }
}
