<?php

namespace Narvi\Shop;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Shop\Checkout\Discount;
use Narvi\Shop\Checkout\Way;

class SettingsController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('modules/shop/settings', ['settings' => Shop::settings(), 'hasPrices' => self::hasPrices()]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var array{currency: string, price_days: int, price_limit: int|null, timezone: string} $settings */
        $settings = $request->validate([
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/D'],
            'price_days' => ['required', 'integer:strict', 'between:1,365'],
            'price_limit' => ['present', 'nullable', 'integer:strict', 'between:0,1000'],
            'timezone' => ['required', 'string', 'timezone:all'],
        ], ['currency.regex' => __('Write the code of the currency, such as EUR.')]);

        if ($settings['currency'] !== Shop::settings()['currency'] && self::hasPrices()) {
            // The amounts would stay as they are and mean something else.
            throw ValidationException::withMessages(['currency' => __('There are prices in this currency already, so it stays.')]);
        }

        Shop::save($settings);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Settings saved.')]);

        return redirect()->route('shop.settings.edit');
    }

    /**
     * Also of the delivery and the discount codes.
     */
    private static function hasPrices(): bool
    {
        return Variant::withTrashed()->whereNotNull('price')->exists() || Way::query()->exists() || Discount::query()->exists();
    }
}
