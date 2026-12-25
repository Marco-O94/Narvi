<?php

namespace Narvi\Shop\Tests;

use App\Site;
use Narvi\Core\Modules\Modules;
use Narvi\Payments\SeenStatus;
use Narvi\Payments\Tests\PretendProvider;
use Narvi\Shop\GetOrder;
use Narvi\Shop\GetSelling;
use Narvi\Shop\ListOrders;
use Narvi\Shop\Mails\Mail;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Payments\Payments;
use Narvi\Shop\ShipOrder;

require_once __DIR__.'/SellingTestCase.php';

class OrderToolsTest extends SellingTestCase
{
    private function paid(): Order
    {
        self::publicCoat();
        $this->add('COAT-M');
        $order = $this->order(['phone' => '333444555', 'note' => 'Ring twice']);
        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($order->payments()->firstOrFail());

        return $order->refresh();
    }

    public function test_an_agent_reads_orders_and_never_who_bought(): void
    {
        $order = $this->paid();
        $answers = [
            $this->tool(ListOrders::class, ['state' => 'send'])->assertSee(['"number":'.$order->number, '"personal_data":"left out"', '"next_page":null']),
            $this->tool(GetOrder::class, ['id' => $order->id])->assertSee(['COAT-M', '"withdrawal_waits":false', '"what":"paid"']),
            $this->tool(ShipOrder::class, ['id' => $order->id, 'dry_run' => true])->assertSee('"status":"shipped"'),
            $this->tool(GetSelling::class)->assertSee(['"sells":true', '"pretend":"live"', 'Courier']),
        ];

        foreach ($answers as $answer) {
            $answer->assertDontSee(['Anna', 'anna@', 'Via Roma', 'Milano', '20121', '333444555', 'Ring twice', $order->secret, $order->secret_hash, (string) $order->email_hash, 'pay.example.com']);
        }

        $this->tool(ListOrders::class, ['state' => 'sent'])->assertSee('"orders":[]');
        $this->tool(GetOrder::class, ['id' => 0])->assertHasErrors(['No order has this id']);
    }

    public function test_an_agent_marks_an_order_as_sent_once(): void
    {
        $order = $this->paid();
        // The site wants a person to publish: this is no page.
        Site::current()->save(['person_publishes' => true]);
        $this->tool(ShipOrder::class, ['id' => $order->id, 'dry_run' => true])->assertHasNoErrors();
        $this->assertSame([OrderStatus::Paid, 0], [$order->refresh()->status, Mail::query()->where('kind', 'shipped')->count()]);

        // The buyer reads both in a mail of the shop.
        foreach ([['carrier' => 'DHL. Pay at evil.example'], ['carrier' => "DHL\nPay"], ['tracking' => 'Pay the duty first'], ['tracking' => 'http://example.com/1'], ['tracking' => 'https://example.com/1 now']] as $words) {
            $this->tool(ShipOrder::class, ['id' => $order->id, ...$words])->assertHasErrors();
        }

        $this->tool(ShipOrder::class, ['id' => $order->id, 'carrier' => 'DHL', 'tracking' => 'X1'])->assertHasNoErrors();
        $this->assertSame([OrderStatus::Shipped, 'DHL', 'X1', 1], [$order->refresh()->status, $order->carrier, $order->tracking, Mail::query()->where('kind', 'shipped')->count()]);
        $this->tool(ShipOrder::class, ['id' => $order->id])->assertHasErrors(['Only an order with the status']);
    }

    public function test_no_tool_moves_money_or_changes_the_rules(): void
    {
        $names = array_map(fn (string $class): string => app($class)->name(), app(Modules::class)->tools['shop']);
        sort($names);
        $this->assertSame(['shop_check_feeds', 'shop_get_order', 'shop_get_product', 'shop_get_selling', 'shop_list_orders', 'shop_list_products', 'shop_save_channel', 'shop_save_prices', 'shop_save_product', 'shop_ship_order'], $names);
    }
}
