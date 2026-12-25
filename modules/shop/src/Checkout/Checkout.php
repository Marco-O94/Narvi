<?php

namespace Narvi\Shop\Checkout;

use App\Models\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\ProviderUnreachable;
use Narvi\Shop\Blocks;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Payments\Payment;
use Narvi\Shop\Payments\Payments;
use Narvi\Shop\Selling;
use Throwable;

/**
 * Makes an order of a cart.
 */
final class Checkout
{
    /** What a provider takes at least and at most, in the smallest unit of the currency. */
    private const int LEAST = 50;

    public const int MOST = 99_999_999;

    /**
     * What a cart costs now.
     *
     * @param  string|null  $country  where it goes, null while nobody chose it: then without the delivery
     * @param  int|null  $wayId  the chosen way. When it does not go there, the cheapest delivery takes its place
     */
    public static function offer(Cart $cart, string $language, ?string $country = null, ?int $wayId = null): Offer
    {
        $items = $cart->items($language);
        $sum = array_sum(array_map(fn (Item $item): int => $item->total(), $items));
        // Nobody can order more, so nothing else is computed of it.
        $isPayable = $sum <= self::MOST;
        $discount = $isPayable && $cart->code !== null ? Discount::query()->firstWhere('code', $cart->code) : null;
        $problem = $cart->code === null || ! $isPayable ? null : ($discount === null ? Blocks::word('cart.code_unknown', $language) : $discount->problem($sum, $cart->order_id, $language));
        $discount = $problem === null ? $discount : null;
        $ways = [];
        $way = null;
        $rates = [];
        $staying = [];

        if ($country !== null && $isPayable && $items !== []) {
            $rates = Vat::charged(array_values(array_unique(array_column($items, 'vatRate'))), [$country])[$country];
            $staying = array_values(array_unique(array_map(fn (Item $item): string => $item->title, array_filter($items, fn (Item $item): bool => ! isset($rates[$item->vatRate])))));
            $ways = [...$staying === [] ? Delivery::to($country) : [], ...Delivery::pickups()];
            $way = array_find($ways, fn (Way $way): bool => $way->id === $wayId) ?? $ways[0] ?? null;
        }

        // Who comes to the shop buys there, wherever they live.
        $totals = Totals::of($items, $discount, $way, $ways, $way?->isPickup() ? [] : $rates);
        $seen = hash('sha256', (string) json_encode([
            array_map(fn (Item $item): array => [$item->variantId, $item->quantity, $item->unit, $item->currency, $item->availableOn], $items), $totals, $discount?->code, $way?->id, $way?->copy($language),
            // What the buyer accepts.
            array_map(fn (Page $page): array => [$page->id, $page->revision], Selling::pages($language)),
        ]));

        return new Offer($items, $totals, $seen, $discount, $problem, $ways, $way, $staying);
    }

    /**
     * Write the order of what the visitor saw, reserve its pieces and prepare its payment. The same form sent twice makes one order.
     *
     * @param  array{email: string, phone: string|null, note: string|null, shipping: array<string, string|null>|null, billing: array<string, string|null>, country: string, way: int, customer: int|null}  $buyer  "shipping" is null for a pickup
     * @param  string  $choice  of Providers::choices(), so that another one makes another payment
     * @param  string  $seen  from offer(), as the page showed it
     * @param  string  $terms  the conditions that the buyer accepts, as they are now
     * @param  array{tools: list<string>, address: string, ip: string|null, agent: string, cookies: array<string, string>}|null  $visit  from Measurement::visit()
     *
     * @throws ValidationException when something changed since the visitor looked, or cannot be bought
     */
    public static function place(Cart $cart, array $buyer, string $choice, bool $isTest, string $language, string $seen, string $terms, ?array $visit): Payment
    {
        // Each round gives up one order that this cart made before, which needs the provider and so no transaction.
        for ($round = 0; $round < 3; $round++) {
            $answer = DB::transaction(fn (): Order|Payment => self::write($cart->id, $buyer, $choice, $isTest, $language, $seen, $terms, $visit));

            if ($answer instanceof Payment) {
                return $answer;
            }

            try {
                Payments::giveUp($answer);
            } catch (Throwable $exception) {
                if (! $exception instanceof ProviderUnreachable) {
                    report($exception);
                }

                break;
            }
        }

        throw self::refusal('checkout.busy', $language);
    }

