<?php

namespace Narvi\Shop\Checkout;

use App\Site;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Product;
use Narvi\Shop\Variant;

/**
 * What a visitor wants to buy. It holds no price: each reader takes that of now.
 *
 * @property int $id
 * @property string $token_hash SHA-256 of what the cookie holds
 * @property string $language of the last page with it
 * @property string|null $country
 * @property int|null $way_id
 * @property string|null $code
 * @property int|null $order_id the last order that was made from it
 * @property Carbon $touched_at
 */
#[Table('shop_carts')]
#[Fillable(['language', 'country', 'way_id', 'code', 'order_id', 'touched_at'])]
class Cart extends Model
{
    public const string COOKIE = 'narvi_cart';

    public const int DAYS = 30;

    /** How many different things it takes. */
    public const int LINES = 50;

    public const int PIECES = 99;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['touched_at' => 'datetime'];
    }

    /**
     * @return HasMany<CartLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(CartLine::class)->orderBy('id');
    }

    /**
     * The one of this visitor, if there is one.
     */
    public static function of(Request $request): ?self
    {
        $token = self::token($request);

        return $token === null ? null : self::query()->where('token_hash', hash('sha256', $token))->where('touched_at', '>', now()->subDays(self::DAYS))->first();
    }

    private static function token(Request $request): ?string
    {
        $token = $request->cookie(self::COOKIE);

        return is_string($token) ? $token : null;
    }

    /**
     * The one of this visitor, or a new one. The cookie is set only here and with each change, so who only looks gets none.
     */
    public static function open(Request $request, string $language): self
    {
        $cart = self::of($request);
        $token = ($cart === null ? null : self::token($request)) ?? Str::random(40);
        $cart ??= (new self)->forceFill(['token_hash' => hash('sha256', $token)]);
        $cart->fill(['language' => $language, 'touched_at' => now()])->save();
        Cookie::queue(Cookie::make(self::COOKIE, $token, self::DAYS * 24 * 60, '/', secure: $request->isSecure(), httpOnly: true, sameSite: 'lax'));

        return $cart;
    }

    /**
     * What is in it, at the price of now, each with what stops it from being bought.
     *
     * @return list<Item>
     */
    public function items(string $language): array
    {
        $lines = $this->lines()->get();
        $variants = Variant::query()->whereKey($lines->pluck('variant_id'))->with(['prices', 'product.variants', 'product.translations'])->get()->keyBy('id');
        $products = Product::publicIn($language)->whereKey($variants->pluck('product_id'))->pluck('id')->flip();
        $reserved = Stock::reserved($variants->modelKeys(), $this->order_id);
        $main = Site::current()->language;
        $items = [];

        foreach ($lines as $line) {
            $variant = $variants->get($line->variant_id);

            if ($variant !== null) {
                $variant->product->main = $main;
            }

            $items[] = Item::of($line, $variant !== null && $products->has($variant->product_id) ? $variant : null, $reserved[$line->variant_id] ?? 0, $language);
        }

        return $items;
    }

    /**
     * Take what an order holds out of its cart, and the code that it used, once it is paid or its money is on the way. What was added in the meantime stays. Call it with the order locked().
     */
    public static function ordered(Order $order): void
    {
        $cart = self::query()->firstWhere('order_id', $order->id);

        if ($cart === null) {
            return;
        }

        $pieces = $order->lines->pluck('quantity', 'variant_id');

        foreach ($cart->lines()->get() as $line) {
            $left = $line->quantity - $pieces->get($line->variant_id, 0);

            if ($left > 0) {
                $line->update(['quantity' => $left]);
            } else {
                $line->delete();
            }
        }

        $cart->update(['order_id' => null, ...$cart->code === $order->discount_code ? ['code' => null] : []]);
    }
}
