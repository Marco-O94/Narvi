<?php

namespace Narvi\Shop\Checkout;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Narvi\Shop\Blocks;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderLine;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Product;
use Narvi\Shop\Variant;

/**
 * The pieces of the variants, and who may have them. The stock goes down only when an order is paid: until then its pieces are reserved for some minutes.
 *
 * What writes here runs in a transaction that already holds the order.
 */
final class Stock
{
    /**
     * How many pieces are for others, by the id of the variant: they wait for a payment, or are owed to a paid order that was not sent yet.
     *
     * @param  array<int, int>  $variants
     * @param  int|null  $except  the order that asks
     * @return array<int, int>
     */
    public static function reserved(array $variants, ?int $except = null): array
    {
        $waiting = self::waiting($variants, $except);
        $owed = self::owed($variants, $except);
        $sums = [];

        foreach (array_keys($waiting + $owed) as $id) {
            $sums[$id] = ($waiting[$id] ?? 0) + ($owed[$id] ?? 0);
        }

        return $sums;
    }

    /**
     * @param  array<int, int>  $variants
     * @return array<int, int>
     */
    private static function waiting(array $variants, ?int $except): array
    {
        return self::sums(Reservation::query()->whereIn('variant_id', $variants)->where('expires_at', '>', now())
            ->when($except !== null, fn (Builder $query) => $query->where('order_id', '!=', $except))->selectRaw('variant_id, sum(quantity) as pieces'));
    }