    /**
     * @param  array{email: string, phone: string|null, note: string|null, shipping: array<string, string|null>|null, billing: array<string, string|null>, country: string, way: int, customer: int|null}  $buyer
     * @param  array{tools: list<string>, address: string, ip: string|null, agent: string, cookies: array<string, string>}|null  $visit
     * @return Order|Payment the payment to start, or an earlier order that must be given up first
     */
    private static function write(int $cartId, array $buyer, string $choice, bool $isTest, string $language, string $seen, string $terms, ?array $visit): Order|Payment
    {
        $cart = Cart::query()->lockForUpdate()->findOrFail($cartId);
        $print = hash('sha256', (string) json_encode([$seen, $buyer, $choice, $isTest, $language]));
        $former = $cart->order_id === null ? null : Order::query()->lockForUpdate()->find($cart->order_id);

        if ($former?->status === OrderStatus::Pending) {
            $payment = $former->payments()->first();

            // The second click, or a visitor who came back to the same page.
            return $former->cart_print === $print && $former->pay_until > now() && $payment !== null && ($payment->status === PaymentStatus::Processing || ($payment->status->isUnderWay() && $payment->closes_at > now()))
                ? $payment
                : $former;
        }

        Discount::lock($cart->code);
        Stock::lock($cart->lines()->pluck('variant_id')->all());
        $offer = self::offer($cart, $language, $buyer['country'], $buyer['way']);
        $items = $offer->items;
        $totals = $offer->totals;
        $way = $offer->way;

        if ($totals->total < self::LEAST || $totals->total > self::MOST) {
            throw self::refusal('checkout.amount', $language);
        }

        if (! $offer->canBeOrdered() || $way === null || ! hash_equals($offer->seen, $seen)) {
            throw self::refusal('checkout.changed', $language);
        }

        $emailHash = Order::emailHash($buyer['email']);

        if ($offer->discount?->isUsedUpBy($emailHash)) {
            throw self::refusal('checkout.code_used', $language);
        }

        ['country' => $home, 'vat_mode' => $mode] = Selling::current();
        $country = $way->isPickup() ? (string) $home : $buyer['country'];
        $termsHash = hash('sha256', "$language\n$terms");
        DB::table('shop_terms')->insertOrIgnore(['hash' => $termsHash, 'language' => $language, 'text' => $terms, 'created_at' => now()]);

        $secret = Str::random(48);
        $until = now()->addMinutes(Payments::MINUTES);
        $order = Order::query()->create([
            'status' => OrderStatus::Pending, 'is_test' => $isTest, 'secret_hash' => hash('sha256', $secret), 'secret' => $secret, 'cart_id' => $cart->id, 'cart_print' => $print,
            'email' => $buyer['email'], 'email_hash' => $emailHash, 'customer_id' => $buyer['customer'], 'phone' => $buyer['phone'], 'note' => $buyer['note'],
            'language' => $language, 'country' => $country, 'currency' => $items[0]->currency, 'vat_mode' => $country === $home ? 'home' : $mode,
            'items_total' => $totals->items, 'discount_total' => $totals->discount, 'shipping_total' => $totals->shipping, 'standard_shipping' => $totals->standardShipping,
            'total' => $totals->total, 'vat_total' => $totals->vatTotal, 'vat' => $totals->vat,
            'discount_code' => $offer->discount?->code, 'shipping' => $way->copy($language), 'terms_hash' => $termsHash,
            'accepted_at' => now(), 'visit' => $isTest ? null : $visit, 'pay_until' => $until, 'placed_at' => now(),
        ]);

        foreach ($items as $position => $item) {
            $line = $totals->lines[$position];
            $order->lines()->create([
                'variant_id' => $item->variantId, 'product_id' => $item->productId, 'sku' => $item->sku, 'title' => $item->title, 'options' => $item->options, 'picture' => $item->picture,
                'quantity' => $item->quantity, 'unit_price' => $item->unit, 'list_price' => $item->before, 'total' => $line['total'], 'discount' => $line['discount'], 'paid' => $line['paid'],
                'vat_rate' => $line['vat_rate'], 'home_vat_rate' => $item->vatRate, 'withdrawal' => $item->withdrawal, 'available_on' => $item->availableOn, 'position' => $position,
            ]);
        }

        foreach (array_filter(['shipping' => $buyer['shipping'], 'billing' => $buyer['billing']]) as $kind => $address) {
            $order->addresses()->create(['kind' => $kind, 'data' => $address]);
        }

        Discount::claim($order);

        if (! Stock::reserve($order, $until)) {
            throw self::refusal('checkout.changed', $language);
        }

        $cart->update(['order_id' => $order->id, 'country' => $buyer['country'], 'way_id' => $way->id]);
        $order->tell('placed', ['total' => $order->total, 'currency' => $order->currency]);

        return Payments::add($order, $choice);
    }

    private static function refusal(string $word, string $language): ValidationException
    {
        return ValidationException::withMessages(['form' => Blocks::word($word, $language)]);
    }
}
