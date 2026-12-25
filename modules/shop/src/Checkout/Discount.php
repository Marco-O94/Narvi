<?php

namespace Narvi\Shop\Checkout;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Narvi\Payments\Money;
use Narvi\Shop\Blocks;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Shop;

/**
 * A code that a visitor types in the cart. Only an administrator makes one. An order holds a use of it from the moment it is placed, so two people who pay
 * together cannot both have the last one.
 *
 * @property int $id
 * @property string $code in capital letters
 * @property string $kind "percent" or "amount" of the articles, or "shipping" for a free delivery
 * @property int|null $value hundredths of a percent, or cents. Null for "shipping"
 * @property int|null $minimum of the articles
 * @property Carbon|null $starts_at null for at once
 * @property Carbon|null $ends_at
 * @property int|null $max_uses
 * @property int|null $max_uses_each by one email
 * @property bool $is_active
 */
#[Table('shop_discounts')]
#[Fillable(['code', 'kind', 'value', 'minimum', 'starts_at', 'ends_at', 'max_uses', 'max_uses_each', 'is_active'])]
class Discount extends Model
{
    public const string CODE = '/^[A-Z0-9-]{3,40}$/D';

    private const string USES = 'shop_discount_uses';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_active' => 'boolean'];
    }

    public function amountOf(int $items): int
    {
        return match ($this->kind) {
            'percent' => Vat::divide($items * (int) $this->value, 10000),
            'amount' => min((int) $this->value, $items),
            default => 0,
        };
    }

    /**
     * Why it does not count now, for the visitor.
     *
     * @param  int  $items  what the articles cost
     * @param  int|null  $order  the one that this cart made before, whose use does not count
     */
    public function problem(int $items, ?int $order, string $language): ?string
    {
        return match (true) {
            ! $this->is_active, $this->starts_at?->isFuture() === true => Blocks::word('cart.code_unknown', $language),
            $this->ends_at?->isPast() === true, $this->max_uses !== null && $this->uses()->when($order !== null, fn (Builder $uses) => $uses->where('order_id', '!=', $order))->count() >= $this->max_uses => Blocks::word('cart.code_ended', $language),
            $this->minimum !== null && $items < $this->minimum => Blocks::word('cart.code_minimum', $language, ['amount' => Money::shown($this->minimum, Shop::settings()['currency'], $language)]),
            default => null,
        };
    }

    /**
     * Whether an email had it as often as it can. Known only once the buyer typed it.
     */
    public function isUsedUpBy(string $emailHash): bool
    {
        return $this->max_uses_each !== null && $this->uses()->where('email_hash', $emailHash)->count() >= $this->max_uses_each;
    }

    public function uses(): Builder
    {
        return DB::table(self::USES)->where('discount_id', $this->id);
    }

    /**
     * Hold a code until the end of the transaction, so that nobody else counts or adds a use. It comes after the cart and the order, and before the products.
     */
    public static function lock(?string $code): ?self
    {
        return $code === null ? null : self::query()->where('code', $code)->lockForUpdate()->first();
    }

    /**
     * Write that an order uses its code. Also for one that is paid after it expired: its price was promised, so the limit is not asked again.
     */
    public static function claim(Order $order): void
    {
        if (! $order->is_test && ($discount = self::lock($order->discount_code)) !== null) {
            DB::table(self::USES)->insertOrIgnore(['discount_id' => $discount->id, 'order_id' => $order->id, 'email_hash' => $order->email_hash, 'amount' => $order->discount_total]);
        }
    }

    /**
     * For an order that ended without being paid.
     */
    public static function release(Order $order): void
    {
        DB::table(self::USES)->where('order_id', $order->id)->delete();
    }
}