    /**
     * What the paid orders did not get yet: articles that were sold before they are there, and pieces that were missing.
     *
     * @param  array<int, int>  $variants
     * @return array<int, int>
     */
    private static function owed(array $variants, ?int $except): array
    {
        return self::sums(OrderLine::query()->whereIn('variant_id', $variants)
            ->whereIn('order_id', Order::query()->where('status', OrderStatus::Paid)->where('is_test', false)->when($except !== null, fn (Builder $query) => $query->where('id', '!=', $except))->select('id'))
            ->selectRaw('variant_id, sum(greatest(0, quantity - refunded_quantity - taken + restocked)) as pieces'));
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @return array<int, int>
     */
    private static function sums(Builder $query): array
    {
        /** @var array<int, int|string> $sums */
        $sums = $query->groupBy('variant_id')->pluck('pieces', 'variant_id')->all();

        return array_map(intval(...), $sums);
    }

    /**
     * How many pieces an order can have now. What is reserved for it stays its own, also when another one is owed some since.
     *
     * @param  Collection<int, Variant>  $variants  locked
     * @return array<int, int> by the id of the variant
     */
    private static function freeFor(Order $order, Collection $variants): array
    {
        $waiting = self::waiting($variants->modelKeys(), $order->id);
        $owed = self::owed($variants->modelKeys(), $order->id);
        $own = self::sums(Reservation::query()->where('order_id', $order->id)->where('expires_at', '>', now())->selectRaw('variant_id, sum(quantity) as pieces'));

        return $variants->map(function (Variant $variant) use ($waiting, $owed, $own): int {
            $free = $variant->stock - ($waiting[$variant->id] ?? 0);

            return max(0, $free - ($owed[$variant->id] ?? 0), min($free, $own[$variant->id] ?? 0));
        })->all();
    }

    /**
     * How many pieces of a variant this order, or anybody, can have now.
     */
    public static function free(Variant $variant, ?int $except = null): int
    {
        return max(0, $variant->stock - (self::reserved([$variant->id], $except)[$variant->id] ?? 0));
    }

    /**
     * Why this many pieces cannot be bought, for the visitor, or null when they can.
     */
    public static function refusal(Variant $variant, int $quantity, int $reserved, string $language): ?string
    {
        return match (true) {
            $quantity <= $variant->stock - $reserved, $variant->owes() => null,
            $variant->stock === 0 => Blocks::word('cart.sold_out', $language),
            $quantity > $variant->stock => Blocks::word('cart.left', $language, ['count' => $variant->stock]),
            default => Blocks::word('cart.reserved', $language),
        };
    }

    /**
     * Keep the pieces of an order for it until a moment. A variant that is ordered before it is there gives what it has, and owes the rest.
     *
     * @return bool false when pieces are missing, and then nothing changed
     */
    public static function reserve(Order $order, CarbonInterface $until): bool
    {
        $variants = self::lock($order->lines->pluck('variant_id')->filter()->all());
        $free = self::freeFor($order, $variants);
        $rows = [];

        foreach ($order->lines as $line) {
            $variant = $variants->get($line->variant_id);

            if ($variant === null || ($line->quantity > $free[$variant->id] && $line->available_on === null && ! $variant->owes())) {
                return false;
            }

            $rows[] = ['order_id' => $order->id, 'variant_id' => $variant->id, 'quantity' => min($free[$variant->id], $line->quantity), 'expires_at' => $until];
        }

        // Whoever tries the shop with test keys takes nothing from a buyer.
        if (! $order->is_test) {
            Reservation::query()->upsert($rows, ['order_id', 'variant_id'], ['quantity', 'expires_at']);
        }

        return true;
    }

    /**
     * Take the pieces of a paid order out of the stock, as many as there are, and end its reservations. Not those that wait for the payment of another.
     *
     * @return bool false when pieces are missing that nobody announced as coming later
     */
    public static function take(Order $order): bool
    {
        $variants = self::lock($order->lines->pluck('variant_id')->filter()->all());
        $free = self::freeFor($order, $variants);
        $isAllThere = true;

        foreach ($order->lines as $line) {
            $variant = $variants->get($line->variant_id);
            $taken = $variant === null ? 0 : min($line->quantity, $free[$variant->id]);
            $isAllThere = $isAllThere && ($taken === $line->quantity || $line->available_on !== null);
            $line->update(['taken' => $taken]);

            if ($variant !== null && $taken > 0) {
                // The revision stays: it is for what people write, and a stock that an order lowered is not lost when they save.
                $variant->update(['stock' => $variant->stock - $taken]);
            }
        }

        Reservation::query()->where('order_id', $order->id)->delete();

        return $isAllThere;
    }

    /**
     * Take what a paid order still owed out of the stock, because it is sent now. As many as there are: a person can send what nobody counted.
     */
    public static function takeOwed(Order $order): void
    {
        $variants = self::lock($order->lines->pluck('variant_id')->filter()->all());

        foreach ($order->lines as $line) {
            $variant = $variants->get($line->variant_id);
            $taken = $variant === null ? 0 : min($variant->stock, max(0, $line->quantity - $line->refunded_quantity - $line->taken + $line->restocked));

            if ($taken > 0) {
                $line->update(['taken' => $line->taken + $taken]);
                $variant->update(['stock' => $variant->stock - $taken]);
            }
        }
    }

    /**
     * End the reservations of an order, and put pieces that it took back into the stock.
     *
     * @param  array<int, int>|null  $pieces  by the id of the line, null for all that it still has
     */
    public static function giveBack(Order $order, ?array $pieces = null): void
    {
        $variants = self::lock($order->lines->pluck('variant_id')->filter()->all());

        foreach ($order->lines as $line) {
            $back = min($line->taken - $line->restocked, $pieces === null ? PHP_INT_MAX : $pieces[$line->id] ?? 0);

            if ($back > 0) {
                $line->update(['restocked' => $line->restocked + $back]);
                $variant = $variants->get($line->variant_id);
                $variant?->update(['stock' => $variant->stock + $back]);
            }
        }

        Reservation::query()->where('order_id', $order->id)->delete();
    }

    /**
     * Whoever changes a product holds it first, and so does this: the stock is then that of now, and stays it until the end of the transaction.
     *
     * @param  array<int, int>  $variants
     * @return Collection<int, Variant> by id, also those that were taken away
     */
    public static function lock(array $variants): Collection
    {
        Product::withTrashed()->whereIn('id', Variant::withTrashed()->whereKey($variants)->select('product_id'))->orderBy('id')->lockForUpdate()->pluck('id');

        return Variant::withTrashed()->whereKey($variants)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }
}
