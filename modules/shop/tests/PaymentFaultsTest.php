<?php

namespace Narvi\Shop\Tests;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Narvi\Payments\SeenStatus;
use Narvi\Payments\Tests\PretendProvider;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderChanged;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Payments\Payments;
use Narvi\Shop\Payments\Refunds;
use RuntimeException;

require_once __DIR__.'/SellingTestCase.php';

class PaymentFaultsTest extends SellingTestCase
{
    public function test_an_order_that_goes_wrong_stops_neither_the_others_nor_the_refunds(): void
    {
        self::publicCoat();
        $paid = $this->ordered();
        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($paid->payments->sole());
        PretendProvider::$isDown = true;
        Refunds::make($paid, 0, [], 0, 500, 'agreement', null);
        PretendProvider::reset();
        $wrong = $this->ordered();
        $other = $this->ordered();

        Event::listen(function (OrderChanged $change) use ($wrong): void {
            $change->order->is($wrong) && throw new RuntimeException('It cannot be written.');
        });
        Exceptions::fake();
        $this->travel(50)->minutes();
        array_find(app(Schedule::class)->events(), fn ($event): bool => $event->description === 'shop-payments')?->run($this->app);

        $this->assertSame([OrderStatus::Pending, OrderStatus::Expired], [$wrong->refresh()->status, $other->refresh()->status]);
        $this->assertSame(500, $paid->refresh()->refunded_total);
        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'It cannot be written.');
    }

    private function ordered(): Order
    {
        $this->someoneElse();
        $this->add('COAT-M')->assertSessionHasNoErrors();

        return $this->order();
    }
}
