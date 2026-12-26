<?php

namespace Narvi\Booking\Offers;

use App\Http\Controllers\Controller;
use App\Listing;
use App\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Booking\Bookings;
use Narvi\Booking\Panel\Trial;
use Narvi\Booking\Refused;
use Narvi\Booking\Reservations\Booking;
use Narvi\Payments\Money;

/**
 * What can be booked. Everybody approved writes it, but what it costs and its conditions are for administrators.
 */
class OfferController extends Controller
{
    private const array STATES = ['all', 'published', 'draft'];

    public function index(Request $request): Response
    {
        $state = in_array($request->query('state'), self::STATES, true) ? $request->query('state') : 'all';
        $in = fn (string $state): Builder => Offer::query()->when($state === 'published', fn (Builder $query) => $query->public())->when($state === 'draft', fn (Builder $query) => $query->whereNull('published_at'));
        $language = Site::current()->language;

        return Inertia::render('modules/booking/offers', [
            'offers' => Listing::page($request, $in($state)->with(['resources', 'prices'])->orderBy('position')->orderBy('id'), ['code', DB::raw('texts::text')], fn (Offer $offer): array => [
                ...self::head($offer, $language),
                ...$offer->only(['unit', 'unit_minutes', 'max_people', 'payment']),
                'resources' => $offer->resources->pluck('name')->all(),
                'from' => $offer->prices->min('amount'),
            ]),
            'state' => $state,
            'counts' => array_map(fn (string $state): int => $in($state)->count(), array_combine(self::STATES, self::STATES)),
            'currency' => Bookings::settings()['currency'],
        ]);
    }

    public function create(): Response
    {
        return $this->editor(new Offer);
    }

    public function edit(Offer $offer): Response
    {
        return $this->editor($offer);
    }

    public function store(Request $request): RedirectResponse
    {
        $offer = (new Offer)->write($this->values($request, true), null);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Offer added.')]);

        // Without a price nobody can publish it.
        return redirect()->route($request->user()?->can('administer') ? 'booking.offers.terms' : 'booking.offers.edit', $offer);
    }

    public function update(Request $request, Offer $offer): RedirectResponse
    {
        $wasPublic = $offer->isPublic();
        $offer->write($this->values($request, false), self::revision($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => match ([$wasPublic, $offer->isPublic()]) {
            [false, true] => __('Offer published.'),
            [true, false] => __('Offer unpublished.'),
            default => __('Offer saved.'),
        }]);

        return redirect()->route('booking.offers.edit', $offer);
    }

