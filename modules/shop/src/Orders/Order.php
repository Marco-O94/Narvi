<?php

namespace Narvi\Shop\Orders;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Narvi\Shop\Checkout\Cart;
use Narvi\Shop\Checkout\Stock;
use Narvi\Shop\Customers\Withdrawal;
use Narvi\Shop\Mails\Mail;
use Narvi\Shop\Payments\Payment;
use Narvi\Shop\Payments\PaymentStatus;
use Narvi\Shop\Payments\Refund;
use Narvi\Shop\Payments\RefundStatus;
use Narvi\Shop\Selling;
use Narvi\Shop\Shop;

/**
 * What somebody ordered. Checkout::place() writes it, and nothing of it is read from the catalogue again. Amounts are in whole cents, with VAT.
 *
 * @property int $id
 * @property int|null $number the one that people use, from the moment it is paid. It is no number of an invoice. A test order has none
 * @property OrderStatus $status only move() changes it
 * @property bool $is_test paid with the test keys of a provider
 * @property string $secret_hash
 * @property string $secret whoever knows it sees the order: it is in the address of its page
 * @property int|null $cart_id
 * @property int|null $customer_id who has it in their account
 * @property string $cart_print what was ordered in few characters, against a double click
 * @property string|null $email
 * @property string|null $email_hash see emailHash()
 * @property string|null $phone
 * @property string|null $note what the buyer wrote to the shop
 * @property string $language of the buyer
 * @property string $country where it goes
 * @property string $currency
 * @property string $vat_mode "home" or "destination"
 * @property int $items_total
 * @property int $discount_total
 * @property int $shipping_total
 * @property int $standard_shipping
 * @property int $total
 * @property int $vat_total
 * @property list<array{rate: int, goods: int, shipping: int, gross: int, vat: int}> $vat
 * @property int $refunded_total
 * @property string|null $discount_code
 * @property array<string, mixed>|null $shipping
 * @property string|null $terms_hash
 * @property Carbon $accepted_at when the buyer accepted the conditions
 * @property array{tools: list<string>, address: string, ip: string|null, agent: string, cookies: array<string, string>}|null $visit from Measurement::visit(), until the order is paid or ends
 * @property string|null $problem what a person must look at, one of PROBLEMS
 * @property Carbon|null $pay_until while it is pending
 * @property string|null $carrier
 * @property string|null $tracking
 * @property Carbon $placed_at
 * @property Carbon|null $paid_at
 * @property Carbon|null $shipped_at
 * @property Carbon|null $ended_at when it expired or was cancelled
 * @property Carbon|null $anonymised_at
 * @property-read Collection<int, OrderLine> $lines
 * @property-read Collection<int, OrderAddress> $addresses
 * @property-read Collection<int, OrderEntry> $history
 * @property-read Collection<int, Payment> $payments the newest first
 * @property-read Collection<int, Refund> $refunds the newest first
 * @property-read Collection<int, Mail> $mails
 * @property-read Collection<int, Withdrawal> $withdrawals
 */
