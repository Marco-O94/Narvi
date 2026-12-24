<?php

namespace Narvi\Shop\Checkout;

use App\Http\Controllers\Site\PageController;
use Closure;
use Illuminate\Http\Request;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\PublicController;
use Narvi\Shop\Shop;
use Symfony\Component\HttpFoundation\Response;

/**
 * Leaves the addresses under /shop to the pages of the site while nobody can buy. What belongs to an order already placed, and the account, answers as long as there are orders.
 */
final class OnlyWhenOpen
{
    /**
     * @param  Closure(Request): Response  $next
     * @param  string  $part  "cart", or "orders" for what stays when the shop stops selling
     */
    public function handle(Request $request, Closure $next, string $part = 'cart'): Response
    {
        $isHere = PublicController::languageOf($request->route('language')) !== null && ($part === 'cart' ? Shop::opensFor($request) : Order::query()->exists() || Shop::opensFor($request));

        return $isHere ? $next($request) : app(PageController::class)($request);
    }

    /**
     * Whether visitors find something of the shop at a path, for Modules::sharedRoutes().
     */
    public static function isTaken(string $path): bool
    {
        return preg_match('~^(?:/([a-z]{2,3}(?:-[a-z0-9]+)*))?/shop/(cart|checkout|orders|thanks|find-order|withdraw|account)(?:/|$)~D', $path, $match) === 1
            && PublicController::languageOf($match[1] === '' ? null : $match[1]) !== null
            && ((! in_array($match[2], ['cart', 'checkout'], true) && Order::query()->exists()) || Shop::sells());
    }
}
