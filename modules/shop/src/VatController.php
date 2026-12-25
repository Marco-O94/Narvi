<?php

namespace Narvi\Shop;

use App\Http\Controllers\Controller;
use App\RevisionConflict;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Shop\Checkout\Vat;
use Narvi\Shop\Checkout\Zone;

/**
 * What is charged in another country of the European Union for what has a rate at home. Only a person writes a rate.
 */
class VatController extends Controller
{
    public function edit(): Response
    {
        $selling = Selling::current();
        $countries = Vat::countries('en', self::countries());

        return Inertia::render('modules/shop/vat', [
            'countries' => array_map(fn (string $code, string $name): array => ['code' => $code, 'name' => $name], array_keys($countries), $countries),
            'homeRates' => self::homeRates(),
            'rates' => self::stored(),
            'confirmedAt' => ($moment = DB::table('shop_vat_rates')->max('confirmed_at')) === null ? null : Carbon::parse($moment)->toIso8601String(),
            'country' => $selling['country'],
            'isUsed' => $selling['vat_mode'] === 'destination',
            'standard' => Vat::STANDARD,
            'seen' => RevisionConflict::seen(self::stored()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        ['seen' => $seen, 'rates' => $rows] = $request->validate([
            'seen' => ['required', 'string'],
            'rates' => ['required', 'array', 'list', 'max:2000'],
            'rates.*.country' => ['required', Rule::in(self::countries())],
            'rates.*.home_rate' => ['required', 'integer:strict', 'between:0,10000'],
            'rates.*.rate' => ['present', 'nullable', 'integer:strict', 'between:0,10000'],
        ], ['rates.*.rate.integer' => __('Write the percentage, such as 19 or 5.5.')], ['rates.*.rate' => __('VAT rate')]);

        DB::transaction(function () use ($rows, $seen, $request): void {
            // One at a time, also while there is no rate yet.
            DB::statement('lock table shop_vat_rates in share row exclusive mode');
            RevisionConflict::refuseUnlessSeen($seen, self::stored());

            foreach ($rows as ['country' => $country, 'home_rate' => $home, 'rate' => $rate]) {
                $key = ['country' => $country, 'home_rate' => $home];
                $rate === null ? DB::table('shop_vat_rates')->where($key)->delete() : DB::table('shop_vat_rates')->updateOrInsert($key, ['rate' => $rate, 'confirmed_by' => $request->user()?->id, 'confirmed_at' => now()]);
            }
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Rates saved.')]);

        return redirect()->route('shop.vat.edit');
    }

    /**
     * @return array<int, mixed>
     */
    private static function stored(): array
    {
        return DB::table('shop_vat_rates')->orderBy('country')->orderBy('home_rate')->get(['country', 'home_rate', 'rate'])->all();
    }

    /**
     * Those of the zones, without the one of the shop.
     *
     * @return list<string>
     */
    private static function countries(): array
    {
        $zones = Zone::query()->pluck('countries')->flatten()->all();

        return array_values(array_diff(array_intersect(Selling::countries(), $zones), [Selling::current()['country']]));
    }

    /**
     * Those that the products have, drafts included, so that the rates can be there before a product is public.
     *
     * @return list<int>
     */
    private static function homeRates(): array
    {
        return array_values(Product::query()->whereNotNull('vat_rate')->distinct()->orderByDesc('vat_rate')->pluck('vat_rate')->all());
    }
}
