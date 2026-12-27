<?php

namespace Narvi\Booking;

use App\Site;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Narvi\Booking\Availability\Clock;
use Narvi\Booking\Calendars\Calendar;
use Narvi\Booking\Calendars\Calendars;
use Narvi\Booking\Calendars\Clashes;
use Narvi\Booking\Mails\Mail;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Panel\BookingsController;
use Narvi\Booking\Payments\Payment;
use Narvi\Booking\Payments\Payments;
use Narvi\Booking\Payments\Refund;
use Narvi\Booking\Payments\Refunds;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingChanged;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Booking\Reservations\Holds;
use Narvi\Booking\Reservations\Reservations;
use Narvi\Booking\Reservations\Tidy;
use Narvi\Booking\Site\BookController;
use Narvi\Booking\Site\OnlyWhenOpen;
use Narvi\Booking\Tools\CheckAvailability;
use Narvi\Booking\Tools\GetBooking;
use Narvi\Booking\Tools\GetOffer;
use Narvi\Booking\Tools\GetSetup;
use Narvi\Booking\Tools\ListBookings;
use Narvi\Booking\Tools\ListOffers;
use Narvi\Booking\Tools\SaveOffer;
use Narvi\Core\Modules\Modules;
use Narvi\Payments\PaymentChanged;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\Providers;
use Narvi\Payments\RefundStatus;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class BookingServiceProvider extends ServiceProvider
{
    /** How often one address may ask for each of the public routes, in a minute. The others 10 times, because each of them asks a provider or writes a booking. */
    private const array PER_MINUTE = ['booking' => 60, 'return' => 30, 'offer' => 60, 'offers' => 30];

    public function boot(Modules $modules): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'booking');
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');

        $modules->blocks('booking', __DIR__.'/../blocks');
        $modules->source('booking', 'offer', Blocks::offer(...));
        $modules->source('booking', 'list', Blocks::list(...));
        $modules->sitemap('booking', BookController::addresses(...));
        $modules->translations('booking', BookController::pathIn(...));
        $modules->images('booking', fn (): Collection => Offer::query()->orderBy('id')->get(['id', 'texts', 'pictures'])->map(fn (Offer $offer): array => [
            'name' => __('offer ":title"', ['title' => (string) $offer->text('title', Site::current()->language)]),
            'href' => route('booking.offers.edit', $offer, absolute: false),
            'holds' => $offer->pictures,
        ]));
        $modules->starterPage('booking', '/bookings', 'Book', __DIR__.'/../resources/starter/bookings.json');

        foreach ([ListOffers::class, GetOffer::class, SaveOffer::class, CheckAvailability::class, ListBookings::class, GetBooking::class, GetSetup::class] as $tool) {
            $modules->tool('booking', $tool);
        }

        $modules->pages('booking', __DIR__.'/../resources/js/pages');
        $modules->navigation('booking', 'Calendar', 'booking.calendar');
        $modules->navigation('booking', 'Bookings', 'booking.bookings.index');
        $modules->navigation('booking', 'Offers', 'booking.offers.index');
        $modules->navigation('booking', 'Resources', 'booking.resources.index');
        $modules->navigation('booking', 'Closing days', 'booking.closings.index');
        $modules->navigation('booking', 'Settings', 'booking.settings.edit', 'administer');
        $modules->summary('booking', 'Arrivals today', 'booking.calendar', fn (): array => [
            'total' => BookingsController::in(Booking::query(), 'arrivals')->count(),
            'detail' => __('confirmed'),
        ]);
        $modules->summary('booking', 'Requests to answer', 'booking.bookings.index', fn (): array => [
            'total' => BookingsController::in(Booking::query(), 'requests')->count(),
            'detail' => __('from visitors'),
        ], ['state' => 'requests']);
        $modules->summary('booking', 'Bookings with a problem', 'booking.bookings.index', fn (): array => [
            'total' => BookingsController::in(Booking::query(), 'problem')->count(),
            'detail' => __('to check'),
        ], ['state' => 'problem']);
        $modules->summary('booking', 'To give back', 'booking.bookings.index', fn (): array => [
            // One with a problem is counted there, or the menu would say two.
            'total' => BookingsController::in(Booking::query(), 'back')->whereNull('problem')->count(),
            'detail' => __('cancelled bookings'),
        ], ['state' => 'back']);
        $modules->summary('booking', 'Calendars to look at', 'booking.resources.index', fn (): array => [
            'total' => Calendar::query()->needsLook()->count(),
            'detail' => __('of other sites'),
        ]);
        $modules->dashboardList('booking', 'next', 'Next bookings', 'The five bookings that begin next, or that are going on, with who booked, what and when.', 'booking.bookings.index', fn (): Collection => BookingsController::in(Booking::query(), 'next')->orderBy('starts_at')->orderBy('id')->limit(5)->get()->map(fn (Booking $booking): array => [
            'title' => $booking->name ?? __('No name'),
            'detail' => self::said($booking),
            'href' => route('booking.bookings.show', $booking, absolute: false),
        ]));
        $modules->setupStep('booking', 'Add what can be booked', 'booking.offers.index', fn (): bool => Offer::query()->exists());

        $modules->sharedRoutes('booking', 'booking.site.', OnlyWhenOpen::isTaken(...));
        $modules->sharedRoutes('booking', 'booking.buy.', OnlyWhenOpen::isTaken(...));
        Event::listen(BookingChanged::class, Mail::about(...));
        Event::listen(BookingChanged::class, Clashes::heard(...));

        // Stripe and PayPal, which administrators can connect from now on.
        $this->app->make(Providers::class)->serve('booking', Payment::class);
        Event::listen(PaymentChanged::class, Payments::heard(...));

        // Nobody would hear that the money arrived. A page that nobody closed counts no more after an hour, also when the schedule does not run.
        $modules->staysOn('booking', fn (): ?string => match (true) {
            Payment::query()->where('is_test', false)->whereIn('status', [PaymentStatus::Created, PaymentStatus::Open])->where('closes_at', '>', now()->subHour())->exists() => (string) __('Somebody is paying a booking now. Try again in an hour.'),
            Payment::query()->where('is_test', false)->where('status', PaymentStatus::Processing)->exists() => (string) __('The money of a booking is still on its way, which can take some days.'),
            Refund::query()->where('status', RefundStatus::Created)->exists() => (string) __('A refund of a booking still waits for the answer of the provider.'),
            default => null,
        });

        $modules->turningOff(
            'booking',
            Tidy::turnOff(...),
            deleted: [
                'The bookings that nobody paid, also those that still wait for a payment',
                'The requests that nobody accepted',
                'The test bookings',
                'The mails that were sent or failed',
            ],
            stays: [
                'The offers and the resources',
                'The prices and the hours',
                'The other bookings and their payments',
            ],
            notes: [
                'Confirmed bookings stay valid for whoever made them.',
                'The pages of the bookings, the calendar and the mails are gone. Download the list under Bookings first.',
                'The calendars of other sites are not read, and the addresses that you gave them answer nothing.',
                'A room that is sold on another site too can be booked twice.',
                'What was busy on other sites counts again when you turn it back on, until it is read again.',
                'A dispute or a refund made at Stripe or PayPal is not noted. Look there when you turn it back on.',
            ],
        );

        RateLimiter::for('booking', function (Request $request): Limit|array {
            $name = Str::afterLast((string) $request->route()?->getName(), '.');

            // The plain list looks for nothing that is free.
            if ($name === 'offers' && ! $request->has('from')) {
                return Limit::none();
            }

            $limit = Limit::perMinute(self::PER_MINUTE[$name] ?? 10)->by("booking-$name|{$request->ip()}");

            // A form shows it, and not a page with the status 429.
            if ($request->isMethod('GET')) {
                return $limit;
            }

            $refuse = fn () => throw self::tooMany('checkout.too_many', $request);
            $email = $request->input('email');

            // Each booking sends a mail to an address that somebody typed.
            return [$limit->response($refuse), ...$name === 'place' && is_string($email) ? [Limit::perHour(20)->by('booking-place|'.Booking::emailHash($email))->response($refuse)] : []];
        });

        // By the address of who asks, so that nobody tries many secrets.
        RateLimiter::for('booking-file', fn (Request $request): Limit => Limit::perMinute(60)->by("booking-file|{$request->ip()}"));

        RateLimiter::for('booking-mails', function (Request $request): array {
            $email = $request->input('email');
            $refuse = fn () => throw self::tooMany('find.too_many', $request);

            return [
                Limit::perHour(20)->by("booking-mails|{$request->ip()}")->response($refuse),
                // Nobody fills the letter box of somebody else.
                ...is_string($email) ? [Limit::perHour(5)->by('booking-mails|'.Booking::emailHash($email))->response($refuse)] : [],
            ];
        });

        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(function (): void {
            // So that a fault in one never stops the other.
            rescue(Payments::checkAll(...));
            rescue(Refunds::checkAll(...));
        })->name('booking-payments')->everyFiveMinutes()->withoutOverlapping(30));
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(Holds::run(...))->name('booking-holds')->everyFiveMinutes()->withoutOverlapping(30));
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(Mail::sendAll(...))->name('booking-mails')->everyMinute()->withoutOverlapping(10));
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(Reservations::complete(...))->name('booking-complete')->hourly());
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(Tidy::run(...))->name('booking-tidy')->daily());
        // Not when the tasks of each five minutes run, because another site can take its time.
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(Calendars::readAll(...))->name('booking-calendars')->cron('7,22,37,52 * * * *')->withoutOverlapping(10));
    }

    /**
     * When a booking that is open begins, what it is of and how it stands, for the dashboard.
     */
    private static function said(Booking $booking): string
    {
        $values = [
            'date' => CarbonImmutable::parse($booking->first_date)->isoFormat('ll'),
            'time' => Clock::label($booking->starts_at, $booking->timezone),
            'offer' => $booking->title,
        ];

        return match ($booking->status) {
            BookingStatus::Requested => __(':date at :time, :offer, requested', $values),
            BookingStatus::Pending => __(':date at :time, :offer, pending', $values),
            default => __(':date at :time, :offer, confirmed', $values),
        };
    }

    /**
     * On the page with the form. One with a secret in its address does not say where the visitor was, so its own address does.
     */
    private static function tooMany(string $word, Request $request): ValidationException|TooManyRequestsHttpException
    {
        if ($request->isMethodSafe()) {
            return new TooManyRequestsHttpException(60);
        }

        $hasSecret = $request->route('secret') !== null;
        $page = $hasSecret ? (string) preg_replace('~/(pay|cancel|withdraw|withdraw/confirm)$~D', '', "/{$request->path()}") : url()->previousPath();
        $refusal = ValidationException::withMessages(['form' => Words::word($word, Site::current()->languageOf($page))])->status(429);

        return $hasSecret ? $refusal->redirectTo($page) : $refusal;
    }
}
