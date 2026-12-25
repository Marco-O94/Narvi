<?php

namespace Narvi\Booking\Site;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Site\PageController;
use App\Models\Page;
use App\PublicPage;
use App\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Narvi\Booking\Bookings;
use Narvi\Booking\Mails\Mail;
use Narvi\Booking\Payments\Payment;
use Narvi\Booking\Payments\Payments;
use Narvi\Booking\Refused;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Booking\Reservations\Cancelling;
use Narvi\Booking\Words;
use Narvi\Payments\HostedProvider;
use Narvi\Payments\Klarna;
use Narvi\Payments\Money;
use Narvi\Payments\Payments as Engine;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\Providers;
use Narvi\Payments\ProviderUnreachable;
use Narvi\Payments\Stripe;
use Symfony\Component\HttpFoundation\Response;

/**
 * The pages of a booking for who made it. Whoever knows the secret in the address sees it, so nothing measures these pages and nothing keeps them.
 */
class ReservationController extends Controller
{
    /** In the session: the booking that this browser just came back to from the provider. */
    private const string RETURNED = 'booking.returned';

    /** In the session: the confirmed booking to thank for. */
    private const string DONE = 'booking.done';

    /** In the session, for the next page only: the booking of which the visitor said that they withdraw. */
    private const string WITHDRAWS = 'booking.withdraws';

    /** In the session, for the next page only: somebody asked for their bookings. */
    private const string ASKED = 'booking.asked';

    /** The most bookings in one mail. */
    private const int MAILED = 20;

