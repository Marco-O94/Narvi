<?php

namespace Narvi\Booking\Panel;

use App\Http\Controllers\Controller;
use App\Listing;
use App\Models\User;
use App\RevisionConflict;
use App\Site;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;
use Narvi\Booking\Availability\Clock;
use Narvi\Booking\Availability\Start;
use Narvi\Booking\Bookings;
use Narvi\Booking\Calendars\Clashes;
use Narvi\Booking\Mails\Mail;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\OfferController;
use Narvi\Booking\Offers\Party;
use Narvi\Booking\Payments\Payment;
use Narvi\Booking\Payments\Payments;
use Narvi\Booking\Payments\Refund;
use Narvi\Booking\Payments\Refunds;
use Narvi\Booking\Refused;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Booking\Reservations\Cancelling;
use Narvi\Booking\Reservations\Entry;
use Narvi\Booking\Reservations\Requests;
use Narvi\Booking\Reservations\Reservations;
use Narvi\Booking\Reservations\Wanted;
use Narvi\Payments\Money;
use Narvi\Payments\Payments as Engine;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\Providers;
use Narvi\Payments\ProviderUnreachable;
use Narvi\Payments\Refunds as RefundEngine;
use Narvi\Payments\RefundStatus;
use Symfony\Component\HttpFoundation\Response as Answer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The bookings in the panel. Everybody approved makes, moves and marks them, and answers who asks for one. Only administrators give money back, or cancel one for which money came, and they type the
 * password first.
 */
class BookingsController extends Controller
{
    public const array STATES = ['next', 'requests', 'today', 'problem', 'back', 'all', 'test'];

