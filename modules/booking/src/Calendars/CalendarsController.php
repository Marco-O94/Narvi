<?php

namespace Narvi\Booking\Calendars;

use App\FetchRefused;
use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Narvi\Booking\Offers\BookingResource;

/**
 * The calendars of a resource: the address of its own, and those of other places. Only for administrators, because whoever knows an address reads the calendar.
 */
class CalendarsController extends Controller
{
    /**
     * Another address for its own calendar. The old one answers nothing from now on.
     */
    public function renew(BookingResource $resource): RedirectResponse
    {
        BookingResource::query()->whereKey($resource->id)->update(['calendar_salt' => Str::random(16)]);

        return $this->done($resource, __('The calendar has another address. Give it to each site that read the old one.'));
    }

    public function store(Request $request, BookingResource $resource): RedirectResponse
    {
        $values = $this->values($request, true);
        $this->refuseMore($resource);
        $address = $values['address'] ?? '';
        // Before anything is stored, so that an address that was copied wrong is said at once.
        $busy = $this->attempt(fn (): Busy => Calendars::look($address, $resource));

        $calendar = DB::transaction(function () use ($resource, $values): Calendar {
            BookingResource::query()->lockForUpdate()->findOrFail($resource->id);
            $this->refuseMore($resource);

            return $resource->calendars()->create($values);
        });
        Calendars::apply($calendar, $busy);

        return $this->said($resource, $calendar);
    }

    /**
     * Its name, and its address when another one was typed.
     */
    public function update(Request $request, BookingResource $resource, Calendar $calendar): RedirectResponse
    {
        $values = $this->values($request, false);
        $busy = isset($values['address']) ? $this->attempt(fn (): Busy => Calendars::look($values['address'], $resource)) : null;

        if ($calendar->known() === null) {
            // The model compares with the address before, which fails when it was stored with another APP_KEY.
            $calendar->setRawAttributes([...$calendar->getAttributes(), 'address' => null], true);
        }

        $calendar->update($values);

        if ($busy === null) {
            return $this->done($resource, __('Calendar saved.'));
        }

        Calendars::apply($calendar, $busy);

        return $this->said($resource, $calendar);
    }

    public function read(BookingResource $resource, Calendar $calendar): RedirectResponse
    {
        Calendars::read($calendar);

        return $this->said($resource, $calendar);
    }

    /**
     * What it took is free again.
     */
    public function destroy(BookingResource $resource, Calendar $calendar): RedirectResponse
    {
        DB::transaction(function () use ($resource, $calendar): void {
            BookingResource::query()->lockForUpdate()->findOrFail($resource->id);
            $calendar->delete();
        });
        Clashes::look();

        return $this->done($resource, __('The calendar is not read any more, and what it took is free.'));
    }

    /**
     * @return array{name: string, address?: string}
     */
    private function values(Request $request, bool $isNew): array
    {
        $typed = $request->only(['name', 'address']);
        // A refused form is kept in the session, and the address is a secret.
        $request->offsetUnset('address');
        $values = Validator::make($typed, [
            'name' => ['bail', 'required', 'string', 'regex:/^\P{Cc}*$/Du', 'max:100'],
            'address' => ['bail', $isNew ? 'required' : 'nullable', 'string', 'max:2000'],
        ], ['address.required' => __('Paste the address of the calendar.')])->validate();

        return ['name' => $values['name'], ...isset($values['address']) ? ['address' => $this->attempt(fn (): string => Calendars::check($values['address']))] : []];
    }

    private function refuseMore(BookingResource $resource): void
    {
        if ($resource->calendars()->count() >= Calendars::MOST) {
            throw ValidationException::withMessages(['address' => __('A resource can have :number calendars at most.', ['number' => Calendars::MOST])]);
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $try
     * @return T
     */
    private function attempt(Closure $try): mixed
    {
        try {
            return $try();
        } catch (FetchRefused $refused) {
            throw ValidationException::withMessages(['address' => $refused->getMessage()]);
        }
    }

    private function said(BookingResource $resource, Calendar $calendar): RedirectResponse
    {
        $calendar->refresh();

        return match (true) {
            $calendar->error !== null => $this->done($resource, __('The calendar was not read. The list says why.'), 'error'),
            $calendar->unread !== null => $this->done($resource, __('The calendar was read, but for some entries. The list says which.'), 'warning'),
            default => $this->done($resource, trans_choice('{0} The calendar was read. Nothing is busy there.|{1} The calendar was read, with :count busy time.|[2,*] The calendar was read, with :count busy times.', $calendar->busy)),
        };
    }

    private function done(BookingResource $resource, string $message, string $type = 'success'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return redirect()->to(route('booking.resources.edit', $resource));
    }
}