    public function show(Request $request, PublicPage $public): Response
    {
        $booking = self::booking($request);

        if ($booking === null) {
            return app(PageController::class)($request);
        }

        $payment = $booking->payments()->first();
        $paidBy = $booking->paidBy();
        $hasReturned = $request->session()->get(self::RETURNED) === $booking->id;

        if ($booking->status === BookingStatus::Pending && $payment !== null && in_array($payment->status, [PaymentStatus::Open, PaymentStatus::Processing], true)) {
            Engine::ask($payment);
            $booking->refresh();
            $payment->refresh();
        }

        if ($hasReturned && $booking->status === BookingStatus::Confirmed) {
            return self::toThanks($request, $booking);
        }

        $language = $booking->language;
        $words = Words::words('reservation', $language);
        // Nothing is booked while nobody said yes, nor after a no.
        $isAsked = $booking->is_request && ($booking->answered_at === null || $booking->status === BookingStatus::Refused);
        $words = [...Arr::except($words, ['request']), ...$isAsked ? $words['request'] : []];
        $price = fn (int $amount): string => Money::shown($amount, $booking->currency, $language);
        $state = self::stateOf($booking, $payment, $hasReturned);
        $isOnItsWay = self::isOnItsWay($state);
        $choices = ! $isOnItsWay && Payments::canTryAgain($booking) ? Payments::providers($booking) : [];
        $isHeld = $booking->hold_until > now();
        $back = Cancelling::comesBack($booking, now());

        return $public->show($request, new Page(['path' => $booking->path(), 'title' => $words['title'], 'language' => $language, 'noindex' => true]), 'modules/booking/site/reservation', [
            'booking' => [
                'number' => $isAsked ? $words['title'] : Shown::nameOf($booking, $language),
                'isTest' => $booking->is_test,
                'title' => $booking->title,
                'when' => Shown::when($booking->start(), $booking->unit === 'night', $language),
                'people' => $booking->party()->text($language),
                'resource' => Shown::resourceOf($booking, $language),
                'day' => Shown::day($booking->placed_at->copy()->setTimezone($booking->timezone), $language),
                'name' => $booking->name,
                'email' => $booking->email,
                'paidWith' => $paidBy === null ? null : app(Providers::class)->paidWith($paidBy->provider, $language, $paidBy->method),
                'state' => $state,
                // Why it was refused, as a person wrote it.
                'refusal' => $booking->refusal,
                'stateText' => Words::word('reservation.states.'.match (true) {
                    $isHeld || ! in_array($state, ['pending', 'failed'], true) => $state,
                    default => ['pending' => 'late', 'failed' => 'failed_late'][$state],
                }, $language, [
                    'until' => $booking->hold_until === null ? '' : Shown::moment($booking->hold_until, $booking->timezone, $language),
                    'moment' => $booking->withdrawn_at === null ? '' : Shown::moment($booking->withdrawn_at, $booking->timezone, $language),
                ]),
                // The page asks again by itself.
                'isWaiting' => $state === 'waiting',
                'amounts' => $booking->total === 0 ? null : [
                    'lines' => Shown::lines($booking->lines, $booking->unit === 'night', $booking->currency, $language),
                    'total' => $price($booking->total),
                    'vat' => Shown::vat($booking->vat_rate, $booking->vat_total, $booking->currency, $language),
                    'rows' => Shown::money($booking, $language),
                ],
            ],
            'rules' => ! in_array($booking->status, BookingStatus::OPEN, true) ? null : [
                'title' => Words::word('cancel.title', $language),
                'lines' => Shown::cancellation($booking->cancellation, $booking->paid_total ?: $booking->due_now, $booking->timezone, $booking->currency, $language),
            ],
            'providers' => app(Providers::class)->choices($choices, $language, isset($choices[Stripe::NAME]) && Payment::klarna($booking)),
            'pay' => $choices === [] ? null : $booking->path('/pay'),
            'cancel' => ! self::canBeCancelled($booking, $isOnItsWay) ? null : [
                'action' => $booking->path('/cancel'),
                'back' => $back,
                'text' => match (true) {
                    $booking->isWaiting() => $words['cancel_unpaid'],
                    $booking->paid_total === 0 => $words['cancel_arrival'],
                    $back === 0 => $words['cancel_nothing'],
                    default => Words::word('reservation.cancel_back', $language, ['amount' => $price($back)]),
                },
            ],
            'withdraw' => ! $booking->canBeWithdrawn() ? null : [
                'action' => $booking->path('/withdraw'),
                // The second step, once the visitor said it.
                'confirm' => $request->session()->get(self::WITHDRAWS) === $booking->id ? $booking->path('/withdraw/confirm') : null,
                'address' => $booking->path(),
            ],
            'words' => Arr::except($words, ['states']),
        ], measured: false);
    }

    /**
     * Where the provider sends the visitor back. Nothing in this address is believed: the server asks the provider.
     */
    public function return(Request $request): Response
    {
        $booking = self::booking($request);

        if ($booking === null) {
            return app(PageController::class)($request);
        }

        if (($payment = $booking->payments()->first()) !== null) {
            Engine::ask($payment);
        }

        $request->session()->put(self::RETURNED, $booking->id);

        return $booking->refresh()->status === BookingStatus::Confirmed ? self::toThanks($request, $booking) : redirect($booking->path(), 303);
    }

    public function pay(Request $request): Response
    {
        $booking = self::booking($request);

        if ($booking === null) {
            return app(PageController::class)($request);
        }

        $choice = $request->input('provider');

        if (! is_string($choice) || ! isset(Payments::providers($booking)[Providers::behind($choice)])) {
            throw self::refusal('cannot_pay', $booking);
        }

        if ($choice === Klarna::NAME && ! Payment::klarna($booking)) {
            throw ValidationException::withMessages(['form' => HostedProvider::word('no_klarna', $booking->language)])->redirectTo($booking->path());
        }

        try {
            $payment = Payments::tryAgain($booking, $choice);
        } catch (ProviderUnreachable) {
            throw self::refusal('no_answer', $booking);
        }

        $request->session()->forget(self::RETURNED);

        if ($payment === null && $booking->refresh()->status === BookingStatus::Pending) {
            throw self::refusal('cannot_pay', $booking);
        }

        return $payment === null ? redirect($booking->path(), 303) : CheckoutController::handOver($payment, $booking);
    }

