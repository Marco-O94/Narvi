<?php

namespace Narvi\Booking\Site;

use App\Http\Controllers\Controller;
use App\Measurement;
use App\Models\Page;
use App\PublicPage;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Narvi\Booking\Availability\Availability;
use Narvi\Booking\Availability\Quote;
use Narvi\Booking\Availability\Start;
use Narvi\Booking\Bookings;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\Party;
use Narvi\Booking\Payments\Payment;
use Narvi\Booking\Refused;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Booking\Reservations\Holds;
use Narvi\Booking\Reservations\Reservations;
use Narvi\Booking\Reservations\Wanted;
use Narvi\Booking\Words;
use Narvi\Payments\HostedProvider;
use Narvi\Payments\Klarna;
use Narvi\Payments\Money;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\Providers;
use Narvi\Payments\Seller;
use Narvi\Payments\Stripe;
use Symfony\Component\HttpFoundation\Response;

/**
 * Where a visitor books what they chose. The address of the link says what, and the server alone says whether it is free and what it costs. Nothing is held before the button.
 */
class CheckoutController extends Controller
{
    /** What the address and the form say of the choice. */
    private const array CHOICE = ['offer', 'when', 'people', 'children', 'units', 'resource'];

    /** In the session: the last choice. It is not in the address of the page, because a tool that measures it can read that. */
    private const string CHOSEN = 'booking.choice';

    /** The rules of an email. */
    public const array EMAIL = ['bail', 'required', 'string', 'max:254', 'email:rfc', 'regex:/^\P{Cc}*$/Du'];

    /** In the session: the last booking of this browser. While it waits for a payment another one takes its stead. */
    private const string LAST = 'booking.last';

    /** What an "event" of this form is about. */
    public const string FORM = '/booking/checkout';

    public function show(Request $request, PublicPage $public): Response
    {
        $language = (string) Bookings::languageOf($request->route('language'));

        if ($request->hasAny(self::CHOICE)) {
            return redirect(self::address($request, $language), 303);
        }

        $request->merge((array) $request->session()->get(self::CHOSEN));
        ['offer' => $offer, 'when' => $when, 'party' => $party, 'units' => $units, 'resource' => $chosen] = self::choice($request, $language);

        try {
            $start = Availability::find($offer, $when, $party->people, $units, $chosen, self::former($request));
            [$resource, $quote] = Availability::choose($offer, $start, $party);

            if ($quote->due > 0 && ! Quote::canBePaid($quote->due)) {
                throw new Refused('amount');
            }
        } catch (Refused $refused) {
            throw self::refusal($refused, $request, $language);
        }

        $currency = $quote->currency;
        $price = fn (int $amount): string => Money::shown($amount, $currency, $language);
        // Who asks first pays only once a person said yes.
        $connected = $quote->due > 0 && ! $offer->by_request ? Bookings::providers($request) : [];
        $words = [...Arr::except(Words::words('checkout', $language), ['errors', 'pages', 'too_many']), ...self::asking($offer, $quote, $language)];
        $pages = self::pages($offer, $language);
        $path = Bookings::path($language, 'checkout');

        return $public->show($request, new Page(['path' => $path, 'title' => $words['title'], 'language' => $language, 'noindex' => true]), 'modules/booking/site/checkout', [
            'booking' => [
                'title' => $offer->text('title', $language),
                'image' => $offer->pictures[0]['src'] ?? null,
                'when' => Shown::when($start, $offer->isByNight(), $language),
                'people' => $party->text($language),
                // The one of the lowest price, also for whoever did not choose.
                'resource' => $offer->chooses_resource ? $resource->shownAs($language) : null,
            ],
            'amounts' => $quote->total === 0 ? null : [
                'lines' => Shown::lines($quote->lines, $offer->isByNight(), $currency, $language),
                'total' => $price($quote->total),
                'vat' => Shown::vat($quote->vatRate, $quote->vat, $currency, $language),
                // Null when it is all or nothing of the total.
                'now' => $quote->due === 0 || $quote->due === $quote->total ? null : $price($quote->due),
                'rest' => $quote->due === $quote->total ? null : $price($quote->total - $quote->due),
            ],
            'rules' => [
                'title' => Words::word('cancel.title', $language),
                'lines' => [...Shown::cancellation($quote->cancellation, $quote->due, $start->timezone, $currency, $language), Words::word($offer->withdrawal ? 'withdrawal.yes' : 'withdrawal.no', $language)],
            ],
            'accept' => $words[$offer->withdrawal ? 'accept_withdrawal' : 'accept'],
            'begin' => self::beginsSoon($offer, $start) ? $words['begin'] : null,
            'pages' => array_map(fn (string $name, Page $page): array => ['name' => Words::word("checkout.pages.$name", $language), 'href' => $page->path], array_keys($pages), $pages),
            'providers' => app(Providers::class)->choices($connected, $language, isset($connected[Stripe::NAME]) && self::klarna($start, $quote)),
            'minutes' => Holds::MINUTES,
            'isTest' => Bookings::missing() !== [],
            'sent' => [
                'offer' => $offer->slug, 'when' => $start->key($offer), 'people' => $party->adults, 'units' => $units, 'resource' => $chosen?->id,
                ...array_combine(array_map(fn (int $id): string => "children[$id]", array_column($party->children ?? [], 'id')), array_column($party->children ?? [], 'count')),
                'form_key' => Str::random(40), 'seen' => $quote->seen($offer, $resource, $start, $party, $language),
            ],
            'address' => $path,
            'back' => $offer->path($language, ['people' => $party->adults, ...self::children($request), 'units' => $units, ...$chosen === null ? [] : ['resource' => $chosen->id], 'date' => $start->firstDate]).'#times',
            // "checkout_start" for the tools that measure. What is free of charge is no sale.
            'event' => $quote->total === 0 ? null : ['items' => [['sku' => $offer->code, 'quantity' => 1, 'value' => $quote->total]], 'value' => $quote->total, 'currency' => $currency],
            // What a visitor without JavaScript typed before the server refused it.
            'old' => array_filter(Arr::only((array) $request->old(), ['name', 'email', 'phone', 'note', 'provider']), is_string(...)),
            'words' => Arr::except($words, ['accept', 'accept_withdrawal', 'begin']),
        ]);
    }

