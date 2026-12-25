<?php

namespace Narvi\Booking\Offers;

use App\Http\Controllers\Controller;
use App\Listing;
use App\RevisionConflict;
use App\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Booking\Availability\Availability;
use Narvi\Booking\Bookings;
use Narvi\Booking\Panel\BookingsController;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\Reservations;

/**
 * What bookings occupy: rooms, tables, people.
 */
class ResourceController extends Controller
{
    private const array STATES = ['all', 'active', 'off'];

    public function index(Request $request): Response
    {
        $state = in_array($request->query('state'), self::STATES, true) ? $request->query('state') : 'all';
        $in = fn (string $state): Builder => BookingResource::query()->when($state !== 'all', fn (Builder $query) => $query->where('is_active', $state === 'active'));
        $language = Site::current()->language;

        return Inertia::render('modules/booking/resources', [
            'resources' => Listing::page($request, $in($state)->with('offers')->orderBy('position')->orderBy('id'), ['name'], fn (BookingResource $resource): array => [
                ...$resource->only(['id', 'name', 'capacity', 'min_people', 'max_people', 'timezone', 'is_active']),
                'offers' => $resource->offers->map(fn (Offer $offer): ?string => $offer->text('title', $language))->all(),
            ]),
            'state' => $state,
            'counts' => array_map(fn (string $state): int => $in($state)->count(), array_combine(self::STATES, self::STATES)),
        ]);
    }

    public function create(): Response
    {
        return $this->editor(new BookingResource);
    }

    public function edit(BookingResource $resource): Response
    {
        return $this->editor($resource);
    }

    public function store(Request $request): RedirectResponse
    {
        $resource = $this->write(new BookingResource, $this->values($request), null);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Resource added.')]);

        return redirect()->route('booking.resources.edit', $resource);
    }

    public function update(Request $request, BookingResource $resource): RedirectResponse
    {
        $values = $this->values($request);
        $this->write($resource, $values, (int) $request->validate(['revision' => ['required', 'integer']])['revision']);
        $over = count(Availability::tooMany($resource));
        Inertia::flash('toast', $over === 0 ? ['type' => 'success', 'message' => __('Resource saved.')] : ['type' => 'warning', 'message' => __('Saved. Some bookings do not fit any more: they are listed here, and none was cancelled.')]);

        return redirect()->route('booking.resources.edit', $resource);
    }

    /**
     * Only one that no booking ever had. Else it is turned off.
     */
    public function destroy(BookingResource $resource): RedirectResponse
    {
        DB::transaction(function () use ($resource): void {
            BookingResource::query()->lockForUpdate()->findOrFail($resource->id);

            if (Booking::query()->hadResource($resource->id)->exists()) {
                throw ValidationException::withMessages(['resource' => __('Bookings had it, so it stays. Turn it off.')]);
            }

            if ($resource->offers()->whereNotNull('published_at')->exists()) {
                throw ValidationException::withMessages(['resource' => __('It serves an offer that is published. Take it out there first.')]);
            }

            DB::table('booking_offer_resource')->where('resource_id', $resource->id)->delete();
            $resource->delete();
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Resource deleted.')]);

        return redirect()->route('booking.resources.index');
    }

    private function editor(BookingResource $resource): Response
    {
        return Inertia::render('modules/booking/resource', [
            'resource' => ! $resource->exists ? null : [
                ...$resource->only(['id', 'name', 'capacity', 'shares', 'min_people', 'max_people', 'timezone', 'is_active', 'revision']),
                'texts' => (object) ($resource->texts ?? []),
                'schedule' => $resource->hours->map(fn (ScheduleRow $row): array => $row->shown()),
                'offers' => $resource->offers->map(fn (Offer $offer): array => ['id' => $offer->id, 'title' => $offer->text('title', Site::current()->language)]),
            ],
            // Nobody cancels them by itself: a person moves them.
            'over' => $resource->exists ? Booking::query()->whereKey(Availability::tooMany($resource))->with(['payments'])->orderBy('starts_at')->get()->map(BookingsController::row(...)) : [],
            'timezone' => Bookings::settings()['timezone'],
            'languages' => Offer::languages(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function write(BookingResource $resource, array $values, ?int $revision): BookingResource
    {
        return DB::transaction(function () use ($resource, $values, $revision): BookingResource {
            if ($resource->exists) {
                RevisionConflict::check('resource', (int) $revision, BookingResource::query()->lockForUpdate()->find($resource->id, ['id', 'revision'])?->revision, 'booking_get_offer');
                $resource->refresh();
                $resource->revision++;

                if ($resource->capacity !== $values['capacity']) {
                    Reservations::resize($resource, $values['capacity']);
                }
            } else {
                $resource->position = (int) BookingResource::query()->max('position') + 1;
            }

            $texts = array_filter(array_map(fn (?array $texts): array => array_filter($texts ?? [], filled(...)), $values['texts'] ?? []));
            $resource->fill([...Arr::except($values, ['schedule']), 'texts' => $texts ?: null])->save();
            ScheduleRow::replace($resource, $values['schedule']);
            Offer::refuseTwoZones('timezone');

            return $resource;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function values(Request $request): array
    {
        $line = ['bail', 'nullable', 'string', 'regex:/^\P{Cc}*$/Du', 'max:150'];

        $values = $request->validate([
            'name' => [...array_diff($line, ['nullable']), 'required'],
            'texts' => ['array:'.implode(',', Offer::languages())],
            'texts.*' => ['nullable', 'array:name'],
            'texts.*.name' => $line,
            'capacity' => ['required', 'integer:strict', 'between:1,10000'],
            'shares' => ['required', 'in:any,same'],
            'min_people' => ['required', 'integer:strict', 'between:1,1000'],
            'max_people' => ['bail', 'nullable', 'integer:strict', 'between:1,1000', 'gte:min_people'],
            'timezone' => ['nullable', 'string', 'timezone:all'],
            'is_active' => ['required', 'boolean:strict'],
            ...ScheduleRow::rules(),
            'schedule' => ['present', 'array', 'list', 'max:100'],
        ], ['max_people.gte' => __('It is less than the first number.')], [
            'min_people' => __('people'), 'max_people' => __('people'), 'schedule.*.opens' => __('time'), 'schedule.*.closes' => __('time'), 'schedule.*.every_minutes' => __('minutes'),
            'schedule.*.from_date' => __('first day'), 'schedule.*.until_date' => __('last day'),
        ]);

        return ['max_people' => null, 'timezone' => null, ...$values];
    }
}