    /**
     * Whoever booked gets back what the conditions of the booking say, once a person sends it. The form says which amount they saw.
     */
    public function cancel(Request $request): Response
    {
        $booking = self::booking($request);

        if ($booking === null) {
            return app(PageController::class)($request);
        }

        $back = $request->input('back');

        // As the page decides whether it has the button.
        if (! self::canBeCancelled($booking, self::isOnItsWay(self::stateOf($booking, $booking->payments()->first(), $request->session()->get(self::RETURNED) === $booking->id)))) {
            throw self::refusal('refused.ended', $booking);
        }

        if (! is_scalar($back) || (string) $back !== (string) Cancelling::comesBack($booking, now())) {
            throw self::refusal('cancel_changed', $booking);
        }

        try {
            Cancelling::cancel($booking, isByVisitor: true);
        } catch (Refused $refused) {
            throw self::refusal($refused->reason === 'busy' ? 'no_answer' : 'refused.ended', $booking);
        }

        return redirect($booking->path(), 303);
    }

    /**
     * The first step of the function to withdraw that a contract made on the web must have (article 11a of 2011/83/EU, in Italy 54-bis of the consumer code). Nothing happened
     * yet: the page asks once more, with a button of its own.
     */
    public function withdraw(Request $request): Response
    {
        $booking = self::booking($request);

        if ($booking === null) {
            return app(PageController::class)($request);
        }

        $request->session()->flash(self::WITHDRAWS, $booking->id);

        return redirect($booking->path(), 303);
    }

    /**
     * The second step: now it counts. It asks no reason and gives nothing back: a person does.
     */
    public function confirmWithdrawal(Request $request): Response
    {
        $booking = self::booking($request);

        if ($booking === null) {
            return app(PageController::class)($request);
        }

        Cancelling::withdraw($booking);

        return redirect($booking->path(), 303);
    }

    /**
     * For the booking that this browser just made. The address says nothing of it, so the page is measured like any other: a tool there can read the whole page, so it says
     * neither who booked nor when they come, and has no address with the secret.
     */
    public function thanks(Request $request, PublicPage $public): Response
    {
        $booking = self::done($request);
        $language = (string) Bookings::languageOf($request->route('language'));

        if ($booking === null) {
            return redirect(Site::home($language), 303);
        }

        $words = Words::words('thanks', $language);

        return $public->show($request, new Page(['path' => Bookings::path($language, 'thanks'), 'title' => $words['title'], 'language' => $language, 'noindex' => true]), 'modules/booking/site/thanks', [
            'number' => $booking->code() === null ? null : Words::word('thanks.number', $language, ['number' => $booking->code()]),
            'test' => $booking->is_test ? Words::word('reservation.test', $language) : null,
            'href' => Bookings::path($language, 'thanks/booking'),
            // For the tools in the browser. The server says it too, with the same number. A test is none.
            'event' => match (true) {
                $booking->code() === null => null,
                $booking->paid_total > 0 => ['name' => 'purchase', 'fields' => Payments::purchase($booking), 'id' => $booking->code()],
                default => ['name' => 'form_sent', 'fields' => ['form' => CheckoutController::FORM], 'id' => $booking->code()],
            },
            'words' => $words,
        ]);
    }

    /**
     * From the thanks to the page of that booking.
     */
    public function thanked(Request $request): RedirectResponse
    {
        return redirect(self::done($request)?->path() ?? Site::home((string) Bookings::languageOf($request->route('language'))), 303);
    }

    /**
     * For whoever lost the address: the bookings go to the email with which they were made.
     */
    public function find(Request $request, PublicPage $public): Response
    {
        $language = (string) Bookings::languageOf($request->route('language'));
        $path = Bookings::path($language, 'find');
        $words = Words::words('find', $language);

        return $public->show($request, new Page(['path' => $path, 'title' => $words['title'], 'language' => $language, 'noindex' => true]), 'modules/booking/site/find', [
            'action' => $path,
            'isSent' => $request->session()->get(self::ASKED) === true,
            'words' => Arr::except($words, 'too_many'),
        ], measured: false);
    }

