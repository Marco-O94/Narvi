<?php

namespace Narvi\Shop\Customers;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Narvi\Shop\Checkout\Cart;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderStatus;

/**
 * Somebody who buys and wants to see all their orders in one place. It is no user of the panel and cannot become one: it is not Authenticatable and has no
 * guard, so nothing that asks who is signed in to the panel ever sees it. There is no password: a link sent by mail opens the account.
 *
 * @property int $id
 * @property string $email
 * @property string $email_hash see Order::emailHash()
 * @property array<string, string|null>|null $address what fills in the checkout, as OrderAddress has it
 * @property string $language
 * @property string $session_key another one ends every session
 * @property Carbon $signed_in_at
 * @property Carbon|null $created_at
 * @property-read Collection<int, Order> $orders the newest first
 */
#[Table('shop_customers')]
#[Unguarded]
#[Hidden(['session_key', 'email_hash'])]
class Customer extends Model
{
    private const string SESSION = 'shop.customer';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['email' => 'encrypted', 'address' => 'encrypted:array', 'signed_in_at' => 'datetime'];
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->orderByDesc('id');
    }

    /**
     * Who is signed in to the shop in this browser, if anybody is.
     */
    public static function of(Request $request): ?self
    {
        $stored = $request->hasSession() ? $request->session()->get(self::SESSION) : null;

        if (! is_array($stored) || ! is_int($stored[0] ?? null) || ! is_string($stored[1] ?? null)) {
            return null;
        }

        $customer = self::query()->find($stored[0]);

        return $customer !== null && hash_equals($customer->session_key, $stored[1]) ? $customer : null;
    }

    /**
     * Sign in whoever has the token of a mail, once, and give them the orders of that email: who reads the mail owns the address.
     *
     * @return self|null null when the link was used or is too old
     */
    public static function enter(Request $request, string $token): ?self
    {
        $customer = DB::transaction(function () use ($token): ?self {
            $link = SignInLink::at($token, lock: true);

            if ($link === null) {
                return null;
            }

            $link->delete();
            $customer = self::query()->createOrFirst(['email_hash' => $link->email_hash], ['email' => $link->email, 'language' => $link->language, 'session_key' => Str::random(40), 'signed_in_at' => now()]);
            $customer->update(['language' => $link->language, 'signed_in_at' => now()]);
            Order::query()->where('email_hash', $link->email_hash)->whereNull('customer_id')->update(['customer_id' => $customer->id]);

            return $customer;
        });

        if ($customer !== null) {
            // Who is also signed in to the panel stays there: only the id of the session is new.
            $request->session()->regenerate(destroy: true);
            $request->session()->put(self::SESSION, [$customer->id, $customer->session_key]);
        }

        return $customer;
    }

    /**
     * Forget in this browser all that the shop knows of who leaves: also the cart, the order of the thanks and a withdrawal that was begun. The next one can
     * be somebody else.
     */
    public static function leave(Request $request): void
    {
        $request->session()->forget('shop');
        $request->session()->regenerate(destroy: true);
        Cookie::queue(Cookie::forget(Cart::COOKIE));
        Inertia::clearHistory();
    }

    /**
     * Those that a buyer sees in a list: not the ones that they never paid.
     *
     * @param  Builder<Order>  $orders
     * @return Builder<Order>
     */
    public static function shown(Builder $orders): Builder
    {
        return $orders->where(fn (Builder $orders) => $orders->whereNotNull('paid_at')->orWhere('status', OrderStatus::Pending))->orderByDesc('id');
    }
}
