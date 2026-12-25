<?php

namespace Narvi\Shop\Tests;

use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;
use Narvi\Payments\Money;
use Narvi\Shop\Checkout\Discount;
use Narvi\Shop\Checkout\Item;
use Narvi\Shop\Checkout\Totals;
use Narvi\Shop\Checkout\Way;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderLine;
use Narvi\Shop\Payments\Refund;
use Narvi\Shop\Payments\Refunded;
use PHPUnit\Framework\Attributes\TestWith;

require_once __DIR__.'/ShopTestCase.php';

/**
 * The worked examples of the plan, to the cent.
 */
class TotalsTest extends ShopTestCase
{
    public function test_two_rates_with_a_delivery(): void
    {
        $totals = Totals::of(self::shirtsAndBook(), way: self::way(590));
        $this->assertSame([5198, 0, 590, 5788, 854], [$totals->items, $totals->discount, $totals->shipping, $totals->total, $totals->vatTotal]);
        $this->assertSame([
            ['rate' => 2200, 'goods' => 3998, 'shipping' => 454, 'gross' => 4452, 'vat' => 803],
            ['rate' => 400, 'goods' => 1200, 'shipping' => 136, 'gross' => 1336, 'vat' => 51],
        ], $totals->vat);
    }

    public function test_an_amount_below_zero_keeps_its_sign(): void
    {
        $this->assertSame(['-0.05', '-1.05', '-€0.05'], [Money::decimal(-5, 'EUR'), Money::decimal(-105, 'EUR'), Money::shown(-5, 'EUR', 'en')]);
    }

    public function test_a_percentage_is_shared_among_the_lines(): void
    {
        $totals = self::example2();
        $this->assertSame([520, 5268, 778], [$totals->discount, $totals->total, $totals->vatTotal]);
        $this->assertSame([[400, 3598], [120, 1080]], array_map(fn (array $line): array => [$line['discount'], $line['paid']], $totals->lines));
        $this->assertSame([[3598, 454, 4052, 731], [1080, 136, 1216, 47]], array_map(fn (array $row): array => [$row['goods'], $row['shipping'], $row['gross'], $row['vat']], $totals->vat));
    }

    public function test_the_same_order_costs_the_same_abroad_with_another_vat(): void
    {
        $totals = self::example2([2200 => 1900, 400 => 700]);
        $this->assertSame([5268, 727], [$totals->total, $totals->vatTotal]);
        $this->assertSame([[1900, 4052, 647], [700, 1216, 80]], array_map(fn (array $row): array => [$row['rate'], $row['gross'], $row['vat']], $totals->vat));
        $this->assertSame([1900, 700], array_column($totals->lines, 'vat_rate'));

        // Two rates at home and one abroad are one sum.
        $this->assertSame([['rate' => 2500, 'goods' => 5198, 'shipping' => 0, 'gross' => 5198, 'vat' => 1040]], Totals::of(self::shirtsAndBook(), rates: [2200 => 2500, 400 => 2500])->vat);
    }

    public function test_a_rate_with_a_half_percent_and_a_code_of_an_amount(): void
    {
        $totals = Totals::of([new Item(1, 1, 1, 4990, 2550)], new Discount(['kind' => 'amount', 'value' => 500]), self::way(590, ['free_from' => 4000]));
        $this->assertSame([4490, 0, 912], [$totals->total, $totals->shipping, $totals->vatTotal]);
    }

    public function test_the_cent_that_is_left_goes_to_the_largest_remainder(): void
    {
        $totals = Totals::of([new Item(1, 1, 1, 333, 2200), new Item(2, 2, 1, 333, 2200), new Item(3, 3, 1, 334, 1000)], new Discount(['kind' => 'amount', 'value' => 100]));
        $this->assertSame([33, 33, 34], array_column($totals->lines, 'discount'));
        $this->assertSame([300, 300, 300], array_column($totals->lines, 'paid'));
        $this->assertSame([108, 27], array_column($totals->vat, 'vat'));
        // At the same remainder the earlier one.
        $this->assertSame([34, 33, 33], Totals::share(100, [1, 1, 1]));
    }