    public function place(Request $request, Providers $providers, Measurement $measurement): Response
    {
        $language = (string) Bookings::languageOf($request->route('language'));
        ['offer' => $offer, 'when' => $when, 'party' => $party, 'units' => $units, 'resource' => $chosen] = self::choice($request, $language);
        $connected = Bookings::providers($request);
        $begins = self::beginsSoon($offer, Start::of($offer, $when, $units));

        $values = self::check($request, [
            'name' => self::line(200), 'email' => self::EMAIL, 'phone' => self::line(50, false),
            'note' => ['bail', 'nullable', 'string', 'regex:/^[^\x00]*$/Du', 'max:2000'],
            'provider' => ['nullable', 'string', Rule::in(array_column($providers->choices($connected, $language, true), 'name'))],
            'accept' => ['accepted'],
            ...$begins ? ['begin' => ['accepted']] : [],
            'seen' => ['required', 'string'],
            'form_key' => ['required', 'string', 'regex:/^[A-Za-z0-9]{40}$/D'],
        ], $language, self::address($request, $language));

        $choice = $values['provider'] ?? null;
        $provider = $choice === null ? null : Providers::behind($choice);
        $terms = Seller::terms($language, array_keys(self::pages($offer, $language)));

        try {
            // The same form sent twice gives back its booking, whose place is no longer free.
            if ($choice === Klarna::NAME && Booking::query()->where('form_key', $values['form_key'])->doesntExist()) {
                $start = Availability::find($offer, $when, $party->people, $units, $chosen, self::former($request));

                if (! self::klarna($start, Availability::choose($offer, $start, $party)[1])) {
                    throw ValidationException::withMessages(['provider' => HostedProvider::word('no_klarna', $language)])->redirectTo(self::address($request, $language));
                }
            }

            $booking = Reservations::take(new Wanted(
                $offer->id, $when, $party->adults, $units, $language, resource: $chosen?->id, name: $values['name'], email: $values['email'], phone: $values['phone'] ?? null, note: $values['note'] ?? null,
                formKey: $values['form_key'], seen: $values['seen'], provider: $choice,
                isTest: $provider === null ? Bookings::missing() !== [] : $providers->of($provider)?->isTest($connected[$provider]) ?? true,
                // With what else was asked for by ticking its box.
                terms: $begins ? "$terms\n\n".Words::word('checkout.begin', $language) : $terms,
                visit: $measurement->visit($request), former: self::former($request), children: array_column($party->children ?? [], 'count', 'id'),
            ));
        } catch (Refused $refused) {
            throw self::refusal($refused, $request, $language);
        }

        $request->session()->put(self::LAST, $booking->id);

        if ($booking->status === BookingStatus::Confirmed && $booking->due_now === 0) {
            self::confirm($booking, $measurement);

            return ReservationController::toThanks($request, $booking);
        }

        // Nobody pays online for it, so what somebody asked for is all that there is to measure.
        if ($booking->status === BookingStatus::Requested && $booking->due_now === 0) {
            self::confirm($booking, $measurement);
        }

        return self::handOver($booking->payments()->first(), $booking);
    }

