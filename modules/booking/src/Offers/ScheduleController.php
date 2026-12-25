<?php

namespace Narvi\Booking\Offers;

use App\Http\Controllers\Controller;
use App\Listing;
use App\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Booking\Bookings;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingStatus;

/**
 * The closing days of the site, of an offer or of a resource. They cancel no booking: the list says which are on those days, and a person decides.
 */
class ScheduleController extends Controller
{
    public function index(Request $request): Response
    {
        $language = Site::current()->language;
        $offers = Offer::query()->with('resources')->orderBy('position')->orderBy('id')->get();
        $resources = BookingResource::query()->orderBy('position')->orderBy('id')->get();
        $zone = Bookings::settings()['timezone'];
        $today = now($zone)->toDateString();
        $titles = $offers->mapWithKeys(fn (Offer $offer): array => [$offer->id => $offer->text('title', $language)]);
        $names = $resources->pluck('name', 'id');
        $isPast = $request->query('state') === 'past';
        $in = fn (bool $isPast): Builder => ScheduleRow::query()->where('kind', 'closed')
            // Those of an offer that was deleted close nothing.
            ->where(fn (Builder $query) => $query->whereNull('offer_id')->orWhereIn('offer_id', $offers->modelKeys()))
            ->where(fn (Builder $query) => $isPast ? $query->where('until_date', '<', $today) : $query->whereNull('until_date')->orWhere('until_date', '>=', $today));

        return Inertia::render('modules/booking/closings', [
            'closings' => Listing::page($request, $in($isPast)->orderBy('from_date', $isPast ? 'desc' : 'asc')->orderBy('id'), [], fn (ScheduleRow $row): array => [
                'id' => $row->id,
                ...$row->shown(),
                'owner' => $row->offer_id !== null ? $titles[$row->offer_id] : ($row->resource_id !== null ? $names[$row->resource_id] : null),
                'of' => $row->offer_id !== null ? 'offer' : ($row->resource_id !== null ? 'resource' : 'site'),
                'bookings' => $isPast ? 0 : self::inside($row)->count(),
                'url' => route('booking.bookings.index', array_filter(['state' => 'next', 'from' => $row->from_date, 'until' => $row->until_date, 'offer' => $row->offer_id, 'resource' => $row->resource_id]), absolute: false),
            ]),
            'state' => $isPast ? 'past' : 'next',
            'counts' => ['next' => $in(false)->count(), 'past' => $in(true)->count()],
            'offers' => $offers->map(fn (Offer $offer): array => ['id' => $offer->id, 'title' => $titles[$offer->id], 'timezone' => $offer->resources->first()->timezone ?? $zone]),
            'resources' => $resources->map(fn (BookingResource $resource): array => ['id' => $resource->id, 'name' => $resource->name, 'timezone' => $resource->timezone ?? $zone]),
            'timezone' => $zone,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $values = $request->validate([
            'offer_id' => ['nullable', 'integer:strict', 'prohibits:resource_id', Rule::exists('booking_offers', 'id')->withoutTrashed()],
            'resource_id' => ['nullable', 'integer:strict', Rule::exists('booking_resources', 'id')],
            'from_date' => ['required', 'date_format:Y-m-d'],
            'until_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'opens' => ['nullable', 'date_format:H:i', 'required_with:closes'],
            'closes' => ['nullable', 'date_format:H:i', 'required_with:opens'],
            'note' => ['bail', 'nullable', 'string', 'regex:/^\P{Cc}*$/Du', 'max:200'],
        ], ['until_date.after_or_equal' => __('It ends before it begins.')], ['from_date' => __('first day'), 'until_date' => __('last day'), 'opens' => __('time'), 'closes' => __('time')]);

        $row = DB::transaction(function () use ($values): ScheduleRow {
            // Whoever is booking it finishes first, and the list then shows their booking.
            isset($values['offer_id']) && Offer::query()->lockForUpdate()->find($values['offer_id']);
            isset($values['resource_id']) && BookingResource::query()->lockForUpdate()->find($values['resource_id']);

            return ScheduleRow::query()->create([...Arr::only($values, ['offer_id', 'resource_id', 'from_date', 'until_date', 'opens', 'closes', 'note']), 'kind' => 'closed'])->refresh();
        });
        $inside = self::inside($row)->count();
        Inertia::flash('toast', $inside === 0 ? ['type' => 'success', 'message' => __('Closed.')] : ['type' => 'warning', 'message' => trans_choice('Closed. One booking is on these days, and stays as it is.|Closed. :count bookings are on these days, and stay as they are.', $inside)]);

        return redirect()->route('booking.closings.index');
    }

    public function destroy(int $closing): RedirectResponse
    {
        ScheduleRow::query()->where('kind', 'closed')->findOrFail($closing)->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Open again.')]);

        return redirect()->back(fallback: route('booking.closings.index'));
    }

    /**
     * The bookings to come on the days of a row.
     *
     * @return Builder<Booking>
     */
    private static function inside(ScheduleRow $row): Builder
    {
        return Booking::query()->whereIn('status', [BookingStatus::Pending, BookingStatus::Confirmed])->where('is_test', false)->where('ends_at', '>', now())->onDates($row->from_date, $row->until_date)
            ->when($row->offer_id, fn (Builder $query) => $query->where('offer_id', $row->offer_id))
            ->when($row->resource_id, fn (Builder $query) => $query->hadResource((int) $row->resource_id));
    }
}