    public function test_the_delivery_can_be_free(): void
    {
        $items = self::shirtsAndBook();
        $cost = fn (?Discount $discount, Way $way): int => Totals::of($items, $discount, $way)->shipping;
        $this->assertSame([0, 590], [$cost(null, self::way(590, ['free_from' => 5198])), $cost(null, self::way(590, ['free_from' => 5199]))]);
        // The threshold is asked of what is paid for the articles.
        $this->assertSame(590, $cost(new Discount(['kind' => 'percent', 'value' => 1000]), self::way(590, ['free_from' => 5198])));
        $this->assertSame(0, $cost(new Discount(['kind' => 'shipping']), self::way(590)));
        $this->assertSame(0, $cost(null, new Way(['kind' => 'pickup'])));

        // A discount is never more than the articles, and leaves the delivery with their rates.
        $free = Totals::of($items, new Discount(['kind' => 'amount', 'value' => 99999]), self::way(590));
        $this->assertSame([5198, 590, 590], [$free->discount, $free->total, array_sum(array_column($free->vat, 'gross'))]);

        $offered = [self::way(990), self::way(590), new Way(['kind' => 'pickup'])];
        $this->assertSame([990, 590], [Totals::of($items, way: $offered[0], offered: $offered)->shipping, Totals::of($items, way: $offered[0], offered: $offered)->standardShipping]);
    }

    public function test_the_parts_always_make_the_whole(): void
    {
        mt_srand(7);

        for ($round = 0; $round < 300; $round++) {
            $items = [];

            for ($line = 1, $count = mt_rand(1, 6); $line <= $count; $line++) {
                $items[] = new Item($line, $line, mt_rand(1, 9), mt_rand(0, 4) === 0 ? 1 : mt_rand(1, 20000), [2200, 1000, 400, 0][mt_rand(0, 3)]);
            }

            $discount = [null, new Discount(['kind' => 'percent', 'value' => mt_rand(1, 10000)]), new Discount(['kind' => 'amount', 'value' => mt_rand(1, 30000)])][mt_rand(0, 2)];
            $totals = Totals::of($items, $discount, self::way(mt_rand(0, 2000)));

            $this->assertSame($totals->total, $totals->items - $totals->discount + $totals->shipping);
            $this->assertSame($totals->total, array_sum(array_column($totals->vat, 'gross')));
            $this->assertSame($totals->shipping, array_sum(array_column($totals->vat, 'shipping')));
            $this->assertSame($totals->discount, array_sum(array_column($totals->lines, 'discount')));
            $this->assertGreaterThanOrEqual(0, min([0, ...array_column($totals->lines, 'paid'), ...array_column($totals->lines, 'discount'), ...array_column($totals->vat, 'vat')]));

            if ($totals->total === 0) {
                continue;
            }

            // The refunds of all the pieces, one after the other, with a free amount among them, make exactly the order.
            $order = self::order($items, $totals);
            $earlier = [];
            $free = min(mt_rand(0, 500), $totals->total - 1);
            $free = $free === 0 ? 0 : self::refund($order, $earlier, [], 0, $free)->amount;
            $left = $totals->total - $free;

            foreach ($order->lines as $line) {
                $given = 0;

                for ($piece = 0; $piece < $line->quantity; $piece++) {
                    $next = intdiv(2 * $line->paid * ($piece + 1) + $line->quantity, 2 * $line->quantity) - $given;

                    if ($next === 0 || $next > $left) {
                        break;
                    }

                    $refunded = self::refund($order, $earlier, [['line' => $line->id, 'quantity' => 1, 'restock' => false]]);
                    $given += $refunded->amount;
                    $left -= $refunded->amount;
                }

                if ($piece === $line->quantity) {
                    $this->assertSame($line->paid, $given);
                }
            }

            $delivery = min($totals->shipping - array_sum(array_map(fn (Refund $refund): int => array_sum(array_column($refund->vat, 'shipping')), $earlier)), $left);

            if ($left > 0) {
                self::refund($order, $earlier, [], $delivery, $left - $delivery);
            }

            $this->assertSame($totals->total, array_sum(array_column($earlier, 'amount')));
            $this->assertSame($totals->vatTotal, array_sum(array_map(fn (Refund $refund): int => array_sum(array_column($refund->vat, 'vat')), $earlier)));

            foreach ($totals->vat as $row) {
                $this->assertSame($row['gross'], array_sum(array_map(fn (Refund $refund): int => array_sum(array_column(array_filter($refund->vat, fn (array $part): bool => $part['rate'] === $row['rate']), 'gross')), $earlier)));
            }
        }
    }

