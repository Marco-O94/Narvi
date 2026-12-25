<?php

namespace Tests\Feature\Modules;

use App\ModuleSwitch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\ScheduleRow;
use Narvi\Booking\Payments\Payments;
use Narvi\Booking\Payments\Refunds as BookingRefunds;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Booking\Reservations\Reservations;
use Narvi\Booking\Reservations\Wanted;
use Narvi\Payments\SeenStatus;
use Narvi\Payments\Tests\PretendProvider;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Payments\Refunds;
use Narvi\Shop\Tests\SellingTestCase;

require_once __DIR__.'/../../../modules/shop/tests/SellingTestCase.php';

/**
 * Both on one site, with one account at the service that takes the money.
 */
class ShopAndBookingTest extends SellingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loadModule('booking');
    }

    private static function booking(): Booking
    {
        $offer = Offer::query()->create(['code' => 'tour', 'slug' => 'tour', 'texts' => ['en' => ['title' => 'Tour']], 'unit' => 'slot', 'payment' => 'full', 'published_at' => now()->subDay()]);
        $offer->resources()->attach(BookingResource::query()->create(['name' => 'Guide', 'capacity' => 5])->id, ['position' => 0]);
        $offer->prices()->create(['position' => 0, 'amount' => 2500, 'per' => 'booking']);
        ScheduleRow::query()->create(['kind' => 'start', 'offer_id' => $offer->id, 'opens' => '10:00']);

        // As a person in the panel makes it, who asks for the payment.
        $booking = Reservations::take(new Wanted($offer->id, CarbonImmutable::parse(now('UTC')->addDays(3)->format('Y-m-d').' 10:00', 'UTC'), 1, 1, 'en', name: 'Anna Rossi', email: 'anna@example.com', isByHand: true, payUntil: now()->addDay()->toImmutable()));
        Payments::tryAgain($booking, 'pretend');

        return $booking->refresh();
    }

    public function test_a_message_finds_its_owner_and_turning_one_off_keeps_the_money_of_both(): void
    {
        self::publicCoat();
        $this->add('COAT-M');
        $order = $this->order();
        $booking = self::booking();
        PretendProvider::$status = SeenStatus::Paid;
        $says = fn (string $id, string $payment) => $this->postJson('/shop/payments/pretend/messages', ['id' => $id, 'payment' => $payment])->assertOk();

        $says('evt_1', $booking->payments()->sole()->id);
        $this->assertSame([BookingStatus::Confirmed, OrderStatus::Pending], [$booking->refresh()->status, $order->refresh()->status]);
        $says('evt_2', $order->payments()->sole()->id);
        $says('evt_2', $order->payments()->sole()->id);
        $this->assertSame([OrderStatus::Paid, 1], [$order->refresh()->status, $order->history()->where('what', 'paid')->count()]);

        Refunds::make($order, 0, [], 0, 100, 'agreement', null);
        BookingRefunds::make($booking, 0, 100, 'agreement', null, false);
        $rows = fn (): array => array_map(fn (string $table): array => DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => array_diff_key((array) $row, ['visit' => 0]))->all(), [
            'shop_orders', 'shop_payments', 'shop_refunds', 'booking_bookings', 'booking_occupancies', 'booking_payments', 'booking_refunds', 'booking_offers',
        ]);
        $before = $rows();
        $this->assertSame([1, 1, 1, 1, 1, 1, 1, 1], array_map(count(...), $before));

        foreach (['booking', 'shop'] as $module) {
            app(ModuleSwitch::class)->turn($module, false);
            $this->assertEquals($before, $rows(), $module);
        }
    }
}
