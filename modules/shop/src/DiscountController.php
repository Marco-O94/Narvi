<?php

namespace Narvi\Shop;

use App\Http\Controllers\Controller;
use App\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Payments\Money;
use Narvi\Shop\Checkout\Discount;

class DiscountController extends Controller
{
    private const array KINDS = ['percent', 'amount', 'shipping'];

    public function index(Request $request): Response
    {
        return Inertia::render('modules/shop/discounts', [
            'discounts' => Listing::page($request, Discount::query()->orderByDesc('id'), ['code'], fn (Discount $discount): array => [
                ...$discount->only(['id', 'code', 'kind', 'value', 'minimum', 'max_uses', 'max_uses_each', 'is_active']),
                'starts_at' => $discount->starts_at?->toIso8601String(),
                'ends_at' => $discount->ends_at?->toIso8601String(),
                'uses' => $discount->uses()->count(),
                'url' => route('shop.discounts.update', $discount, absolute: false),
            ]),
            'currency' => Shop::settings()['currency'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->capitals($request);
        $named = $request->validate(['code' => ['bail', 'required', 'string', 'regex:'.Discount::CODE, Rule::unique('shop_discounts')], 'kind' => ['required', Rule::in(self::KINDS)]], [
            'code.regex' => __('Write 3 to 40 letters without accents, digits or hyphens.'), 'code.unique' => __('This code is there already.'),
        ]);
        Discount::query()->create([...$named, ...$this->values($request, $named['kind'])]);

        return $this->done(__('Code added.'));
    }

    public function update(Request $request, Discount $discount): RedirectResponse
    {
        $this->capitals($request);

        DB::transaction(function () use ($request, $discount): void {
            $discount = Discount::lock($discount->code) ?? $discount;

            if ($request->input('code') !== $discount->code || $request->input('kind') !== $discount->kind) {
                throw ValidationException::withMessages(['code' => __('A code and its kind do not change. Turn this one off and add another.')]);
            }

            $discount->update($this->values($request, $discount->kind));
        });

        return $this->done(__('Code saved.'));
    }

    /**
     * Only one that no order used.
     */
    public function destroy(Discount $discount): RedirectResponse
    {
        DB::transaction(function () use ($discount): void {
            $discount = Discount::lock($discount->code) ?? $discount;

            if ($discount->uses()->exists()) {
                throw ValidationException::withMessages(['code' => __('Orders used it, so it stays. Turn it off.')]);
            }

            $discount->delete();
        });

        return $this->done(__('Code deleted.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function values(Request $request, string $kind): array
    {
        $values = $request->validate([
            'value' => match ($kind) {
                'percent' => ['required', 'integer:strict', 'between:1,10000'],
                'amount' => ['required', 'integer:strict', 'between:1,99999999'],
                default => ['nullable'],
            },
            'minimum' => ['nullable', 'integer:strict', 'between:1,99999999'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'max_uses' => ['nullable', 'integer:strict', 'between:1,1000000'],
            'max_uses_each' => ['nullable', 'integer:strict', 'between:1,1000'],
            'is_active' => ['required', 'boolean:strict'],
        ], [
            'value.integer' => $kind === 'percent' ? __('Write the percentage, such as 10 or 5.5.') : __('Write an amount, such as :example.', ['example' => Money::decimal(500, Shop::settings()['currency'])]),
            'value.between' => $kind === 'percent' ? __('Write a percentage up to 100.') : __('Write an amount above 0.'),
            'minimum.integer' => __('Write an amount, such as :example.', ['example' => Money::decimal(5000, Shop::settings()['currency'])]),
            'ends_at.after' => __('It ends before it begins.'),
        ], ['max_uses' => __('number'), 'max_uses_each' => __('number'), 'minimum' => __('amount')]);

        return [...array_fill_keys(['minimum', 'starts_at', 'ends_at', 'max_uses', 'max_uses_each'], null), ...$values, 'value' => $kind === 'shipping' ? null : $values['value']];
    }

    private function capitals(Request $request): void
    {
        if (is_string($code = $request->input('code'))) {
            $request->merge(['code' => strtoupper(trim($code))]);
        }
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect()->route('shop.discounts.index');
    }
}