    public function index(Request $request): Response
    {
        $state = in_array($request->query('state'), self::STATES, true) ? (string) $request->query('state') : 'next';
        $search = $request->query('search');
        $search = is_string($search) ? trim(str_replace("\0", '', mb_scrub($search))) : '';
        $filters = array_filter([
            ...array_map(fn (mixed $id): ?string => is_string($id) && preg_match('/^\d{1,15}$/D', $id) === 1 ? $id : null, ['offer' => $request->query('offer'), 'resource' => $request->query('resource')]),
            ...array_map(fn (mixed $date): ?string => is_string($date) && preg_match('/^\d{4}-\d\d-\d\d$/D', $date) === 1 && checkdate((int) substr($date, 5, 2), (int) substr($date, 8), (int) substr($date, 0, 4)) ? $date : null, ['from' => $request->query('from'), 'until' => $request->query('until')]),
            'status' => is_string($request->query('status')) ? BookingStatus::tryFrom($request->query('status'))?->value : null,
        ]);
        $bookings = Booking::query()->with('payments');

        match (true) {
            // The email is encrypted, so only a whole one is found.
            str_contains($search, '@') => $bookings->where('email_hash', Booking::emailHash($search)),
            $search !== '' => $bookings->where('number', preg_match('/^(?:#|B-?)?(\d{1,15})$/i', $search, $match) === 1 ? (int) $match[1] : 0),
            default => self::in($bookings, $state)->onDates($filters['from'] ?? null, $filters['until'] ?? null)
                ->when($filters['offer'] ?? null, fn (Builder $query, string $offer) => $query->where('offer_id', $offer))
                ->when($filters['resource'] ?? null, fn (Builder $query, string $resource) => $query->hadResource((int) $resource))
                ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status)),
        };

        // What comes next stands first, and of the past what was last.
        $isAhead = $search === '' && in_array($state, ['next', 'requests', 'today'], true);
        $list = Listing::page($request, $bookings->orderBy('starts_at', $isAhead ? 'asc' : 'desc')->orderBy('id'), [], self::row(...));
        $back = Booking::query()->whereKey(array_column($list['data'], 'id'))->toGiveBack()->pluck('id')->all();
        $language = Site::current()->language;

        return Inertia::render('modules/booking/bookings', [
            'bookings' => [...$list, 'data' => array_map(fn (array $row): array => [...$row, 'gives_back' => in_array($row['id'], $back, true)], $list['data'])],
            // A search looks at all of them.
            'state' => $search === '' ? $state : 'all',
            'filters' => (object) ($search === '' ? $filters : []),
            'counts' => array_map(fn (string $state): int => self::in(Booking::query(), $state)->count(), array_combine($views = array_values(array_diff(self::STATES, ['requests'])), $views)),
            // Those that wait for an answer.
            'requests' => self::in(Booking::query(), 'requests')->count(),
            'offers' => Offer::query()->orderBy('position')->orderBy('id')->get()->map(fn (Offer $offer): array => ['id' => $offer->id, 'title' => $offer->text('title', $language)]),
            'resources' => BookingResource::query()->orderBy('position')->orderBy('id')->get(['id', 'name']),
            'mayExport' => $request->user()?->can('administer') === true,
        ]);
    }

    public function create(Request $request): Response
    {
        $wanted = fn (string $name, string $pattern): ?string => is_string($request->query($name)) && preg_match($pattern, $request->query($name)) === 1 ? $request->query($name) : null;

        [$zone, $language] = [Bookings::settings()['timezone'], Site::current()->language];

        return Inertia::render('modules/booking/new-booking', [
            'offers' => Offer::query()->public()->with('resources')->orderBy('position')->orderBy('id')->get()->map(fn (Offer $offer): array => OfferController::trial($offer, $zone, $language)),
            'preset' => ['offer' => $wanted('offer', '/^\d{1,15}$/D'), 'resource' => $wanted('resource', '/^\d{1,15}$/D'), 'date' => $wanted('date', '/^\d{4}-\d\d-\d\d$/D'), 'time' => $wanted('time', '/^\d\d:\d\d$/D')],
            'languages' => Offer::languages(),
            'canAskToPay' => app(Providers::class)->live() !== [],
            'formKey' => Str::random(40),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $line = ['bail', 'nullable', 'string', 'regex:/^\P{Cc}*$/Du'];
        $values = $request->validate([
            'form_key' => ['required', 'string', 'regex:/^[A-Za-z0-9]{40}$/D'],
            'offer' => ['required', 'integer:strict'],
            'when' => ['required', 'string'],
            'people' => ['required', 'integer:strict', 'between:1,1000'],
            'children' => ['array', 'max:20'],
            'children.*' => ['integer:strict', 'between:0,1000'],
            'units' => ['required', 'integer:strict', 'between:1,365'],
            'resource' => ['nullable', 'integer:strict'],
            'beyond' => ['required', 'boolean:strict'],
            'name' => [...array_diff($line, ['nullable']), 'required', 'max:200'],
            'email' => [...$line, 'max:254', 'email', 'required_with:pay_until'],
            'phone' => [...$line, 'max:50'],
            'note' => ['bail', 'nullable', 'string', 'regex:/^[^\x00]*$/Du', 'max:2000'],
            'language' => ['required', Rule::in(Offer::languages())],
            // An empty day reaches here as null, so the form says apart that it asks for the payment.
            'asks_to_pay' => ['boolean:strict'],
            'pay_until' => ['nullable', 'required_if_accepted:asks_to_pay', 'date_format:Y-m-d'],
        ], ['email.required_with' => __('Whoever must pay gets a mail with the page for it, so write the email.'), 'pay_until.required_if_accepted' => __('Choose the day until which the place is held.'), 'when.required' => __('Choose a time.'), 'offer.required' => __('Choose what is booked.')], ['pay_until' => __('day')]);

        $offer = Offer::query()->firstWhere('id', $values['offer']) ?? throw ValidationException::withMessages(['offer' => Trial::says(new Refused('gone'))]);
        $when = self::when($values['when'], $offer);

        if (in_array('timezone', Bookings::missing(), true)) {
            throw ValidationException::withMessages(['when' => __('Nobody said yet in which time zone the place is. An administrator chooses it in the settings of the bookings.')]);
        }

        $until = null;

        if (isset($values['pay_until'])) {
            if (app(Providers::class)->live() === []) {
                throw ValidationException::withMessages(['pay_until' => Trial::says(new Refused('payment'))]);
            }

            $until = self::endOf($values['pay_until'], $offer->zone(), $when instanceof CarbonImmutable ? $when : Clock::opening($when, (string) $offer->check_in, $offer->zone()));
        }

        $booking = $this->attempt(fn (): Booking => Reservations::take(new Wanted(
            $offer->id, $when, $values['people'], $values['units'], $values['language'], resource: $values['resource'] ?? null, name: $values['name'], email: $values['email'] ?? null, phone: $values['phone'] ?? null,
            note: $values['note'] ?? null, formKey: $values['form_key'], isByHand: true, isBeyond: $values['beyond'], payUntil: $until, userId: $request->user()?->id,
            children: Party::counts($values['children'] ?? []),
        )), $offer);

        return $this->done($booking, $booking->status === BookingStatus::Confirmed ? __('Booked.') : __('The place is held until somebody pays.'));
    }

    public function show(Request $request, Booking $booking): Response
    {
        $names = User::query()->whereKey($booking->history->pluck('user_id')->push($booking->created_by)->filter()->unique()->all())->pluck('name', 'id');
        $paidBy = $booking->paidBy();
        $left = fn (Payment $payment): int => max(0, (int) $payment->received - (int) $booking->refunds->where('payment_id', $payment->id)->where('status', '!=', RefundStatus::Failed)->sum('amount'));
        // Before a person answered there is nothing to move: they refuse it, or accept it first.
        $isChangeable = in_array($booking->status, [BookingStatus::Pending, BookingStatus::Confirmed], true);
        $language = Site::current()->language;
        $zone = Bookings::settings()['timezone'];

        return Inertia::render('modules/booking/booking', [
            'booking' => [
                ...self::row($booking),
                ...$booking->only(['email', 'phone', 'note', 'language', 'vat_rate', 'vat_total', 'payment', 'due_now', 'paid_total', 'paid_outside', 'refunded_total', 'to_give_back', 'cancellation', 'withdrawal', 'timezone', 'source', 'is_request', 'refusal']),
                'lines' => array_map(fn (array $line): array => [...Arr::except($line, ['names']), ...isset($line['names']) ? ['band' => Party::nameOf($line['names'], $language)] : []], $booking->lines),
                'has_money' => self::hasMoney($booking),
                'left_to_pay' => $booking->leftToPay(),
                'left_to_give_back' => $booking->leftToGiveBack(),
                'refundable' => $paidBy === null ? 0 : $left($paidBy),
                'given_back_now' => Cancelling::of($booking, now()),
                'has_begun' => $booking->starts_at <= now(),
                'withdrawn_at' => $booking->withdrawn_at?->toIso8601String(),
                'placed_at' => $booking->placed_at->toIso8601String(),
                'made_by' => $names[$booking->created_by] ?? null,
                'is_anonymised' => $booking->anonymised_at !== null,
                'resource_ids' => array_keys($booking->resource_names),
            ],
            // Null once nothing can be moved any more.
            'trial' => $isChangeable && $booking->offer !== null ? OfferController::trial($booking->offer) : null,
            'resources' => ! $isChangeable ? [] : BookingResource::query()->where('is_active', true)->orderBy('position')->orderBy('id')->get()->filter(fn (BookingResource $resource): bool => ($resource->timezone ?? $zone) === $booking->timezone)->values()
                ->map(fn (BookingResource $resource): array => $resource->only(['id', 'name'])),
            'takesPeople' => $booking->offer?->takes === 'people',
            'payments' => $booking->payments->map(fn (Payment $payment): array => [
                ...$payment->only(['id', 'status', 'amount', 'currency', 'received', 'received_currency', 'charge', 'error']),
                'title' => app(Providers::class)->paidWith($payment->provider, 'en', $payment->method),
                'created_at' => $payment->created_at?->toIso8601String(),
                'paid_at' => $payment->paid_at?->toIso8601String(),
                // Money that is no part of the booking can only go back as a whole.
                'extra' => $payment->status->isFinal() && ! $payment->is($paidBy) ? $left($payment) : 0,
            ]),
            'refunds' => $booking->refunds->load('payment')->map(fn (Refund $refund): array => [
                ...$refund->only(['id', 'status', 'amount', 'reason', 'is_outside', 'error']),
                'currency' => $refund->payment->received_currency ?? $booking->currency,
                'is_of_booking' => $refund->payment_id === $paidBy?->id,
                'created_at' => $refund->created_at?->toIso8601String(),
                'done_at' => $refund->done_at?->toIso8601String(),
            ]),
            'mails' => Mail::query()->where('booking_id', $booking->id)->orderBy('id')->get()->map(fn (Mail $mail): array => [...$mail->only(['id', 'kind', 'status', 'error']), 'at' => ($mail->sent_at ?? $mail->created_at)->toIso8601String()]),
            'history' => $booking->history->map(fn (Entry $entry): array => [...$entry->only(['id', 'what', 'data']), 'at' => $entry->at->toIso8601String(), 'user' => $names[$entry->user_id] ?? null]),
            // Busy in the calendar of another place at the same time.
            'clashes' => Clashes::of($booking, 100)->map(fn (array $clash): array => ['id' => $clash['place'], 'calendar' => $clash['calendar'], 'resource' => $clash['resource'], 'from' => Clock::moment($clash['from'], $booking->timezone), 'until' => Clock::moment($clash['until'], $booking->timezone)]),
            'mayRefund' => $request->user()?->can('administer') === true,
            'isLocked' => now()->getTimestamp() - (int) $request->session()->get('auth.password_confirmed_at', 0) >= (int) config('auth.password_timeout', 10800),
        ]);
    }

    /**
     * Behind the middleware that asks for the password: whoever is here typed it.
     */
    public function unlock(Booking $booking): RedirectResponse
    {
        return redirect()->route('booking.bookings.show', $booking);
    }

    /**
     * Say yes to who asked. With something due online it waits for the money until the end of a day.
     */
    public function accept(Request $request, Booking $booking): RedirectResponse
    {
        $values = $request->validate(['revision' => ['required', 'integer'], 'pay_until' => [Rule::requiredIf($booking->due_now > 0), 'nullable', 'date_format:Y-m-d']], ['pay_until.required' => __('Choose the day until which the place is held.')], ['pay_until' => __('day')]);
        $until = null;

        if ($booking->due_now > 0) {
            if (Payments::providers($booking) === []) {
                throw ValidationException::withMessages(['pay_until' => Trial::says(new Refused('payment'))]);
            }

            $until = self::endOf($values['pay_until'], $booking->timezone, $booking->starts_at);
        }

        $this->attempt(fn () => Requests::accept($booking, $until, $request->user()?->id, (int) $values['revision']), field: 'status');

        return $this->done($booking, $until === null ? __('Accepted, and the booking is confirmed.') : __('Accepted. The guest gets a mail with the page to pay.'));
    }

    public function refuse(Request $request, Booking $booking): RedirectResponse
    {
        $values = $request->validate(['revision' => ['required', 'integer'], 'reason' => ['bail', 'required', 'string', 'regex:/^[^\x00]*$/Du', 'max:500']], ['reason.required' => __('Write why. The guest reads it.')]);
        $this->attempt(fn () => Requests::refuse($booking, $values['reason'], $request->user()?->id, (int) $values['revision']), field: 'status');

        return $this->done($booking, __('Refused. The place is free, and the guest gets a mail.'));
    }

    public function move(Request $request, Booking $booking): RedirectResponse
    {
        $values = $request->validate(['when' => ['required', 'string'], 'resource' => ['nullable', 'integer:strict'], 'beyond' => ['required', 'boolean:strict'], 'revision' => ['required', 'integer']], ['when.required' => __('Choose a time.')]);
        $offer = $booking->offer ?? throw ValidationException::withMessages(['when' => __('Its offer is gone, so it has no other times.')]);
        $when = self::when($values['when'], $offer);
        $this->attempt(fn () => $this->locked($booking, $values['revision'], fn (Booking $booking) => Reservations::move($booking, $when, $values['resource'] ?? null, $values['beyond'], $request->user()?->id)), $offer);

        return $this->done($booking, __('The booking has another time.'));
    }

    public function assign(Request $request, Booking $booking): RedirectResponse
    {
        $values = $request->validate(['resources' => ['required', 'array', 'list', 'max:20'], 'resources.*' => ['integer:strict', 'distinct'], 'revision' => ['required', 'integer']], ['resources.required' => __('Choose at least one.')]);
        /** @var non-empty-list<int> $resources */
        $resources = $values['resources'];
        $this->attempt(fn () => $this->locked($booking, $values['revision'], fn (Booking $booking) => Reservations::assign($booking, $resources, $request->user()?->id)), $booking->offer, 'resources');

        return $this->done($booking, __('The booking has another place.'));
    }

    /**
     * Write down what was paid at the desk, all together. It says nothing about an online payment, which only its provider does.
     */
    public function paid(Request $request, Booking $booking): RedirectResponse
    {
        $values = $request->validate(['amount' => ['required', 'integer:strict', 'min:0'], 'revision' => ['required', 'integer']], ['amount.integer' => __('Write an amount, such as :example.', ['example' => Money::decimal(500, $booking->currency)])]);

        $this->locked($booking, $values['revision'], function (Booking $booking) use ($values, $request): void {
            self::refuseUnlessConfirmed($booking);
            $most = $booking->leftToPay() + $booking->paid_outside;

            if ($values['amount'] > $most) {
                throw ValidationException::withMessages(['amount' => __('That is more than what is to pay: :most.', ['most' => Money::text($most, $booking->currency)])]);
            }

            $more = $values['amount'] - $booking->paid_outside;

            if ($more !== 0) {
                $booking->update(['paid_outside' => $values['amount']]);
                $booking->tell('paid_outside', ['amount' => $more, 'currency' => $booking->currency], $request->user()?->id);
            }
        });

        return $this->done($booking, __('Written down.'));
    }

    public function noShow(Request $request, Booking $booking): RedirectResponse
    {
        $values = $request->validate(['no_show' => ['required', 'boolean'], 'revision' => ['required', 'integer']]);
        $isNoShow = $request->boolean('no_show');

        $this->locked($booking, $values['revision'], function (Booking $booking) use ($isNoShow, $request): void {
            self::refuseUnlessConfirmed($booking);

            if ($booking->starts_at > now()) {
                throw ValidationException::withMessages(['no_show' => __('It has not begun yet.')]);
            }

            if ($booking->no_show !== $isNoShow) {
                $booking->update(['no_show' => $isNoShow]);
                $booking->tell($isNoShow ? 'no_show' : 'came', userId: $request->user()?->id);
            }
        });

        return $this->done($booking, $isNoShow ? __('Marked as not come.') : __('The mark is gone.'));
    }

    /**
     * A person looked at the problem.
     */
    public function endProblem(Request $request, Booking $booking): RedirectResponse
    {
        DB::transaction(function () use ($request, $booking): void {
            $booking = Booking::locked($booking->id);

            // Another one can have come since the page was opened.
            if ($booking->problem === null || $booking->problem !== $request->input('problem')) {
                throw ValidationException::withMessages(['problem' => __('The problem is another one now. Look at the booking again.')]);
            }

            $booking->update(['problem' => null]);
            $booking->tell('problem_ended', ['problem' => $request->input('problem')], $request->user()?->id);
        });

        return $this->done($booking, __('The problem is settled.'));
    }

    public function sendAgain(Booking $booking, int $mail): RedirectResponse
    {
        // Not one that waits, which goes already.
        $found = Mail::query()->where('booking_id', $booking->id)->where('status', '!=', 'waiting')->find($mail) ?? throw ValidationException::withMessages(['mail' => __('This mail is waiting to go already, or is gone.')]);
        $found->sendAgain();

        return $this->done($booking, __('The mail goes within a minute or two.'));
    }

    public function cancel(Request $request, Booking $booking): Answer
    {
        $values = $request->validate(['give_back' => ['nullable', 'integer', 'min:0', "max:$booking->paid_total"], 'revision' => ['required', 'integer']], ['give_back.max' => __('That is more than what was paid online.')]);
        RevisionConflict::check('booking', (int) $values['revision'], $booking->revision, 'booking_get_booking');
        $cancel = function () use ($request, $booking, $values): RedirectResponse {
            $this->attempt(fn () => Cancelling::cancel($booking, false, isset($values['give_back']) ? (int) $values['give_back'] : null, $request->user()?->id, (int) $values['revision']), field: 'status');

            return $this->done($booking, $booking->refresh()->to_give_back > 0 ? __('The booking is cancelled and its place is free. The money does not go back by itself: refund it here.') : __('The booking is cancelled, and its place is free.'));
        };

        if (! self::hasMoney($booking)) {
            return $cancel();
        }

        Gate::authorize('administer');

        return app(RequirePassword::class)->handle($request, $cancel);
    }

    /**
     * Whether money came for it or is on its way, also when it is another amount than was asked and no part of the booking.
     * Money once written down as paid outside counts for good: whoever may not cancel could set it to zero first.
     */
    private static function hasMoney(Booking $booking): bool
    {
        return $booking->paid_total + $booking->paid_outside > 0 || $booking->history()->where('what', 'paid_outside')->exists() || $booking->payments->contains(fn (Payment $payment): bool => in_array($payment->status, [PaymentStatus::Processing, PaymentStatus::Paid, PaymentStatus::Review], true));
    }

    public function refund(Request $request, Booking $booking): RedirectResponse
    {
        $values = $request->validate([
            'seen' => ['required', 'integer:strict', 'min:0'],
            'amount' => ['required', 'integer:strict', 'between:1,99999999'],
            'reason' => ['required', Rule::in(Refunds::REASONS)],
            'elsewhere' => ['required', 'boolean:strict'],
        ], ['amount.integer' => __('Write an amount, such as :example.', ['example' => Money::decimal(500, $booking->currency)])]);

        return $this->said($booking, Refunds::make($booking, $values['seen'], $values['amount'], $values['reason'], $request->user()?->id, $values['elsewhere']));
    }

    public function giveBack(Request $request, Booking $booking, Payment $payment): RedirectResponse
    {
        $values = $request->validate(['seen' => ['required', 'integer:strict', 'min:0'], 'elsewhere' => ['required', 'boolean:strict']]);

        return $this->said($booking, Refunds::giveBack($payment, $values['seen'], $request->user()?->id, $values['elsewhere']));
    }

    /**
     * Give back no more than what went back already, such as after an agreement.
     */
    public function keep(Request $request, Booking $booking): RedirectResponse
    {
        $values = $request->validate(['revision' => ['required', 'integer']]);

        $this->locked($booking, (int) $values['revision'], function (Booking $booking) use ($request): void {
            if (($left = $booking->leftToGiveBack()) > 0) {
                $booking->update(['to_give_back' => $booking->to_give_back - $left]);
                $booking->tell('kept', ['amount' => $left, 'currency' => $booking->currency], $request->user()?->id);
            }
        });

        return $this->done($booking, __('Nothing more goes back.'));
    }

    /**
     * Another address for the page of the booking, when a guest passed the old one on.
     */
    public function renew(Request $request, Booking $booking): RedirectResponse
    {
        DB::transaction(function () use ($request, $booking): void {
            $booking = Booking::locked($booking->id);

            if ($booking->status === BookingStatus::Pending || $booking->anonymised_at !== null) {
                // The provider still sends the visitor back to the present one.
                throw ValidationException::withMessages(['secret' => __('The address can change once the booking is confirmed or has ended.')]);
            }

            $booking->update(['secret' => $secret = Str::random(48), 'secret_hash' => hash('sha256', $secret)]);
            $booking->tell('secret', userId: $request->user()?->id);
        });

        return $this->done($booking, __('The page of the booking has another address.'));
    }

    public function ask(Booking $booking, Payment $payment): RedirectResponse
    {
        try {
            Engine::settle($payment);
        } catch (ProviderUnreachable $unreachable) {
            throw ValidationException::withMessages(['ask' => $unreachable->getMessage()]);
        }

        return $this->done($booking, $payment->status === PaymentStatus::Paid ? __('The provider has the money.') : __('The provider was asked.'));
    }

    public function askRefund(Booking $booking, Refund $refund): RedirectResponse
    {
        RefundEngine::check($refund);

        return $this->said($booking, $refund->refresh());
    }

    /**
     * For the books: a row for each amount that came in or went back, on its own day. Nobody is named in it.
     */
    public function export(Request $request): StreamedResponse
    {
        $days = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $zone = Bookings::settings()['timezone'];
        $between = [Clock::opening($days['from'], '00:00', $zone), Clock::opening(Clock::addDays($days['to'], 1), '00:00', $zone)];

        return self::csv("bookings-{$days['from']}-{$days['to']}.csv", ['number', 'id', 'day', 'kind', 'offer', 'first_day', 'last_day', 'vat_rate', 'gross', 'vat', 'net', 'currency'], function (Closure $write) use ($between, $zone): void {
            $row = function (Booking $booking, string $kind, ?\DateTimeInterface $at, int $amount) use ($write, $zone): void {
                if ($booking->is_test) {
                    return;
                }

                $vat = Money::vatIn(abs($amount), $booking->vat_rate ?? 0) * ($amount <=> 0);
                $cents = fn (int $cents): string => Money::decimal($cents, $booking->currency);
                $write([
                    $booking->code() ?? '', $booking->id, Clock::date(CarbonImmutable::instance($at ?? now()), $zone), $kind, $booking->title, $booking->first_date, $booking->last_date,
                    $booking->vat_rate === null ? '' : Money::decimal($booking->vat_rate, 'EUR'), $cents($amount), $cents($vat), $cents($amount - $vat), $booking->currency,
                ]);
            };
            $in = fn (string $column): Closure => fn (Builder $query) => $query->where($column, '>=', $between[0])->where($column, '<', $between[1]);

            foreach (Payment::query()->with('booking')->where('status', PaymentStatus::Paid)->tap($in('paid_at'))->orderBy('paid_at')->lazy(500) as $payment) {
                // A second payment, or one for a cancelled booking, came in too.
                $row($payment->booking, 'online', $payment->paid_at, $payment->amount);
            }

            foreach (Entry::query()->with('booking')->where('what', 'paid_outside')->tap($in('at'))->orderBy('at')->orderBy('id')->lazy(500) as $entry) {
                $row($entry->booking, 'desk', $entry->at, (int) $entry->data['amount']);
            }

            foreach (Refund::query()->with(['payment', 'booking'])->where('status', RefundStatus::Done)->tap($in('done_at'))->orderBy('done_at')->lazy(500) as $refund) {
                // What went back of an amount that nobody asked for has no VAT that anybody knows, and may be in another currency: see Payments::review().
                if ($refund->payment?->status === PaymentStatus::Paid) {
                    $row($refund->booking, 'refund', $refund->done_at, -$refund->amount);
                }
            }
        });
    }

    /**
     * Who comes, with their names: for the desk, and for the time while the module is off.
     */
    public function list(): StreamedResponse
    {
        return self::csv('who-comes.csv', ['number', 'state', 'offer', 'place', 'first_day', 'from', 'last_day', 'until', 'time_zone', 'people', 'name', 'email', 'telephone', 'note', 'language', 'total', 'left_to_pay', 'currency', 'adults_and_children'], function (Closure $write): void {
            // By the time and not by the id, so not in parts: these are the bookings to come.
            foreach (self::in(Booking::query(), 'next')->orderBy('starts_at')->orderBy('id')->lazy(500) as $booking) {
                $write([
                    $booking->code() ?? '', $booking->status->value, $booking->title, implode(', ', $booking->resource_names), $booking->first_date, $booking->starts_local, $booking->last_date, $booking->ends_local, $booking->timezone,
                    $booking->people, $booking->name ?? '', $booking->email ?? '', $booking->phone ?? '', $booking->note ?? '', $booking->language, Money::decimal($booking->total, $booking->currency), Money::decimal($booking->leftToPay(), $booking->currency), $booking->currency, self::partyOf($booking) ?? '',
                ]);
            }
        });
    }

    /**
     * The bookings of a view, also for the dashboard.
     *
     * @param  Builder<Booking>  $bookings
     * @return Builder<Booking>
     */
    public static function in(Builder $bookings, string $state): Builder
    {
        $here = fn (Closure $of): Builder => $bookings->where(function (Builder $query) use ($of): void {
            foreach (self::zones() as $zone) {
                $query->orWhere(fn (Builder $query) => $of($query->where('timezone', $zone), Clock::date(CarbonImmutable::now(), $zone)));
            }

            $query->orWhereRaw('false');
        });

        return (match ($state) {
            'next' => $bookings->whereIn('status', BookingStatus::OPEN)->where('ends_at', '>', now()),
            // What nobody answered in time has ended, also before the schedule says so.
            'requests' => $bookings->where('status', BookingStatus::Requested)->where('hold_until', '>', now()),
            // Also who stays and who leaves.
            'today' => $here(fn (Builder $query, string $today) => $query->where('first_date', '<=', $today)->where('last_date', '>=', $today))->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed]),
            'arrivals' => $here(fn (Builder $query, string $today) => $query->where('first_date', $today))->where('status', BookingStatus::Confirmed),
            'problem' => $bookings->whereNotNull('problem'),
            'back' => $bookings->toGiveBack(),
            default => $bookings,
        })->when($state !== 'problem', fn (Builder $query) => $query->where('is_test', $state === 'test'));
    }

    /**
     * The time zones of the bookings. What day it is depends on them.
     *
     * @return list<string>
     */
    private static function zones(): array
    {
        return array_values(Booking::query()->distinct()->pluck('timezone')->map(strval(...))->all());
    }

    /**
     * What every list of bookings shows.
     *
     * @return array<string, mixed>
     */
    public static function row(Booking $booking): array
    {
        return [
            ...$booking->only(['id', 'status', 'is_test', 'title', 'people', 'units', 'unit', 'first_date', 'last_date', 'currency', 'total', 'problem', 'no_show', 'name', 'revision']),
            'code' => $booking->code(),
            'starts' => Clock::label($booking->starts_at, $booking->timezone),
            'ends' => Clock::label($booking->ends_at, $booking->timezone),
            'resources' => array_values($booking->resource_names),
            // How many adults and how many of each kind of children. Null when they are not counted apart.
            'party' => self::partyOf($booking),
            'is_unanswered' => $booking->isUnanswered(),
            'money' => $booking->money(),
            'hold_until' => $booking->hold_until?->toIso8601String(),
            'url' => route('booking.bookings.show', $booking, absolute: false),
        ];
    }

    private static function partyOf(Booking $booking): ?string
    {
        return $booking->children === null ? null : $booking->party()->text('en', Site::current()->language);
    }

    /**
     * Until when a place waits for its money: all of a day, and never longer than until it begins.
     */
    private static function endOf(string $day, string $zone, CarbonImmutable $startsAt): CarbonImmutable
    {
        $until = Clock::opening(Clock::addDays($day, 1), '00:00', $zone)->min($startsAt);

        return $until > now() ? $until : throw ValidationException::withMessages(['pay_until' => __('This day is over, or the booking has begun.')]);
    }

    /**
     * An instant for a slot and a date for nights, as Start::key() writes them.
     */
    private static function when(string $when, Offer $offer): CarbonImmutable|string
    {
        return Start::read($offer, $when) ?? throw ValidationException::withMessages(['when' => __('Choose a time.')]);
    }

    private static function refuseUnlessConfirmed(Booking $booking): void
    {
        if (! in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Completed], true)) {
            throw ValidationException::withMessages(['status' => __('Only for a booking that is confirmed.')]);
        }
    }

    /**
     * Change it as the person saw it, or not at all.
     *
     * @param  Closure(Booking): mixed  $change
     */
    private function locked(Booking $booking, int|string $revision, Closure $change): void
    {
        DB::transaction(function () use ($booking, $revision, $change): void {
            $booking = Booking::locked($booking->id);
            RevisionConflict::check('booking', (int) $revision, $booking->revision, 'booking_get_booking');
            $change($booking);
        });
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $try
     * @return T
     */
    private function attempt(Closure $try, ?Offer $offer = null, string $field = 'when'): mixed
    {
        try {
            return $try();
        } catch (Refused $refused) {
            throw ValidationException::withMessages([$field => Trial::says($refused, $offer)]);
        }
    }

    private function said(Booking $booking, Refund $refund): RedirectResponse
    {
        return $this->done($booking, match ($refund->status) {
            RefundStatus::Done => __('The money goes back to the guest.'),
            RefundStatus::Pending => __('The provider has the refund. It can take some days.'),
            RefundStatus::Created => __('The provider did not answer. The site asks again for the same refund by itself.'),
            RefundStatus::Failed => __('The money did not go back. The booking says why.'),
        }, match ($refund->status) {
            RefundStatus::Failed => 'error',
            RefundStatus::Created => 'warning',
            default => 'success',
        });
    }

    private function done(Booking $booking, string $message, string $type = 'success'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return redirect()->route('booking.bookings.show', $booking);
    }

    /**
     * @param  list<string>  $columns
     * @param  Closure(Closure(list<string|int>): mixed): void  $rows
     */
    private static function csv(string $name, array $columns, Closure $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($columns, $rows): void {
            $file = fopen('php://output', 'w') ?: throw new LogicException('PHP cannot write its answer.');
            // A program for tables would compute what a visitor wrote with one of these in front. An amount is a number.
            $safe = fn (string|int $cell): string|int => is_string($cell) && preg_match('/^[=+\-@\t\r]/', $cell) === 1 && ! is_numeric($cell) ? "'$cell" : $cell;
            $write = fn (array $cells) => fputcsv($file, array_map($safe, $cells), escape: '');
            $write($columns);
            $rows($write);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }
}