    /**
     * Send the visitor to the page of the provider, or to that of the booking when there is none. That one is opened as a new document: the checkout is measured and the
     * page of a booking is not.
     */
    public static function handOver(?Payment $payment, Booking $booking): Response
    {
        return Inertia::location($payment?->status === PaymentStatus::Open && $payment->url !== null ? $payment->url : $booking->path());
    }

    /**
     * The booking of this browser that still waits for its payment. It keeps no place from the same visitor, who chooses again. One that a person accepted stays.
     */
    public static function former(Request $request): ?Booking
    {
        $last = $request->session()->get(self::LAST);

        return is_int($last) ? Booking::query()->where('status', BookingStatus::Pending)->where('is_request', false)->find($last) : null;
    }

    /**
     * The same question as when it is paid, of a booking that is not there yet.
     */
    private static function klarna(Start $start, Quote $quote): bool
    {
        return Payment::klarna(new Booking(['payment' => $quote->due === $quote->total ? 'full' : 'deposit', 'ends_at' => $start->endsAt, 'currency' => $quote->currency]));
    }

    /**
     * @return list<string>
     */
    private static function line(int $max, bool $isRequired = true): array
    {
        return ['bail', $isRequired ? 'required' : 'nullable', 'string', 'regex:/^\P{Cc}*$/Du', "max:$max"];
    }

    /**
     * Check a form, and lead back to its page when it is refused. The browser may not say which one that was.
     *
     * @param  array<string, list<mixed>>  $rules
     * @return array<string, mixed>
     */
    public static function check(Request $request, array $rules, string $language, string $address): array
    {
        $words = Words::words('checkout.errors', $language);

        try {
            return Validator::make($request->all(), $rules, [
                ...Arr::only($words, ['required', 'max', 'email', 'regex', 'accepted']), 'string' => $words['required'], 'in' => $words['provider'],
            ])->validate();
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($address);
        }
    }

    /**
     * What the visitor chose. It leads back to the offer, or to all of them, when that makes no sense.
     *
     * @return array{offer: Offer, when: CarbonImmutable|string, party: Party, units: int, resource: BookingResource|null}
     */
    private static function choice(Request $request, string $language): array
    {
        $value = fn (string $name): string => is_scalar($request->input($name)) ? (string) $request->input($name) : '';
        $offer = Offer::at($value('offer'));

        if ($offer === null) {
            throw self::refusal(new Refused('gone'), $request, $language);
        }

        $when = Start::read($offer, $value('when'));
        $resource = $value('resource') === '' ? null : $offer->resources->where('is_active', true)->firstWhere('id', BookController::whole($value('resource'), 1, PHP_INT_MAX));

        // A resource that the offer lets nobody choose is not believed either.
        if ($when === null || ($value('resource') !== '' && ($resource === null || ! $offer->chooses_resource))) {
            throw self::refusal(new Refused($when === null ? 'closed' : 'resource'), $request, $language);
        }

        try {
            $party = Party::of($offer, BookController::whole($value('people'), 1, 1000) ?? 0, Party::counts($request->input('children')));
        } catch (Refused $refused) {
            throw self::refusal($refused, $request, $language);
        }

        return ['offer' => $offer, 'when' => $when, 'party' => $party, 'units' => BookController::whole($value('units'), 1, 365) ?? 0, 'resource' => $resource];
    }

