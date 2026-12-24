<?php

namespace Narvi\Shop;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PriceController extends Controller
{
    /** The rows of the history that the panel shows for a variant. */
    private const int SHOWN = 20;

    public function edit(Request $request, Product $product): Response
    {
        $product->load(['variants.prices', 'variants.waiting']);

        return Inertia::render('modules/shop/prices', [
            'product' => ['id' => $product->id, 'title' => $product->title, 'published' => $product->published_at !== null, 'revision' => $product->revision],
            'variants' => $product->variants->map(fn (Variant $variant): array => [
                ...$variant->shown(),
                'seen' => $variant->waiting === null ? null : self::seen($variant->waiting),
                'now' => $variant->offer()['amount'] ?? null,
                'history' => $variant->prices->reverse()->take(self::SHOWN)->values()->map(fn (Price $price): array => [
                    'id' => $price->id,
                    'currency' => $price->currency,
                    ...Price::shown($price->only(['price', 'sale_price', 'sale_from', 'sale_until'])),
                    'public' => $price->is_public,
                    'since' => $price->since->toIso8601String(),
                ])->all(),
            ])->all(),
            'currency' => Shop::settings()['currency'],
            'days' => Shop::settings()['price_days'],
            'mayChange' => $request->user()?->can('administer') === true,
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        ['revision' => $revision] = $request->validate(['revision' => ['required', 'integer:strict']]);
        /** @var list<array{sku: string, price?: int, sale_price?: int|null, sale_from?: string|null, sale_until?: string|null}> $rows */
        $rows = $request->validate(array_diff_key(Price::rules(), ['prices.*.revision' => 0]), [
            'prices.*.price.integer' => __('Write an amount, such as :example.', ['example' => Money::decimal(12900, Shop::settings()['currency'])]),
            'prices.*.sale_price.integer' => __('Write an amount, such as :example.', ['example' => Money::decimal(9900, Shop::settings()['currency'])]),
        ], [
            'prices.*.price' => __('price'), 'prices.*.sale_price' => __('sale price'), 'prices.*.sale_from' => __('beginning'), 'prices.*.sale_until' => __('end'),
        ])['prices'];
        $this->refuseOthers($product, array_column($rows, 'sku'));
        Price::change(array_map(fn (array $row): array => [...$row, 'revision' => $revision], $rows), byAgent: false);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Prices saved.')]);

        return redirect()->route('shop.prices.edit', $product);
    }

    /**
     * Confirm what an agent asked for one variant: what the person read, and not what an agent put in its place since.
     */
    public function accept(Request $request, Product $product): RedirectResponse
    {
        ['revision' => $revision] = $request->validate(['revision' => ['required', 'integer']]);
        $waiting = $this->waiting($request, $product);

        if ($request->input('seen') !== self::seen($waiting)) {
            throw ValidationException::withMessages(['seen' => __('An agent changed this price after you opened it. Nothing was saved: reload to see it.')]);
        }

        /** @var array{price: int, sale_price: int|null, sale_from: string|null, sale_until: string|null} $values */
        $values = $waiting->asked();
        Price::change([['sku' => $request->input('sku'), 'revision' => (int) $revision, ...$values]], byAgent: false);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Price confirmed.')]);

        return redirect()->route('shop.prices.edit', $product);
    }

    public function refuse(Request $request, Product $product): RedirectResponse
    {
        $this->waiting($request, $product)->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Price refused. Nothing changed.')]);

        return redirect()->route('shop.prices.edit', $product);
    }

    private function waiting(Request $request, Product $product): WaitingPrice
    {
        $request->validate(['sku' => ['required', 'string', 'max:50']]);

        return $product->variants()->where('sku', $request->input('sku'))->first()->waiting
            ?? throw ValidationException::withMessages(['sku' => __('No price of this variant waits any more. Reload to see the present ones.')]);
    }

    private static function seen(WaitingPrice $waiting): string
    {
        return hash('xxh128', (string) json_encode($waiting->asked()));
    }

    /**
     * @param  list<string>  $codes
     */
    private function refuseOthers(Product $product, array $codes): void
    {
        if ($product->variants()->whereIn('sku', $codes)->count() !== count($codes)) {
            throw ValidationException::withMessages(['revision' => __('The variants of this product changed after you opened it. Nothing was saved.')]);
        }
    }
}
