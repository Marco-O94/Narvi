<?php

namespace Narvi\Shop\Checkout;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\PublicPage;
use App\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Narvi\Payments\Money;
use Narvi\Shop\Blocks;
use Narvi\Shop\Product;
use Narvi\Shop\PublicController;
use Narvi\Shop\Shop;
use Narvi\Shop\Variant;
use Symfony\Component\HttpFoundation\Response;

class CartController extends Controller
{
    /** The action of the form in the block "shop/product", which cannot have the language in front. */
    public const string ADD = '/shop/cart/add';

    public function show(Request $request, PublicPage $public): Response
    {
        $language = (string) PublicController::languageOf($request->route('language'));
        $cart = Cart::of($request);
        $offer = $cart === null ? null : Checkout::offer($cart, $language);
        $items = $offer->items ?? [];
        $price = fn (int $amount): string => Money::shown($amount, self::currency($items), $language);
        $words = Blocks::words('cart', $language);

        return $public->show($request, new Page(['path' => Shop::path($language, 'cart'), 'title' => $words['title'], 'language' => $language, 'noindex' => true]), 'modules/shop/site/cart', [
            'lines' => array_map(fn (Item $item): array => self::shown($item, $language), $items),
            'total' => $offer === null || $items === [] ? null : $price($offer->totals->items),
            'code' => $cart?->code,
            'codeProblem' => $offer?->problem,
            // What the code takes off, and what is left.
            'discount' => match (true) {
                $offer?->discount === null => null,
                $offer->discount->kind === 'shipping' => ['amount' => Blocks::word('cart.free_delivery', $language), 'rest' => null],
                default => ['amount' => $price(-$offer->totals->discount), 'rest' => $price($offer->totals->total)],
            },
            'words' => $words,
            'action' => Shop::path($language, 'cart/lines'),
            'codeAction' => Shop::path($language, 'cart/code'),
            'checkout' => $offer?->canBeOrdered() !== true ? null : Shop::path($language, 'checkout'),
        ]);
    }

    public function add(Request $request): RedirectResponse
    {
        // The form is in a block, so its page says the language. Nothing but the choice of the visitor comes from the browser.
        $language = $request->input('language');
        $language = is_string($language) && in_array($language, Site::current()->allLanguages(), true) ? $language : Site::current()->language;
        ['sku' => $sku, 'quantity' => $quantity] = $request->validate(['sku' => ['required', 'string', 'max:50', 'regex:/^\P{Cc}+$/Du'], 'quantity' => ['required', 'integer', 'between:1,'.Cart::PIECES]], ['*' => Blocks::word('cart.wrong_quantity', $language, ['count' => Cart::PIECES])]);
        $variant = Variant::query()->with('product')->firstWhere('sku', $sku);
        $offer = $variant !== null && Product::publicIn($language)->whereKey($variant->product_id)->exists() ? $variant->offer() : null;

        if ($variant === null || $offer === null) {
            throw self::refusal('cart.gone', $language);
        }

        DB::transaction(function () use ($request, $language, $variant, $quantity): void {
            $cart = Cart::open($request, $language);
            Cart::query()->whereKey($cart->id)->lockForUpdate()->first();
            $line = $cart->lines()->where('variant_id', $variant->id)->first() ?? new CartLine(['variant_id' => $variant->id, 'quantity' => 0]);
            $line->quantity += (int) $quantity;

            if ($line->quantity > Cart::PIECES) {
                throw self::refusal('cart.wrong_quantity', $language, ['count' => Cart::PIECES]);
            }

            if (! $line->exists && $cart->lines()->count() >= Cart::LINES) {
                throw self::refusal('cart.full', $language, ['count' => Cart::LINES]);
            }

            // On the page of the product it stays this variant: without it the page would show another one that is there.
            $address = url()->previousPath() === $variant->product->pathIn($language) ? $variant->pathIn($language) : null;
            self::checkStock($cart, $variant, $line->quantity, $language, $address);
            $cart->lines()->save($line);
        });

        Inertia::flash(['sent' => self::ADD, 'measured' => [
            'name' => 'cart_add',
            'fields' => ['sku' => $variant->sku, 'quantity' => (int) $quantity, 'value' => $offer['amount'], 'currency' => $offer['currency']],
            'id' => (string) Str::uuid(),
        ]]);

        // Where the block is: a page of the shop or any other of the site.
        return back(fallback: Shop::path($language, 'cart'));
    }

