<?php

namespace Narvi\Shop;

use App\Http\Controllers\Controller;
use App\Site;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Payments\Money;
use Narvi\Shop\Checkout\Vat;
use Narvi\Shop\Checkout\Way;
use Narvi\Shop\Checkout\Zone;

/**
 * The zones, what the delivery to each costs, and the pickups.
 */
class DeliveryController extends Controller
{
    public function index(): Response
    {
        $row = fn (Way $way): array => [...$way->only(['id', 'kind', 'zone_id', 'price', 'free_from', 'days_min', 'days_max', 'place', 'is_active']), 'names' => (object) $way->names, 'url' => route('shop.ways.update', $way, absolute: false)];
        $countries = Vat::countries(app()->getLocale(), Selling::countries());

        return Inertia::render('modules/shop/delivery', [
            'zones' => Zone::query()->with('ways')->orderBy('name')->orderBy('id')->get()->map(fn (Zone $zone): array => [
                ...$zone->only(['id', 'name', 'countries']),
                'ways' => $zone->ways->map($row)->all(),
                'url' => route('shop.zones.update', $zone, absolute: false),
            ])->all(),
            'pickups' => Way::query()->where('kind', 'pickup')->orderBy('id')->get()->map($row)->all(),
            'countries' => array_map(fn (string $code, string $name): array => ['code' => $code, 'name' => $name], array_keys($countries), $countries),
            'languages' => Site::current()->allLanguages(),
            'currency' => Shop::settings()['currency'],
        ]);
    }

    public function storeZone(Request $request): RedirectResponse
    {
        $this->saveZone(new Zone, $request);

        return $this->done(__('Zone added.'));
    }

    public function updateZone(Request $request, Zone $zone): RedirectResponse
    {
        $this->saveZone($zone, $request);

        return $this->done(__('Zone saved.'));
    }

    /**
     * With its ways. The orders keep what they copied.
     */
    public function destroyZone(Zone $zone): RedirectResponse
    {
        $zone->delete();

        return $this->done(__('Zone deleted.'));
    }

    public function storeWay(Request $request): RedirectResponse
    {
        ['kind' => $kind] = $request->validate(['kind' => ['required', 'in:delivery,pickup']]);
        $this->saveWay(new Way(['kind' => $kind, ...$kind === 'delivery' ? $request->validate(['zone_id' => ['required', 'integer', Rule::exists('shop_shipping_zones', 'id')]]) : []]), $request);

        return $this->done(__('Way added.'));
    }

    public function updateWay(Request $request, Way $way): RedirectResponse
    {
        $this->saveWay($way, $request);

        return $this->done(__('Way saved.'));
    }

    public function destroyWay(Way $way): RedirectResponse
    {
        $way->delete();

        return $this->done(__('Way deleted.'));
    }

    private function saveZone(Zone $zone, Request $request): void
    {
        $values = $request->validate([
            'name' => ['bail', 'required', 'string', 'regex:/^\P{Cc}*$/Du', 'max:100'],
            'countries' => ['required', 'array', 'list'],
            'countries.*' => ['string', 'distinct', Rule::in(Selling::countries())],
        ], ['countries.required' => __('Choose at least one country.')]);

        DB::transaction(function () use ($zone, $values): void {
            // Two people who save at the same moment would both find the country free.
            DB::select("select pg_advisory_xact_lock(hashtext('shop_shipping_zones'))");

            foreach (Zone::query()->when($zone->exists, fn ($zones) => $zones->whereKeyNot($zone->id))->get() as $other) {
                if (($taken = array_intersect($values['countries'], $other->countries)) !== []) {
                    throw ValidationException::withMessages(['countries' => __('Already in the zone ":zone": :countries.', ['zone' => $other->name, 'countries' => implode(', ', Vat::countries(app()->getLocale(), array_values($taken)))])]);
                }
            }

            $zone->fill($values)->save();
        });
    }

    private function saveWay(Way $way, Request $request): void
    {
        $main = Site::current()->language;
        $text = ['bail', 'nullable', 'string', 'regex:/^\P{Cc}*$/Du', 'max:100'];
        $values = $request->validate([
            'names' => ['required', 'array:'.implode(',', Site::current()->allLanguages())],
            'names.*' => $text,
            "names.$main" => [...$text, 'required'],
            'is_active' => ['required', 'boolean:strict'],
            ...$way->isPickup() ? ['place' => ['bail', 'required', 'string', 'regex:/^[^\x00]*$/Du', 'max:500']] : [
                'price' => ['required', 'integer:strict', 'between:0,9999999'],
                'free_from' => ['nullable', 'integer:strict', 'between:1,99999999'],
                'days_max' => ['nullable', 'integer:strict', 'between:1,365', 'required_with:days_min'],
                'days_min' => ['nullable', 'integer:strict', 'between:0,365', fn (string $name, int $value, Closure $fail) => $value <= $request->input('days_max') || $fail(__('The first day comes after the last one.'))],
            ],
        ], [
            'price.integer' => $amount = __('Write an amount, such as :example.', ['example' => Money::decimal(590, Shop::settings()['currency'])]), 'free_from.integer' => $amount,
            'days_min.integer' => $days = __('Write a number of days.'), 'days_max.integer' => $days,
            'days_max.required_with' => __('Write the last day too.'),
            "names.$main.required" => __('Visitors need a name.'),
        ], ['names.*' => __('name'), 'days_min' => __('first day'), 'days_max' => __('last day'), 'free_from' => __('amount'), 'place' => __('place')]);

        $way->fill([...$values, 'names' => array_filter($values['names'])])->save();
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect()->route('shop.delivery.index');
    }
}