    /**
     * Say why it was refused where the visitor can do something about it.
     */
    private static function refusal(Refused $refused, Request $request, string $language): ValidationException
    {
        $offer = is_string($request->input('offer')) ? Offer::at($request->input('offer')) : null;
        $when = $offer === null || ! is_string($request->input('when')) ? null : Start::read($offer, $request->input('when'));
        $isPosted = $request->isMethod('POST');

        $address = match (true) {
            $offer === null => Bookings::start($language).'/book',
            $isPosted && in_array($refused->reason, ['changed', 'many', 'payment', 'busy', 'amount'], true) => self::address($request, $language),
            default => $offer->path($language, [
                ...array_filter($request->only(['people', 'units', 'resource']), is_scalar(...)), ...self::children($request), ...$when === null ? [] : ['date' => Start::of($offer, $when, 1)->firstDate],
            ]),
        };

        return ValidationException::withMessages([$refused->reason === 'payment' ? 'provider' : 'form' => Words::word("refused.$refused->reason", $language)])->redirectTo($address);
    }

    /**
     * This page, which has the same choice from now on.
     */
    private static function address(Request $request, string $language): string
    {
        $request->session()->put(self::CHOSEN, [...array_filter($request->only(self::CHOICE), is_scalar(...)), ...self::children($request)]);

        return Bookings::path($language, 'checkout');
    }

    /**
     * How many children of each band, for an address.
     *
     * @return array{children?: array<int, int>}
     */
    private static function children(Request $request): array
    {
        $children = Party::counts($request->input('children'));

        return $children === [] ? [] : ['children' => $children];
    }

    /**
     * What the button does when a person answers first, in the stead of the words for a booking at once.
     *
     * @return array<string, string>
     */
    private static function asking(Offer $offer, Quote $quote, string $language): array
    {
        if (! $offer->by_request) {
            return [];
        }

        $word = fn (string $name): string => Words::word("request.$name", $language, ['time' => Shown::length($offer->answer_hours * 60, $language)]);

        return [
            'title' => $word('title'),
            // A yes makes the contract when nothing is paid online. With money online whoever asked decides once more.
            'place' => $word($quote->due === 0 ? 'place_binding' : 'place'),
            'place_free' => $word('place'),
            'now' => $word('once_accepted'),
            'then_arrival' => $word($quote->due === 0 ? 'then_arrival' : 'then_online'),
            'last' => $word('last'),
            'answer' => $word('answer'),
        ];
    }

    /**
     * The pages that the visitor accepts.
     *
     * @return array<value-of<Seller::PAGES>, Page>
     */
    private static function pages(Offer $offer, string $language): array
    {
        /** @var array<value-of<Seller::PAGES>, Page> */
        return Arr::only(Seller::pages($language), ['terms_page', 'privacy_page', ...$offer->withdrawal ? ['withdrawal_page'] : []]);
    }

    /**
     * Whether it begins while the visitor can still withdraw: the law then wants them to ask for it.
     */
    private static function beginsSoon(Offer $offer, Start $start): bool
    {
        return $offer->withdrawal && $start->startsAt <= now()->addDays(14);
    }

    /**
     * Say to the tools that measure the site that somebody booked without paying online, once, and then forget the visit.
     */
    private static function confirm(Booking $booking, Measurement $measurement): void
    {
        $visit = $booking->visit;

        // Of two clicks one takes it.
        if ($visit !== null && Booking::query()->whereKey($booking->id)->whereNotNull('visit')->update(['visit' => null]) === 1) {
            $measurement->confirm('form_sent', ['form' => self::FORM], $visit, $booking->code() ?? "request-$booking->id");
        }
    }
}
