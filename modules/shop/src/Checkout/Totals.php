<?php

namespace Narvi\Shop\Checkout;

/**
 * What an order costs, all in whole cents and with VAT. It asks for nothing and stores nothing: the same items give the same totals.
 *
 * The price that a visitor sees is the price in every country: the rate of the destination changes how much of it is VAT.
 */
final readonly class Totals
{
    /**
     * @param  list<array{total: int, discount: int, paid: int, vat_rate: int}>  $lines  one for each item, in the same order
     * @param  int  $standardShipping  the cheapest delivery that was offered: what a withdrawal gives back at most
     * @param  list<array{rate: int, goods: int, shipping: int, gross: int, vat: int}>  $vat  the highest rate first
     */
    public function __construct(
        public array $lines,
        public int $items,
        public int $discount,
        public int $shipping,
        public int $standardShipping,
        public int $total,
        public int $vatTotal,
        public array $vat,
    ) {}

    /**
     * @param  list<Item>  $items  together at most Checkout::MOST
     * @param  list<Way>  $offered  all that the visitor could choose
     * @param  array<int, int>  $rates  the rate that is charged, by that of the country of the shop. One that is not there stays as it is
     */
    public static function of(array $items, ?Discount $discount = null, ?Way $way = null, array $offered = [], array $rates = []): self
    {
        $totals = array_map(fn (Item $item): int => $item->total(), $items);
        $sum = array_sum($totals);
        $off = $discount?->amountOf($sum) ?? 0;
        $parts = self::share($off, $totals);
        $lines = [];
        $goods = [];

        foreach ($items as $index => $item) {
            $rate = $rates[$item->vatRate] ?? $item->vatRate;
            $lines[] = ['total' => $totals[$index], 'discount' => $parts[$index], 'paid' => $totals[$index] - $parts[$index], 'vat_rate' => $rate];
            $goods[$rate] = ($goods[$rate] ?? 0) + $totals[$index] - $parts[$index];
        }

        krsort($goods);
        $costs = fn (Way $way): int => $way->costs($sum - $off, $discount);
        $shipping = $way === null ? 0 : $costs($way);
        $deliveries = array_map($costs, array_filter($offered, fn (Way $way): bool => ! $way->isPickup()));
        // The delivery follows the goods: each rate gets its part.
        $shares = self::share($shipping, $goods);
        $vat = [];

        foreach ($goods as $rate => $amount) {
            $gross = $amount + $shares[$rate];
            $vat[] = ['rate' => $rate, 'goods' => $amount, 'shipping' => $shares[$rate], 'gross' => $gross, 'vat' => Vat::in($gross, $rate)];
        }

        return new self($lines, $sum, $off, $shipping, $deliveries === [] ? 0 : min($deliveries), $sum - $off + $shipping, array_sum(array_column($vat, 'vat')), $vat);
    }

    /**
     * Share an amount in proportion to the weights, without losing a cent: those that are left go one each to the largest remainders, and at the same remainder
     * to the earlier one. No part is larger than its weight when the amount is not larger than all of them.
     *
     * @template TKey of int
     *
     * @param  array<TKey, int>  $weights
     * @return array<TKey, int>
     */
    public static function share(int $amount, array $weights): array
    {
        $sum = array_sum($weights);

        if ($sum === 0) {
            // Goods that a discount made free: the parts are equal.
            $weights = array_map(fn (): int => 1, $weights);
            $sum = count($weights);
        }

        $parts = array_map(fn (int $weight): int => intdiv($amount * $weight, $sum), $weights);
        $remainders = array_map(fn (int $weight): int => $amount * $weight % $sum, $weights);
        // PHP keeps the order of equal ones.
        arsort($remainders);

        foreach (array_slice(array_keys($remainders), 0, $amount - array_sum($parts)) as $key) {
            $parts[$key]++;
        }

        return $parts;
    }
}
