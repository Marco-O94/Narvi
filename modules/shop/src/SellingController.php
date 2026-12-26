<?php

namespace Narvi\Shop;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\RevisionConflict;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Shop\Checkout\CheckoutController;
use Narvi\Shop\Checkout\Vat;

class SellingController extends Controller
{
    /** Where a seller can be: the codes of ISO 3166, and Kosovo. */
    private const string COUNTRIES = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS XK YE YT ZA ZM ZW';

    public function edit(): Response
    {
        $settings = Selling::current();
        $ids = array_filter(Arr::only($settings, Selling::PAGES));
        $paths = $ids === [] ? [] : Page::query()->whereKey($ids)->pluck('path', 'id')->all();

        return Inertia::render('modules/shop/selling', [
            'settings' => [...$settings, ...array_map(fn (?int $id): ?string => $paths[$id ?? 0] ?? null, Arr::only($settings, Selling::PAGES))],
            'countries' => CheckoutController::listed(Vat::countries(app()->getLocale(), explode(' ', self::COUNTRIES))),
            'missing' => Shop::missing(),
            'advice' => Shop::advice(),
            'seen' => RevisionConflict::seen($settings),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $text = fn (int $max): array => ['bail', 'nullable', 'string', 'regex:/^[^\x00]*$/Du', "max:$max"];
        $values = $request->validate([
            'seen' => ['required', 'string'],
            'seller' => ['required', 'array:name,address,email,phone,tax_number,register'],
            'seller.name' => $text(255),
            'seller.address' => $text(500),
            'seller.email' => [...$text(254), 'email'],
            'seller.phone' => $text(50),
            'seller.tax_number' => $text(50),
            'seller.register' => $text(255),
            'country' => ['nullable', Rule::in(explode(' ', self::COUNTRIES))],
            'vat_mode' => ['required', 'in:destination,home'],
            'vat_note' => $text(500),
            'orders_email' => [...$text(254), 'email'],
            ...array_fill_keys(Selling::PAGES, [...$text(255), Rule::exists('pages', 'path')->withoutTrashed()]),
            // The European Union has 14 as the least.
            'withdrawal_days' => ['required', 'integer:strict', 'between:14,365'],
            'return_cost' => ['required', 'in:customer,shop'],
            'keep_years' => ['required', 'integer:strict', 'between:1,30'],
        ], [
            'country.in' => __('No country has this code.'),
            ...array_fill_keys(array_map(fn (string $name): string => "$name.exists", Selling::PAGES), __('No page has this path.')),
        ], ['seller.email' => __('email'), 'orders_email' => __('email'), 'withdrawal_days' => __('number of days'), 'keep_years' => __('number of years')]);

        $pages = Arr::only($values, Selling::PAGES);
        $ids = Page::query()->whereIn('path', array_filter($pages))->pluck('id', 'path')->all();
        Selling::change($values['seen'], [...Arr::except($values, 'seen'), ...array_map(fn (?string $path): ?int => $ids[$path ?? ''] ?? null, $pages)]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Settings saved.')]);

        return redirect()->route('shop.selling.edit');
    }
}