#[Table('shop_orders')]
#[Unguarded]
#[Hidden(['secret', 'secret_hash', 'visit', 'email_hash'])]
class Order extends Model
{
    /**
     * "amount": the provider received another amount. "stock": paid, and not all pieces are there. "twice": two payments arrived. "after_end": money for
     * a cancelled order arrived. "refund": money could not go back. "dispute": the buyer, or their bank, wants it back. "unreachable": the provider did not answer for a day while a payment was open.
     */
    public const array PROBLEMS = ['amount', 'stock', 'twice', 'after_end', 'refund', 'dispute', 'unreachable'];

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class, 'is_test' => 'boolean', 'secret' => 'encrypted', 'email' => 'encrypted', 'phone' => 'encrypted', 'note' => 'encrypted',
            'vat' => 'array', 'shipping' => 'array', 'visit' => 'encrypted:array', 'accepted_at' => 'datetime', 'pay_until' => 'datetime', 'placed_at' => 'datetime',
            'paid_at' => 'datetime', 'shipped_at' => 'datetime', 'ended_at' => 'datetime', 'anonymised_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<OrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class)->orderBy('position');
    }

    /**
     * @return HasMany<OrderAddress, $this>
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(OrderAddress::class);
    }

    /**
     * @return HasMany<OrderEntry, $this>
     */
    public function history(): HasMany
    {
        return $this->hasMany(OrderEntry::class)->orderBy('id');
    }

    /**
     * @return HasMany<Mail, $this>
     */
    public function mails(): HasMany
    {
        return $this->hasMany(Mail::class)->orderBy('id');
    }

    /**
     * @return HasMany<Withdrawal, $this>
     */
    public function withdrawals(): HasMany
    {
        return $this->hasMany(Withdrawal::class)->orderBy('id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * @return HasMany<Refund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * The payment that paid it. Another one that arrived later, or for an order that had ended, is no part of its amounts.
     */
    public function paidBy(): ?Payment
    {
        return $this->paid_at === null ? null : Payment::query()->where('order_id', $this->id)->where('status', PaymentStatus::Paid)->orderBy('paid_at')->orderBy('id')->first();
    }

    /**
     * The order whose page has this secret in its address.
     */
    public static function withSecret(string $secret): ?self
    {
        return self::query()->firstWhere('secret_hash', hash('sha256', $secret));
    }

    /**
     * The order with nobody else changing it, or its cart, until the end of the transaction. The cart comes first, as when an order is placed.
     */
    public static function locked(int $id): self
    {
        Cart::query()->whereKey(self::query()->whereKey($id)->value('cart_id'))->lockForUpdate()->first(['id']);

        return self::query()->lockForUpdate()->findOrFail($id);
    }

    /**
     * By which the orders of an email are found, because the email itself is encrypted.
     */
    public static function emailHash(string $email): string
    {
        return hash_hmac('sha256', Str::lower(trim($email)), (string) config('app.key'));
    }

    /**
     * The address of its page, or of one below it such as "/return".
     */
    public function path(string $below = ''): string
    {
        return Shop::path($this->language, "orders/$this->secret$below");
    }

    /**
     * Whether its page offers to withdraw. The days count from the arrival, which the shop does not know, so the offer stays 30 days longer: a person judges
     * what comes late.
     */
    public function canBeWithdrawn(): bool
    {
        return in_array($this->status, [OrderStatus::Paid, OrderStatus::Shipped], true) && $this->anonymised_at === null && $this->lines->contains(fn (OrderLine $line): bool => $line->withdrawal && $this->leftOf($line) > 0)
            && ($this->shipped_at === null || $this->shipped_at > now()->subDays(Selling::current()['withdrawal_days'] + 30));
    }

    /**
     * The pieces of a line that were not refunded, those of a refund that is under way neither.
     */
    public function leftOf(OrderLine $line): int
    {
        return $line->quantity - $this->refunds->where('status', '!=', RefundStatus::Failed)->flatMap(fn (Refund $refund): array => $refund->lines)->where('line', $line->id)->sum('quantity');
    }

    /**
     * The only way from one state to another. Call it with the order locked().
     *
     * @param  array<string, mixed>  $data  for the history
     *
     * @throws LogicException when an order in this state cannot go there
     */
    public function move(OrderStatus $to, array $data = [], ?int $userId = null): void
    {
        if (! in_array($to, $this->status->next(), true)) {
            throw new LogicException("An order cannot go from \"{$this->status->value}\" to \"$to->value\".");
        }

        $isNew = $to === OrderStatus::Paid && $this->status !== OrderStatus::Shipped;
        $hasEnded = in_array($to, [OrderStatus::Expired, OrderStatus::Cancelled], true);

        if ($isNew && ! $this->is_test) {
            // Only paid orders get one, so there are no gaps.
            $this->number = (int) DB::selectOne("update shop_counters set value = value + 1 where name = 'orders' returning value", [], false)->value;
        }

        $this->update([
            'status' => $to,
            'pay_until' => null,
            ...$isNew ? ['paid_at' => now(), 'ended_at' => null] : [],
            ...$hasEnded ? ['ended_at' => now()] : [],
            // A test counts for no tool, and an order that ended has nothing to tell them.
            ...$hasEnded || $this->is_test ? ['visit' => null] : [],
            'shipped_at' => $to === OrderStatus::Shipped ? now() : null,
        ]);
        $this->tell($to->value, $data, $userId);
    }

    /**
     * Say that a person must look at it.
     *
     * @param  value-of<self::PROBLEMS>  $problem
     * @param  array<string, mixed>  $data
     */
    public function flag(string $problem, array $data = []): void
    {
        $this->update(['problem' => $problem]);
        $this->tell('problem', ['problem' => $problem, ...$data]);
    }

    /**
     * Write it in the history, and send it to whoever listens.
     *
     * @param  array<string, mixed>  $data  amounts and codes, never a name or an address
     */
    public function tell(string $what, array $data = [], ?int $userId = null): void
    {
        $this->history()->create(['at' => now(), 'what' => $what, 'user_id' => $userId, 'data' => $data]);
        OrderChanged::dispatch($this, $what, $data);
    }

    /**
     * Mark a paid one as sent, or as handed over.
     */
    public function send(?string $carrier, ?string $tracking, ?int $userId = null): void
    {
        if (! $this->is_test) {
            Stock::takeOwed($this);
        }

        $this->fill(['carrier' => $carrier, 'tracking' => $tracking]);
        $this->move(OrderStatus::Shipped, userId: $userId);
    }

    /**
     * Forget who bought it. What was sold, the amounts, the country and the VAT stay for the books, and its page has no address any more.
     */
    public function anonymise(): void
    {
        DB::transaction(function (): void {
            $secret = Str::random(48);
            $this->addresses()->delete();
            $this->mails()->delete();
            $this->withdrawals()->delete();
            DB::table('shop_discount_uses')->where('order_id', $this->id)->update(['email_hash' => null]);
            $this->update(['email' => null, 'email_hash' => null, 'phone' => null, 'note' => null, 'carrier' => null, 'tracking' => null, 'visit' => null, 'customer_id' => null, 'secret' => $secret, 'secret_hash' => hash('sha256', $secret), 'anonymised_at' => now()]);
        });
    }
}