    public function test_a_refund_of_some_pieces(): void
    {
        $order = self::order(self::shirtsAndBook(), self::example2());
        $earlier = [];
        $first = self::refund($order, $earlier, [['line' => 1, 'quantity' => 1, 'restock' => true]]);
        $this->assertSame([1799, [['line' => 1, 'quantity' => 1, 'amount' => 1799, 'restock' => true]]], [$first->amount, $first->lines]);
        $this->assertSame([['rate' => 2200, 'goods' => 1799, 'shipping' => 0, 'gross' => 1799, 'vat' => 324]], $first->vat);

        // The rest, with the delivery: together exactly the order.
        $rest = self::refund($order, $earlier, [['line' => 1, 'quantity' => 1, 'restock' => true], ['line' => 2, 'quantity' => 1, 'restock' => false]], 590);
        $this->assertSame([5268 - 1799, 778 - 324], [$rest->amount, array_sum(array_column($rest->vat, 'vat'))]);

        // 1000 for three pieces.
        $order = self::order([new Item(1, 1, 3, 333, 2200)], Totals::of([new Item(1, 1, 3, 333, 2200)]));
        $order->lines->sole()->paid = 1000;
        $order->vat = [['rate' => 2200, 'goods' => 1000, 'shipping' => 0, 'gross' => 1000, 'vat' => 180]];
        $earlier = [];
        $amounts = [];

        for ($piece = 0; $piece < 3; $piece++) {
            $amounts[] = self::refund($order, $earlier, [['line' => 1, 'quantity' => 1, 'restock' => false]])->amount;
        }

        $this->assertSame([333, 334, 333], $amounts);
    }

    /**
     * @param  list<array{line: int, quantity: int, restock: bool}>  $pieces
     */
    #[TestWith([[['line' => 1, 'quantity' => 3, 'restock' => false]], 0, 0])]
    #[TestWith([[['line' => 1, 'quantity' => 1, 'restock' => false], ['line' => 1, 'quantity' => 2, 'restock' => false]], 0, 0])]
    #[TestWith([[['line' => 9, 'quantity' => 1, 'restock' => false]], 0, 0])]
    #[TestWith([[], 591, 0])]
    #[TestWith([[], 0, 5269])]
    #[TestWith([[], 0, 0])]
    #[TestWith([[], -5, 10])]
    public function test_nobody_gets_back_more_than_they_paid(array $pieces, int $shipping, int $free): void
    {
        $this->expectException(InvalidArgumentException::class);
        Refunded::of(self::order(self::shirtsAndBook(), self::example2()), [], $pieces, $shipping, $free);
    }

    /**
     * Refund and remember it, as the shop does.
     *
     * @param  list<Refund>  $earlier
     * @param  list<array{line: int, quantity: int, restock: bool}>  $pieces
     */
    private static function refund(Order $order, array &$earlier, array $pieces, int $shipping = 0, int $free = 0): Refunded
    {
        $refunded = Refunded::of($order, $earlier, $pieces, $shipping, $free);
        self::assertSame($refunded->amount, array_sum(array_column($refunded->vat, 'gross')));
        self::assertGreaterThanOrEqual(0, min([0, ...array_column($refunded->vat, 'vat'), ...array_column($refunded->vat, 'goods'), ...array_column($refunded->vat, 'shipping')]));
        $earlier[] = new Refund(['amount' => $refunded->amount, 'lines' => $refunded->lines, 'vat' => $refunded->vat]);

        return $refunded;
    }

    /**
     * @param  list<Item>  $items
     */
    private static function order(array $items, Totals $totals): Order
    {
        $order = new Order(['vat' => $totals->vat]);
        $order->setRelation('lines', new Collection(array_map(fn (Item $item, array $line): OrderLine => (new OrderLine(['quantity' => $item->quantity, 'paid' => $line['paid'], 'vat_rate' => $line['vat_rate']]))->forceFill(['id' => $item->line]), $items, $totals->lines)));

        return $order;
    }

    /**
     * @param  array<int, int>  $rates
     */
    private static function example2(array $rates = []): Totals
    {
        return Totals::of(self::shirtsAndBook(), new Discount(['kind' => 'percent', 'value' => 1000]), self::way(590), rates: $rates);
    }

    /**
     * Two shirts at 19.99 and a book at 12.00.
     *
     * @return list<Item>
     */
    private static function shirtsAndBook(): array
    {
        return [new Item(1, 1, 2, 1999, 2200), new Item(2, 2, 1, 1200, 400)];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private static function way(int $price, array $values = []): Way
    {
        return new Way(['kind' => 'delivery', 'price' => $price, ...$values]);
    }
}