    public function change(Request $request): RedirectResponse
    {
        $language = (string) PublicController::languageOf($request->route('language'));
        $address = Shop::path($language, 'cart');
        $values = validator($request->only(['line', 'quantity']), ['line' => ['required', 'integer'], 'quantity' => ['required', 'integer', 'between:0,'.Cart::PIECES]]);

        if ($values->fails()) {
            throw self::refusal('cart.wrong_quantity', $language, ['count' => Cart::PIECES])->redirectTo($address);
        }

        ['line' => $id, 'quantity' => $quantity] = $values->validated();

        if (Cart::of($request) !== null) {
            DB::transaction(function () use ($request, $language, $id, $quantity, $address): void {
                $cart = Cart::open($request, $language);
                Cart::query()->whereKey($cart->id)->lockForUpdate()->first();
                $line = $cart->lines()->find((int) $id);

                if ((int) $quantity === 0) {
                    $line?->delete();
                } elseif ($line !== null) {
                    // Fewer always work: the page says when they are still too many.
                    if ($quantity > $line->quantity && ($variant = Variant::query()->find($line->variant_id)) !== null) {
                        self::checkStock($cart, $variant, (int) $quantity, $language, $address, $line->id);
                    }

                    $line->update(['quantity' => (int) $quantity]);
                }
            });
        }

        return redirect($address, 303);
    }

    /**
     * Take the discount code that the visitor typed, or none for an empty field. Only one counts.
     */
    public function code(Request $request): RedirectResponse
    {
        $language = (string) PublicController::languageOf($request->route('language'));
        $address = Shop::path($language, 'cart');
        $code = $request->input('code');
        $code = is_string($code) ? strtoupper(trim($code)) : '';

        if (Cart::of($request) !== null) {
            $cart = Cart::open($request, $language);
            $discount = $code === '' ? null : (preg_match(Discount::CODE, $code) === 1 ? Discount::query()->firstWhere('code', $code) : null);
            $sum = array_sum(array_map(fn (Item $item): int => $item->total(), $cart->items($language)));
            $problem = $code === '' ? null : ($discount === null ? Blocks::word('cart.code_unknown', $language) : $discount->problem($sum, $cart->order_id, $language));

            if ($problem !== null) {
                throw ValidationException::withMessages(['code' => $problem])->redirectTo($address);
            }

            $cart->update(['code' => $discount?->code]);
        }

        return redirect($address, 303);
    }

    /**
     * One thing of a cart or of the checkout, as a visitor reads it.
     *
     * @return array<string, mixed>
     */
    public static function shown(Item $item, string $language): array
    {
        $price = fn (?int $amount): ?string => $amount === null || $item->currency === '' ? null : Money::shown($amount, $item->currency, $language);

        return [
            'id' => $item->line,
            'title' => $item->title,
            'options' => $item->options,
            'image' => $item->picture,
            'href' => $item->href,
            'quantity' => $item->quantity,
            'price' => $price($item->unit),
            'before' => $price($item->before),
            'total' => $price($item->total()),
            'note' => $item->availableOn === null ? null : Blocks::word('cart.later', $language, ['day' => Blocks::day($item->availableOn, $language)]),
            'problem' => $item->problem,
        ];
    }

    /**
     * @param  list<Item>  $items
     */
    public static function currency(array $items): string
    {
        return array_find(array_column($items, 'currency'), fn (string $currency): bool => $currency !== '') ?? Shop::settings()['currency'];
    }

    private static function checkStock(Cart $cart, Variant $variant, int $quantity, string $language, ?string $address = null, ?int $line = null): void
    {
        $refusal = Stock::refusal($variant, $quantity, Stock::reserved([$variant->id], $cart->order_id)[$variant->id] ?? 0, $language);

        if ($refusal !== null) {
            $exception = ValidationException::withMessages([$line === null ? 'form' : "lines.$line" => $refusal]);

            throw $address === null ? $exception : $exception->redirectTo($address);
        }
    }

    /**
     * @param  array<string, string|int>  $values
     */
    private static function refusal(string $word, string $language, array $values = []): ValidationException
    {
        return ValidationException::withMessages(['form' => Blocks::word($word, $language, $values)]);
    }
}
