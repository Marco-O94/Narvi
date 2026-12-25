<?php

namespace Narvi\Shop\Payments;

use App\Site;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;
use Narvi\Payments\Asked;
use Narvi\Payments\Klarna;
use Narvi\Payments\Payment as SharedPayment;
use Narvi\Payments\Providers;
use Narvi\Payments\SeenRefund;
use Narvi\Payments\Stripe;
use Narvi\Shop\Blocks;
use Narvi\Shop\Checkout\Stock;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderLine;
use Narvi\Shop\Orders\OrderStatus;

/**
 * One try to pay an order.
 *
 * @property int $order_id
 * @property-read Order $order
 */
#[Table('shop_payments')]
class Payment extends SharedPayment
{
    public function asked(): Asked
    {
        $order = $this->order;

        return new Asked(
            $order->language,
            Blocks::word('order.at', $order->language, ['site' => Site::current()->name]),
            $order->email,
            $order->path('/return'),
            $order->path(),
            $order->addresses->firstWhere('kind', 'shipping')?->data,
            $this->provider === Stripe::NAME ? self::klarna($order) : null,
        );
    }

    /**
     * Whether this order may be paid with Klarna: goods that are sent now, to a person. Null leaves it to Stripe.
     */
    public static function klarna(Order $order): ?bool
    {
        $addresses = $order->addresses->pluck('data', 'kind');

        return Klarna::offers(
            app(Providers::class)->connected()[Stripe::NAME] ?? null,
            blank($addresses['billing']['company'] ?? null) && $order->lines->every(fn (OrderLine $line): bool => $line->available_on === null),
            $order->currency,
            $addresses['shipping']['country'] ?? null,
        );
    }

    /**
     * With its cart, which comes first.
     */
    public function payable(): Order
    {
        return Order::locked($this->order_id);
    }

    public function keep(Model $payable): bool
    {
        if (! $payable instanceof Order || $payable->status !== OrderStatus::Pending) {
            return false;
        }

        $until = now()->addMinutes(10);
        $until = $payable->pay_until?->max($until) ?? $until;

        if (! Stock::reserve($payable, $until)) {
            return false;
        }

        $payable->update(['pay_until' => $until]);

        return true;
    }

    public function found(Model $payable, SeenRefund $seen, bool $mayBeTwice): Refund
    {
        return $payable instanceof Order ? Refunds::found($payable, $this, $seen, $mayBeTwice) : throw new LogicException('A payment of the shop pays an order.');
    }

    /**
     * @return Builder<self>
     */
    public function siblings(): Builder
    {
        return $this->order->payments()->getQuery();
    }

    /**
     * @return HasMany<Refund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
