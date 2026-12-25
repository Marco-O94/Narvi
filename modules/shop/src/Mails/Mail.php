<?php

namespace Narvi\Shop\Mails;

use App\Site;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Narvi\Core\Mails\WaitingMail;
use Narvi\Payments\PaymentStatus;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderChanged;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Payments\Payments;
use Narvi\Shop\Selling;

/**
 * A mail of the shop. What is not in the order is in its data.
 *
 * @property int|null $order_id
 * @property-read Order|null $order
 */
#[Table('shop_mails')]
class Mail extends WaitingMail
{
    /** Those that begin with "shop_" are for the shop, and the others for who bought. */
    public const array KINDS = ['processing', 'payment_failed', 'confirmation', 'shipped', 'cancelled', 'refunded', 'withdrawal', 'orders', 'sign_in', 'shop_order', 'shop_problem', 'shop_withdrawal'];

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Write one. Without an address, as in an order that forgot its buyer, there is none.
     *
     * @param  value-of<self::KINDS>  $kind
     * @param  array<string, mixed>|null  $data
     */
    public static function add(string $kind, string $key, ?string $to, string $language, ?Order $order = null, ?array $data = null): void
    {
        if ($to !== null) {
            self::query()->createOrFirst(['kind' => $kind, 'key' => $key], ['order_id' => $order?->id, 'to' => $to, 'language' => $language, 'data' => $data, 'status' => 'waiting', 'try_at' => now(), 'created_at' => now()]);
        }
    }

    /**
     * One for whoever keeps the shop.
     *
     * @param  value-of<self::KINDS>  $kind
     * @param  array<string, mixed>|null  $data
     */
    public static function tellShop(string $kind, string $key, ?Order $order = null, ?array $data = null): void
    {
        ['orders_email' => $email, 'seller' => $seller] = Selling::current();
        self::add($kind, $key, $email ?? $seller['email'], Site::current()->language, $order, $data);
    }

    /**
     * The listener of OrderChanged.
     */
    public static function about(OrderChanged $changed): void
    {
        $order = $changed->order;

        if ($changed->what === 'paid' && ($changed->data['undone'] ?? false) === true) {
            // It was not sent after all: a mail that says so must not leave any more.
            self::query()->where('order_id', $order->id)->where('kind', 'shipped')->where('status', 'waiting')->delete();

            return;
        }

        [$kind, $key, $data] = match ($changed->what) {
            'processing' => ['processing', "$order->id", null],
            'payment_failed' => ['payment_failed', (string) $changed->data['payment'], null],
            'paid' => ['confirmation', "$order->id", null],
            // One for each time, because the first may have been a mistake.
            'shipped' => ['shipped', (string) Str::uuid(), null],
            // Whoever never paid gave it up, and knows.
            'cancelled' => [$order->paid_at === null ? null : 'cancelled', "$order->id", null],
            'refunded' => ['refunded', (string) $changed->data['refund'], ['refund' => $changed->data['refund'], 'amount' => $changed->data['amount'], 'currency' => $changed->data['currency']]],
            default => [null, '', null],
        };

        if ($kind !== null) {
            self::add($kind, $key, $order->email, $order->language, $order, $data);
        }

        if ($changed->what === 'paid') {
            self::tellShop('shop_order', "$order->id", $order);
        } elseif ($changed->what === 'problem') {
            self::tellShop('shop_problem', (string) Str::uuid(), $order, ['problem' => $changed->data['problem']]);
        }
    }

    /**
     * What came since has a mail of its own, or whoever would read this did it.
     */
    public function isCurrent(): bool
    {
        $order = $this->order;

        return $order === null || match ($this->kind) {
            'processing' => $order->status === OrderStatus::Pending && $order->payments()->where('status', PaymentStatus::Processing)->exists(),
            // When nobody can pay it any more, it says so: nobody else tells who thought that the money was on its way. Not while money may still come.
            'payment_failed' => $this->canBePaid() || (in_array($order->status, [OrderStatus::Pending, OrderStatus::Expired], true)
                && $order->payments()->where(fn (Builder $query) => $query->whereIn('status', [PaymentStatus::Paid, PaymentStatus::Processing, PaymentStatus::Review])->orWhereNotNull('check_at'))->doesntExist()),
            'confirmation', 'shop_order' => in_array($order->status, [OrderStatus::Paid, OrderStatus::Shipped], true),
            'shop_problem' => $order->problem !== null,
            default => true,
        };
    }

    /**
     * Whether the buyer can still pay the order. It can wait for a day more after the last try.
     */
    public function canBePaid(): bool
    {
        return $this->order !== null && $this->order->pay_until > now() && Payments::canTryAgain($this->order);
    }

    protected function letter(): Letter
    {
        return new Letter($this);
    }

    protected static function counters(): string
    {
        return 'shop_counters';
    }
}
