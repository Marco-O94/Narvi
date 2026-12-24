<?php

namespace Narvi\Shop\Payments;

use InvalidArgumentException;
use Narvi\Shop\Checkout\Totals;
use Narvi\Shop\Checkout\Vat;
use Narvi\Shop\Orders\Order;

/**
 * What a refund gives back, and the VAT in it. It asks for nothing and stores nothing. When all of an order is refunded, in any number of parts, the lines, the
 * total and the VAT are exactly those of the order.
 */
final readonly class Refunded
{
    /**
     * @param  list<array{line: int, quantity: int, amount: int, restock: bool}>  $lines  as Refund stores them
     * @param  list<array{rate: int, goods: int, shipping: int, gross: int, vat: int}>  $vat  the highest rate first, only the rates with an amount
     */
    private function __construct(public int $amount, public array $lines, public int $shipping, public int $free, public array $vat) {}

    /**
     * @param  Order  $order  with its lines
     * @param  iterable<Refund>  $earlier  its refunds that did not fail, also those that are not done yet
     * @param  list<array{line: int, quantity: int, restock: bool}>  $pieces  by the id of the line, each line once
     * @param  int  $shipping  of the delivery
     * @param  int  $free  an amount that belongs to no line
     *
     * @throws InvalidArgumentException when it is more than what is left
     */
    public static function of(Order $order, iterable $earlier, array $pieces, int $shipping = 0, int $free = 0): self
    {
        $quantities = [];
        $gross = array_column($order->vat, 'gross', 'rate');
        $left = $gross;
        $deliveries = array_column($order->vat, 'shipping', 'rate');

        foreach ($earlier as $refund) {
            foreach ($refund->lines as $row) {
                $quantities[$row['line']] = ($quantities[$row['line']] ?? 0) + $row['quantity'];
            }

            foreach ($refund->vat as $row) {
                $left[$row['rate']] -= $row['gross'];
                $deliveries[$row['rate']] -= $row['shipping'];
            }
        }

        $before = self::minus($gross, $left);
        $goods = array_map(fn (): int => 0, $gross);
        $lines = [];

        foreach ($pieces as ['line' => $id, 'quantity' => $quantity, 'restock' => $restock]) {
            $line = $order->lines->firstWhere('id', $id) ?? throw new InvalidArgumentException('The order has no such line.');
            $had = $quantities[$id] ?? 0;

            if ($quantity < 1 || $had + $quantity > $line->quantity) {
                throw new InvalidArgumentException('That is more than the pieces that are left of this line.');
            }

            $upTo = fn (int $pieces): int => Vat::divide($line->paid * $pieces, $line->quantity);
            $amount = $upTo($had + $quantity) - $upTo($had);
            $lines[] = ['line' => $id, 'quantity' => $quantity, 'amount' => $amount, 'restock' => $restock];
            $goods[$line->vat_rate] += $amount;
            // So that the same line twice counts twice.
            $quantities[$id] = $had + $quantity;
        }

        $amount = array_sum($goods) + $shipping + $free;

        if ($shipping < 0 || $free < 0 || $amount < 1 || $amount > array_sum($left) || $shipping > array_sum($deliveries)) {
            throw new InvalidArgumentException('That is more than what is left to refund.');
        }

        // An earlier free amount may have taken from a rate what its lines or the delivery need now. What does not fit goes to the other rates.
        $goods = array_map(min(...), $goods, $left);
        $goods = array_combine(array_keys($gross), $goods);
        $left = self::minus($left, $goods);
        $room = array_combine(array_keys($gross), array_map(min(...), $deliveries, $left));
        $delivery = Totals::share(min($shipping, array_sum($room)), $room);
        $left = self::minus($left, $delivery);
        $rest = $amount - array_sum($goods) - array_sum($delivery);
        $others = $rest === 0 ? array_map(fn (): int => 0, $left) : Totals::share($rest, $left);
        $vat = [];

        foreach ($gross as $rate => $all) {
            $now = $goods[$rate] + $others[$rate] + $delivery[$rate];

            if ($now > 0) {
                $vat[] = ['rate' => $rate, 'goods' => $goods[$rate] + $others[$rate], 'shipping' => $delivery[$rate], 'gross' => $now, 'vat' => Vat::in($before[$rate] + $now, $rate) - Vat::in($before[$rate], $rate)];
            }
        }

        return new self($amount, $lines, $shipping, $free, $vat);
    }

    /**
     * @param  array<int, int>  $from
     * @param  array<int, int>  $amounts
     * @return array<int, int>
     */
    private static function minus(array $from, array $amounts): array
    {
        foreach ($amounts as $rate => $amount) {
            $from[$rate] -= $amount;
        }

        return $from;
    }
}