    public function destroy(Request $request, Offer $offer): RedirectResponse
    {
        $offer->removeAt(self::revision($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Offer deleted.')]);

        return redirect()->route('booking.offers.index');
    }

    public function terms(Request $request, Offer $offer): Response
    {
        return Inertia::render('modules/booking/offer-terms', [
            'offer' => [...self::head($offer, Site::current()->language), ...$offer->only(['unit', 'payment', 'deposit_percent', 'deposit_amount', 'cancellation', 'vat_rate', 'withdrawal', 'by_request', 'answer_hours', 'bands'])],
            'languages' => Offer::languages(),
            'prices' => $offer->prices->map(fn (Price $price): array => $price->shown()),
            'resources' => $offer->resources->map(fn (BookingResource $resource): array => $resource->only(['id', 'name'])),
            'currency' => Bookings::settings()['currency'],
            'trial' => self::trial($offer),
            'mayChange' => $request->user()?->can('administer') === true,
        ]);
    }

    public function updateTerms(Request $request, Offer $offer): RedirectResponse
    {
        $example = ['example' => Money::decimal(12000, Bookings::settings()['currency'])];
        $offer->writeTerms($request->validate(Offer::termRules(), [
            'vat_rate.integer' => __('Write the percentage, such as 22 or 5.5.'),
            'deposit_amount.integer' => __('Write an amount, such as :example.', $example),
            'prices.*.amount.required' => __('Write an amount, or 0 when it is free.'),
            'prices.*.amount.integer' => __('Write an amount, such as :example.', $example),
            'bands.*.names.*.required' => __('Write a name, such as Children 3 to 12.'),
            'bands.*.names.*.distinct' => __('Two have the same name.'),
            'bands.*.amount.required_if' => __('Write an amount, such as :example.', $example),
            'bands.*.amount.integer' => __('Write an amount, such as :example.', $example),
            'bands.*.percent.required_if' => __('Write a percentage from 1 to 100.'),
            'cancellation.*.hours.distinct' => __('Two steps have the same hours.'),
        ], [
            'answer_hours' => __('hours'), 'bands.*.names.*' => __('name'), 'bands.*.amount' => __('amount'), 'bands.*.percent' => __('percentage'),
            'deposit_percent' => __('percentage'), 'cancellation.*.hours' => __('hours'), 'cancellation.*.percent' => __('percentage'), 'prices.*.until_date' => __('last day'), 'prices.*.from_date' => __('first day'),
            'prices.*.min_people' => __('people'), 'prices.*.max_people' => __('people'), 'prices.*.min_units' => __('length'),
        ]), self::revision($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Prices and conditions saved.')]);

        return redirect()->route('booking.offers.terms', $offer);
    }

    /**
     * What visitors would be offered on a day and at which price, or why nothing: for "Try a date", a new booking, and one that is moved.
     */
    public function try(Request $request, Offer $offer): JsonResponse
    {
        $values = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['nullable', 'date_format:H:i'],
            'people' => ['required', 'integer', 'between:1,1000'],
            'children' => ['array', 'max:20'],
            'children.*' => ['nullable', 'integer', 'between:0,1000'],
            'units' => ['required', 'integer', 'between:1,365'],
            'resource' => ['nullable', 'integer', Rule::exists('booking_offer_resource', 'resource_id')->where('offer_id', $offer->id)],
            'without' => ['nullable', 'integer', Rule::exists('booking_bookings', 'id')->where('offer_id', $offer->id)],
        ]);

        try {
            // Beyond, because a person may take more than visitors can.
            $party = Party::of($offer, (int) $values['people'], Party::counts($values['children'] ?? []), true);
        } catch (Refused $refused) {
            throw ValidationException::withMessages(['people' => Trial::says($refused, $offer)]);
        }

        return response()->json(Trial::of(
            $offer, $values['date'], $values['time'] ?? null, $party, (int) $values['units'],
            isset($values['resource']) ? BookingResource::query()->firstWhere('id', $values['resource']) : null,
            isset($values['without']) ? Booking::query()->firstWhere('id', $values['without']) : null,
        ));
    }

    private function editor(Offer $offer): Response
    {
        $site = Site::current();
        $resources = BookingResource::query()->orderBy('position')->orderBy('id')->get();
        $chosen = $offer->exists ? $offer->resources->modelKeys() : [];

        return Inertia::render('modules/booking/offer', [
            'offer' => ! $offer->exists ? null : [
                ...self::head($offer, $site->language),
                ...$offer->only([
                    'pictures', 'unit', 'unit_minutes', 'min_units', 'max_units', 'buffer_before', 'buffer_after', 'min_people', 'max_people', 'takes', 'chooses_resource', 'lead_minutes', 'horizon_days',
                ]),
                'texts' => (object) ($offer->texts ?? []),
                'check_in' => $offer->check_in === null ? null : substr($offer->check_in, 0, 5),
                'check_out' => $offer->check_out === null ? null : substr($offer->check_out, 0, 5),
                'resources' => $chosen,
                'schedule' => $offer->hours->map(fn (ScheduleRow $row): array => $row->shown()),
                'has_bookings' => Booking::query()->where('offer_id', $offer->id)->exists(),
            ],
            // One that is off and serves it stays in the form, or saving would take it away.
            'resources' => $resources->filter(fn (BookingResource $resource): bool => $resource->is_active || in_array($resource->id, $chosen, true))->values()
                ->map(fn (BookingResource $resource): array => $resource->only(['id', 'name', 'capacity', 'min_people', 'max_people', 'is_active'])),
            'trial' => $offer->exists ? self::trial($offer) : null,
            'timezone' => $offer->zone(),
            'language' => $site->language,
            'languages' => array_slice(Offer::languages(), 1),
        ]);
    }

    /**
     * What the screens of an offer have in common.
     *
     * @return array<string, mixed>
     */
    private static function head(Offer $offer, string $language): array
    {
        return [...$offer->only(['id', 'code', 'slug', 'revision']), 'title' => $offer->text('title', $language), 'published' => $offer->isPublic(), 'picture' => $offer->pictures[0]['src'] ?? null, 'has_price' => $offer->prices->isNotEmpty()];
    }

    /**
     * What a form that tries a date needs to know of an offer.
     *
     * @param  string|null  $zone  that of the settings, as $language is that of the site, for whoever asks for many offers and read them
     * @return array<string, mixed>
     */
    public static function trial(Offer $offer, ?string $zone = null, ?string $language = null): array
    {
        return [
            ...$offer->only(['id', 'unit', 'unit_minutes', 'min_units', 'max_units', 'min_people', 'max_people']),
            'title' => $offer->text('title', $language ??= Site::current()->language),
            'bands' => array_map(fn (array $band): array => ['id' => $band['id'], 'name' => Party::nameOf($band['names'], $language), 'counts' => $band['counts']], $offer->bands),
            'timezone' => $offer->resources->first()->timezone ?? $zone ?? $offer->zone(),
            'resources' => $offer->resources->where('is_active', true)->values()->map(fn (BookingResource $resource): array => $resource->only(['id', 'name'])),
        ];
    }

    private static function revision(Request $request): int
    {
        return (int) $request->validate(['revision' => ['required', 'integer']])['revision'];
    }

    /**
     * @return array<string, mixed>
     */
    private function values(Request $request, bool $isNew): array
    {
        $title = 'texts.'.Site::current()->language.'.title';

        return $request->validate(Offer::rules($isNew), [
            "$title.required_with" => __('Write the title.'),
            'slug.regex' => __('The name for the address holds only lowercase letters, digits and hyphens, such as "double-room".'),
        ], [
            $title => __('title'), 'min_units' => __('length'), 'max_units' => __('length'), 'min_people' => __('people'), 'max_people' => __('people'), 'unit_minutes' => __('minutes'), 'check_in' => __('arrival'), 'check_out' => __('departure'),
            'buffer_before' => __('minutes before'), 'buffer_after' => __('minutes after'), 'lead_minutes' => __('time'), 'horizon_days' => __('days'), 'schedule.*.opens' => __('time'), 'schedule.*.closes' => __('time'),
            'schedule.*.every_minutes' => __('minutes'), 'schedule.*.from_date' => __('first day'), 'schedule.*.until_date' => __('last day'),
        ]);
    }
}
