<?php

namespace Narvi\Shop\Tests;

use App\Events\EventConfirmed;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\SeenStatus;
use Narvi\Payments\Tests\PretendProvider;
use Narvi\Shop\Checkout\Reservation;
use Narvi\Shop\Checkout\Stock;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderChanged;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Orders\Tidy;
use Narvi\Shop\Payments\Payment;
use Narvi\Shop\Payments\Payments;
use Narvi\Shop\Payments\Refunds;
use Narvi\Shop\Product;

require_once __DIR__.'/SellingTestCase.php';

class PaymentsTest extends SellingTestCase
{
    private Product $coat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->coat = self::publicCoat();
    }

    public function test_a_paid_order_takes_its_pieces_once_and_gets_one_number(): void
    {
        $order = $this->ordered(2);
        $told = [];
        Event::listen(function (OrderChanged $change) use (&$told): void {
            $told[] = [$change->what, DB::transactionLevel()];
        });

        // Coming back says nothing by itself.
        $this->get($order->path('/return?status=paid'))->assertRedirect($order->path());
        $this->get($order->path())->assertInertia(fn (Assert $page) => $page->where('order.state', 'waiting')->where('order.isWaiting', true)->where('pay', null)->where('giveUp', null));
        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);

        $this->travel(6)->seconds();
        PretendProvider::$status = SeenStatus::Paid;
        $this->get($order->path())->assertRedirect('/shop/thanks');
        $this->get('/shop/thanks')->assertOk()->assertInertia(fn (Assert $page) => $page->component('modules/shop/site/thanks')->where('order.number', 1001)->where('href', '/shop/thanks/order')
            // A tool that measures can read this page.
            ->missing('order.email')->missing('order.addresses'));
        $this->assertStringNotContainsString($order->secret, (string) $this->get('/shop/thanks')->getContent());
        $this->get('/shop/thanks/order')->assertRedirect($order->path());
        $this->assertSame([OrderStatus::Paid, 1001, 2], [$order->refresh()->status, $order->number, $order->lines->sole()->taken]);
        $this->assertSame(['COAT-M' => 1, 'COAT-L' => 0], self::stock($this->coat));
        // With the change, and so before the commit of it.
        $this->assertSame([['paid', 2]], $told);

        // A message that comes twice, and the schedule.
        $payment = $order->payments->sole();
        Payments::settle($payment);
        Payments::settle(Payment::query()->findOrFail($payment->id));
        Payments::checkAll();
        $this->assertSame([1, 1001], [self::stock($this->coat)['COAT-M'], $order->refresh()->number]);
        $this->assertCount(1, $told);
        $this->assertSame(['placed', 'paid'], $order->history->pluck('what')->all());
        $this->assertSame([0, 0], [Reservation::query()->count(), DB::table('shop_cart_lines')->count()]);

        // The next number has no gap, although an order between them was never paid.
        PretendProvider::$status = SeenStatus::Open;
        $this->ordered();
        $this->assertNull(Order::query()->latest('id')->first()?->number);
        $this->someoneElse();
        $this->assertSame(1001, (int) DB::table('shop_counters')->where('name', 'orders')->value('value'));
        $this->get('/shop/thanks')->assertRedirect('/');
    }

    public function test_another_amount_or_currency_never_pays(): void
    {
        foreach ([[9999, null], [null, 'USD']] as [$amount, $currency]) {
            $order = $this->ordered();
            [PretendProvider::$status, PretendProvider::$amount, PretendProvider::$currency] = [SeenStatus::Paid, $amount, $currency];
            Payments::settle($order->payments->sole());
            $this->assertSame([OrderStatus::Pending, null, 'amount', PaymentStatus::Review], [$order->refresh()->status, $order->number, $order->problem, $order->payments()->firstOrFail()->status]);

            // Not even when the provider says something else later.
            PretendProvider::reset();
            PretendProvider::$status = SeenStatus::Paid;
            Payments::settle($order->payments()->firstOrFail());
            $this->get($order->path())->assertInertia(fn (Assert $page) => $page->where('order.state', 'review')->where('pay', null));
            $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
            PretendProvider::reset();
            $this->someoneElse();
        }

        $this->assertSame(3, self::stock($this->coat)['COAT-M']);
    }

    public function test_money_that_comes_late_pays_when_the_pieces_are_there(): void
    {
        $order = $this->ordered(2);
        $this->travel(50)->minutes();
        Payments::checkAll();
        $this->assertSame([OrderStatus::Expired, PaymentStatus::Expired], [$order->refresh()->status, $order->payments()->firstOrFail()->status]);
        $this->assertDatabaseCount('shop_reservations', 0);

        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($order->payments()->firstOrFail());
        $this->assertSame([OrderStatus::Paid, 1001, null, 1], [$order->refresh()->status, $order->number, $order->problem, self::stock($this->coat)['COAT-M']]);
    }

    public function test_money_that_comes_late_for_pieces_that_are_gone_needs_a_person(): void
    {
        $order = $this->ordered(3);
        $this->travel(50)->minutes();
        Payments::checkAll();
        $this->someoneElse();
        // Two of the three wait for somebody else.
        $other = $this->ordered(2);

        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($order->payments()->firstOrFail());
        $this->assertSame([OrderStatus::Paid, 'stock', 1], [$order->refresh()->status, $order->problem, $order->lines->sole()->taken]);
        $this->assertEquals(['problem' => 'stock', 'missing' => ['COAT-M' => 2]], $order->history->last()?->data);

        // The other still gets what was reserved.
        Payments::settle($other->payments()->firstOrFail());
        $this->assertSame([OrderStatus::Paid, null, 2, 0], [$other->refresh()->status, $other->problem, $other->lines->sole()->taken, self::stock($this->coat)['COAT-M']]);
    }

    public function test_a_cancelled_order_is_never_paid(): void
    {
        $order = $this->ordered();
        $payment = $order->payments->sole();
        $this->post($order->path('/give-up'))->assertRedirect('/shop/cart');
        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);
        $this->assertDatabaseCount('shop_reservations', 0);
        $this->get('/shop/cart')->assertInertia(fn (Assert $page) => $page->has('lines', 1));

        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($payment);
        $this->assertSame([OrderStatus::Cancelled, null, 'after_end', 3], [$order->refresh()->status, $order->number, $order->problem, self::stock($this->coat)['COAT-M']]);
        $this->expectException(LogicException::class);
        $order->move(OrderStatus::Paid);
    }

    public function test_who_paid_just_before_giving_up_has_bought(): void
    {
        $order = $this->ordered();
        PretendProvider::$isUsed = true;
        $this->post($order->path('/give-up'))->assertRedirect($order->path());
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);

        // And another try to pay is not started.
        $this->someoneElse();
        PretendProvider::reset();
        $order = $this->ordered();
        PretendProvider::$isUsed = true;
        $this->post($order->path('/pay'), ['provider' => 'pretend'])->assertRedirect($order->path());
        $this->assertSame([OrderStatus::Paid, 1], [$order->refresh()->status, $order->payments()->count()]);
    }

    public function test_two_payments_of_one_order_need_a_person(): void
    {
        $order = $this->ordered();
        $first = $order->payments->sole();
        $this->travel(1)->minutes();
        $this->post($order->path('/pay'), ['provider' => 'pretend'])->assertRedirectContains('https://pay.example.com/');
        $this->assertSame([PaymentStatus::Expired, 2], [$first->refresh()->status, $order->payments()->count()]);

        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($order->payments()->firstOrFail());
        Payments::settle($first);
        $this->assertSame([OrderStatus::Paid, 1001, 'twice', 2], [$order->refresh()->status, $order->number, $order->problem, self::stock($this->coat)['COAT-M']]);

        // Five times are enough.
        $this->someoneElse();
        PretendProvider::reset();
        $order = $this->ordered();

        for ($i = 0; $i < 4; $i++) {
            $this->travel(1)->minutes();
            $this->post($order->path('/pay'), ['provider' => 'pretend'])->assertSessionHasNoErrors();
        }

        $this->post($order->path('/pay'), ['provider' => 'pretend'])->assertSessionHasErrors('form');
    }

    public function test_the_money_of_who_agreed_is_taken_only_while_the_order_waits_for_it(): void
    {
        $order = $this->ordered();
        PretendProvider::$status = SeenStatus::Approved;
        Payments::settle($order->payments->sole());
        $this->assertContains('capture', PretendProvider::$calls);
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);

        $this->someoneElse();
        PretendProvider::reset();
        $order = $this->ordered();
        $this->travel(50)->minutes();
        Payments::checkAll();
        PretendProvider::$status = SeenStatus::Approved;
        Payments::settle($order->payments()->firstOrFail());
        $this->assertNotContains('capture', PretendProvider::$calls);
        $this->assertSame([OrderStatus::Expired, PaymentStatus::Expired], [$order->refresh()->status, $order->payments()->firstOrFail()->status]);
    }

    public function test_money_on_its_way_keeps_the_pieces(): void
    {
        $order = $this->ordered(3);
        PretendProvider::$status = SeenStatus::Processing;
        Payments::settle($order->payments->sole());
        $this->travel(5)->days();
        Payments::checkAll();
        $this->assertSame([OrderStatus::Pending, 0], [$order->refresh()->status, Stock::free($this->coat->variants()->firstOrFail())]);
        $this->assertSame(['placed', 'processing'], $order->history->pluck('what')->all());
        $this->get($order->path())->assertInertia(fn (Assert $page) => $page->where('order.state', 'processing')->where('pay', null)->where('giveUp', null));
        // Whoever bought can go on with a new cart.
        $this->assertDatabaseCount('shop_cart_lines', 0);

        // When it does not arrive, the pieces do not wait for the rest of the two weeks. The buyer hears of it and has a day to pay again.
        PretendProvider::$status = SeenStatus::Failed;
        Payments::settle($order->payments()->firstOrFail());
        $this->assertSame(['placed', 'processing', 'payment_failed'], $order->history()->pluck('what')->all());
        $this->assertSame(['processing', 'payment_failed'], $order->mails()->pluck('kind')->all());
        $this->travel(46)->minutes();
        Payments::checkAll();
        $this->assertSame([OrderStatus::Pending, 3], [$order->refresh()->status, Stock::free($this->coat->variants()->firstOrFail())]);
        $this->get($order->path())->assertInertia(fn (Assert $page) => $page->where('order.state', 'failed')->where('pay', $order->path('/pay')));
        PretendProvider::reset();
        $this->post($order->path('/pay'), ['provider' => 'pretend'])->assertRedirectContains('https://pay.example.com/');
        $this->assertSame(0, Stock::free($this->coat->variants()->firstOrFail()));
        $this->travel(25)->hours();
        Payments::checkAll();
        $this->assertSame([OrderStatus::Expired, 3], [$order->refresh()->status, Stock::free($this->coat->variants()->firstOrFail())]);
    }

    public function test_giving_up_never_takes_the_money_of_who_agreed(): void
    {
        $agreed = function (): Order {
            PretendProvider::reset();
            $this->someoneElse();
            $order = $this->ordered();
            PretendProvider::$status = SeenStatus::Approved;

            return $order;
        };

        $order = $agreed();
        $this->post($order->path('/give-up'))->assertRedirect('/shop/cart');
        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);
        // Its message comes later.
        Payments::settle($order->payments->sole());
        $this->assertNotContains('capture', PretendProvider::$calls);

        // By a person in the panel.
        $order = $agreed();
        Refunds::cancel($order, null);
        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);
        $this->assertNotContains('capture', PretendProvider::$calls);

        // By another cart, and by another try to pay.
        $order = $agreed();
        $this->add('COAT-M', 1);
        $second = $this->order();
        $this->assertSame([OrderStatus::Cancelled, OrderStatus::Pending], [$order->refresh()->status, $second->status]);
        $this->travel(1)->minutes();
        $this->post($second->path('/pay'), ['provider' => 'pretend'])->assertRedirectContains('https://pay.example.com/');
        $this->assertSame([OrderStatus::Pending, 2], [$second->refresh()->status, $second->payments()->count()]);
        $this->assertNotContains('capture', PretendProvider::$calls);
    }

    public function test_what_was_promised_is_kept_and_leaves_the_stock_when_it_is_sent(): void
    {
        $this->travelTo('2026-07-13 12:00');
        $variants = fn (int $stock, ?string $day) => DB::table('shop_variants')->where('sku', 'COAT-M')->update(['stock' => $stock, 'available_on' => $day, 'when_sold_out' => $day === null ? 'stop' : 'preorder']);
        $variants(1, '2026-08-01');
        $order = $this->ordered(3);
        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($order->payments->sole());
        $this->assertSame([OrderStatus::Paid, null, 1], [$order->refresh()->status, $order->problem, $order->lines->sole()->taken]);

        // Three came: two are promised.
        $variants(3, null);
        $this->assertSame(1, Stock::free($this->coat->variants()->firstOrFail()));
        $this->someoneElse();
        $this->add('COAT-M', 2)->assertSessionHasErrors('form');

        $send = fn () => DB::transaction(fn () => Order::locked($order->id)->send(null, null));
        $send();
        $this->assertSame([1, 3], [self::stock($this->coat)['COAT-M'], $order->lines()->sole()->taken]);
        // Taken back and sent again they do not leave twice.
        DB::transaction(fn () => Order::locked($order->id)->move(OrderStatus::Paid, ['undone' => true]));
        $send();
        $this->assertSame([1, 1], [self::stock($this->coat)['COAT-M'], Stock::free($this->coat->variants()->firstOrFail())]);
    }

    public function test_the_schedule_finds_a_payment_that_nobody_told_us_of(): void
    {
        $order = $this->ordered();
        $this->travel(4)->minutes();
        Payments::checkAll();
        $this->assertSame(['start'], PretendProvider::$calls);
        $this->travel(2)->minutes();
        PretendProvider::$status = SeenStatus::Paid;
        Payments::checkAll();
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
        $this->assertContains('shop-payments', array_map(fn ($event) => $event->description, app(Schedule::class)->events()));
        $this->assertContains('shop-tidy', array_map(fn ($event) => $event->description, app(Schedule::class)->events()));
    }

    public function test_an_order_does_not_end_while_the_provider_does_not_answer(): void
    {
        $order = $this->ordered();
        PretendProvider::$isDown = true;
        $this->get($order->path())->assertOk()->assertInertia(fn (Assert $page) => $page->where('order.state', 'pending'));
        $this->post($order->path('/give-up'))->assertSessionHasErrors(['form' => 'The payment service does not answer. Try again in a few minutes.']);
        $this->travel(50)->minutes();
        Payments::checkAll();
        $this->assertSame([OrderStatus::Pending, null], [$order->refresh()->status, $order->problem]);
        // Its pieces are free again all the same.
        $this->assertSame(3, Stock::free($this->coat->variants()->firstOrFail()));

        $this->travel(25)->hours();
        Payments::checkAll();
        $this->assertSame([OrderStatus::Expired, 'unreachable'], [$order->refresh()->status, $order->problem]);

        // A person saw it, and is told once.
        $order->update(['problem' => null]);
        $this->travel(2)->hours();
        Payments::checkAll();
        $this->assertNull($order->refresh()->problem);

        // It comes back, and the money was there.
        PretendProvider::reset();
        PretendProvider::$status = SeenStatus::Paid;
        $this->travel(2)->hours();
        Payments::checkAll();
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
    }

    public function test_a_provider_that_does_not_answer_locks_nobody_out(): void
    {
        $order = $this->ordered();
        PretendProvider::$isDown = true;
        $this->post('/shop/checkout', $this->form(['note' => 'Another order']))->assertSessionHasErrors('form');
        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);

        // Its page is closed by now, so nobody can pay there any more.
        $this->travel(47)->minutes();
        $this->post($order->path('/give-up'))->assertSessionHasNoErrors()->assertRedirect('/shop/cart');
        $this->assertSame([OrderStatus::Cancelled, PaymentStatus::Expired], [$order->refresh()->status, $order->payments()->firstOrFail()->status]);

        // It is still asked, and money that was there needs a person.
        PretendProvider::reset();
        PretendProvider::$status = SeenStatus::Paid;
        $this->travel(61)->minutes();
        Payments::checkAll();
        $this->assertSame([OrderStatus::Cancelled, 'after_end'], [$order->refresh()->status, $order->problem]);
    }

    public function test_an_order_with_test_keys_sells_nothing(): void
    {
        self::connect(isLive: false);
        $this->signIn();
        $order = $this->ordered();
        $this->assertTrue($order->is_test);
        $this->assertDatabaseCount('shop_reservations', 0);
        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($order->payments->sole());
        $this->assertSame([OrderStatus::Paid, null, 3], [$order->refresh()->status, $order->number, self::stock($this->coat)['COAT-M']]);
        $this->get($order->path())->assertSee('This is a test');

        // With the real keys nobody asks about it any more: they know nothing of it.
        $second = $this->ordered();
        self::connect();
        $this->post($second->path('/pay'), ['provider' => 'pretend'])->assertSessionHasErrors('form');
    }

    public function test_the_server_says_the_purchase_only_for_who_agreed(): void
    {
        Event::fake([EventConfirmed::class]);
        $visit = ['tools' => ['demo/counter'], 'address' => 'https://example.com/', 'ip' => null, 'agent' => 'x', 'cookies' => []];
        $order = $this->ordered(2);
        $this->assertNull($order->visit);
        $order->update(['visit' => $visit]);
        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($order->payments->sole());
        Payments::checkAll();
        Event::assertDispatchedTimes(EventConfirmed::class, 1);
        Event::assertDispatched(fn (EventConfirmed $event): bool => $event->id === '1001' && $event->fields->value === 20000 && $event->fields->items[0]->sku === 'COAT-M');
        $this->assertNull($order->refresh()->visit);
    }

    public function test_what_the_shop_no_longer_needs_is_deleted(): void
    {
        $paid = $this->ordered();
        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($paid->payments->sole());
        PretendProvider::reset();
        $this->someoneElse();
        $ended = $this->ordered();
        $this->post($ended->path('/give-up'));
        DB::table('shop_payment_messages')->insert(['provider' => 'pretend', 'message_id' => '1', 'type' => 'x', 'received_at' => now()]);

        $this->travel(29)->days();
        Tidy::run();
        $this->assertSame(2, Order::query()->count());
        $this->travel(70)->days();
        Tidy::run();
        $this->assertSame([$paid->id], Order::query()->pluck('id')->all());
        $this->assertDatabaseCount('shop_payment_messages', 0);

        $address = $paid->path();
        $this->travel(10)->years();
        Tidy::run();
        $paid->refresh();
        $this->assertSame([null, null, null, 1001, 10000, 'IT'], [$paid->email, $paid->email_hash, $paid->phone, $paid->number, $paid->total, $paid->country]);
        $this->assertDatabaseCount('shop_order_addresses', 0);
        $this->assertCount(1, $paid->lines()->get());
        $this->get($address)->assertNotFound();
    }

    public function test_pieces_go_back_into_the_stock(): void
    {
        $order = $this->ordered(3);
        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($order->payments->sole());
        $order->refresh();
        DB::transaction(fn () => Stock::giveBack($order, [$order->lines->sole()->id => 1]));
        $this->assertSame(1, self::stock($this->coat)['COAT-M']);
        DB::transaction(fn () => Stock::giveBack($order));
        DB::transaction(fn () => Stock::giveBack($order));
        $this->assertSame([3, 3], [self::stock($this->coat)['COAT-M'], $order->lines()->sole()->restocked]);
    }

    private function ordered(int $quantity = 1): Order
    {
        $this->add('COAT-M', $quantity)->assertSessionHasNoErrors();

        return $this->order();
    }
}