    /**
     * The same answer whether or not there is anything for this email, or the form would tell strangers who comes here.
     */
    public function send(Request $request): Response
    {
        $language = (string) Bookings::languageOf($request->route('language'));
        $path = Bookings::path($language, 'find');
        $email = CheckoutController::check($request, ['email' => CheckoutController::EMAIL], $language, $path)['email'];
        $bookings = Booking::query()->where('email_hash', Booking::emailHash($email))
            ->where(fn ($query) => $query->whereNotNull('confirmed_at')->orWhereIn('status', [BookingStatus::Requested, BookingStatus::Pending])->orWhere('paid_total', '>', 0))->latest('id')->limit(self::MAILED)->get();

        // Each to the address that was written when booking, not to the typed one: two spellings can have the same hash.
        foreach ($bookings->groupBy(fn (Booking $booking): string => (string) $booking->email) as $to => $own) {
            Mail::add('bookings', (string) Str::uuid(), (string) $to, $language, data: ['bookings' => $own->modelKeys()]);
        }

        $request->session()->flash(self::ASKED, true);

        return redirect($path, 303);
    }

    public static function toThanks(Request $request, Booking $booking): RedirectResponse
    {
        $request->session()->forget(self::RETURNED);
        $request->session()->put(self::DONE, [$booking->id, $booking->secret_hash]);

        return redirect(Bookings::path($booking->language, 'thanks'), 303);
    }

    private static function stateOf(Booking $booking, ?Payment $payment, bool $hasReturned): string
    {
        return match (true) {
            $booking->isUnanswered() => 'unanswered',
            $booking->status === BookingStatus::Pending => match ($payment?->status) {
                PaymentStatus::Processing => 'processing',
                PaymentStatus::Review => 'review',
                PaymentStatus::Failed, PaymentStatus::Expired => 'failed',
                PaymentStatus::Open => $hasReturned ? 'waiting' : 'pending',
                default => 'pending',
            },
            $booking->status === BookingStatus::Expired && $booking->paid_total > 0 => 'no_place',
            $booking->status === BookingStatus::Expired && $booking->isMoneyUnsure() => 'review',
            $booking->isTakenBack() => 'taken_back',
            $booking->withdrawn_at !== null && $booking->status !== BookingStatus::Cancelled => 'withdrawn',
            default => $booking->status->value,
        };
    }

    private static function isOnItsWay(string $state): bool
    {
        return in_array($state, ['waiting', 'processing', 'review'], true);
    }

    private static function canBeCancelled(Booking $booking, bool $isOnItsWay): bool
    {
        return match ($booking->status) {
            BookingStatus::Requested => $booking->hold_until > now(),
            BookingStatus::Pending => ! $isOnItsWay,
            BookingStatus::Confirmed => $booking->starts_at > now() && $booking->withdrawn_at === null,
            default => false,
        };
    }

    private static function booking(Request $request): ?Booking
    {
        return Booking::withSecret((string) $request->route('secret'));
    }

    private static function done(Request $request): ?Booking
    {
        [$id, $hash] = [...(array) $request->session()->get(self::DONE), null, null];
        $booking = is_int($id) ? Booking::query()->whereNotNull('confirmed_at')->find($id) : null;

        // A new secret address ends the sessions that knew the old one.
        return $booking !== null && is_string($hash) && hash_equals($booking->secret_hash, $hash) ? $booking : null;
    }

    private static function refusal(string $word, Booking $booking): ValidationException
    {
        return ValidationException::withMessages(['form' => Words::word(str_contains($word, '.') ? $word : "reservation.$word", $booking->language)])->redirectTo($booking->path());
    }
}
