<?php

namespace Narvi\Shop;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\RevisionConflict;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Shop\Checkout\Vat;

class SellingController extends Controller
{
    public function edit(): Response
    {
        $settings = Selling::current();
        $ids = array_filter(Arr::only($settings, Selling::PAGES));
        $paths = $ids === [] ? [] : Page::query()->whereKey($ids)->pluck('path', 'id')->all();

        return Inertia::render('modules/shop/selling', [
            'settings' => [...$settings, ...array_map(fn (?int $id): ?string => $paths[$id ?? 0] ?? null, Arr::only($settings, Selling::PAGES))],
            'missing' => Shop::missing(),
            'advice' => Shop::advice(),
            'seen' => RevisionConflict::seen($settings),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $text = fn (int $max): array => ['bail', 'nullable', 'string', 'regex:/^[^\x00]*$/Du', "max:$max"];
        $isCountry = fn (string $name, string $value, Closure $fail) => Vat::countries('en', [$value])[$value] !== $value || ! extension_loaded('intl') || $fail(__('No country has this code.'));
        $values = $request->validate([
            'seen' => ['required', 'string'],
            'seller' => ['required', 'array:name,address,email,phone,tax_number,register'],
            'seller.name' => $text(255),
            'seller.address' => $text(500),
            'seller.email' => [...$text(254), 'email'],
            'seller.phone' => $text(50),
            'seller.tax_number' => $text(50),
            'seller.register' => $text(255),
            'country' => ['bail', 'nullable', 'string', 'regex:/^[A-Z]{2}$/D', $isCountry],
            'vat_mode' => ['required', 'in:destination,home'],
            'vat_note' => $text(500),
            'orders_email' => [...$text(254), 'email'],
            ...array_fill_keys(Selling::PAGES, [...$text(255), Rule::exists('pages', 'path')->withoutTrashed()]),
            // The European Union has 14 as the least.
            'withdrawal_days' => ['required', 'integer:strict', 'between:14,365'],
            'return_cost' => ['required', 'in:customer,shop'],
            'keep_years' => ['required', 'integer:strict', 'between:1,30'],
        ], [
            'country.regex' => __('Write the code of the country with two capital letters, such as IT.'),
            ...array_fill_keys(array_map(fn (string $name): string => "$name.exists", Selling::PAGES), __('No page has this path.')),
        ], ['seller.email' => __('email'), 'orders_email' => __('email'), 'withdrawal_days' => __('number of days'), 'keep_years' => __('number of years')]);

        $pages = Arr::only($values, Selling::PAGES);
        $ids = Page::query()->whereIn('path', array_filter($pages))->pluck('id', 'path')->all();
        Selling::change($values['seen'], [...Arr::except($values, 'seen'), ...array_map(fn (?string $path): ?int => $ids[$path ?? ''] ?? null, $pages)]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Settings saved.')]);

        return redirect()->route('shop.selling.edit');
    }
}
