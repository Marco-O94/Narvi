<?php

use App\Http\Middleware\NotStored;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Narvi\Booking\Calendars\CalendarFile;
use Narvi\Booking\Calendars\CalendarsController;
use Narvi\Booking\Offers\OfferController;
use Narvi\Booking\Offers\ResourceController;
use Narvi\Booking\Offers\ScheduleController;
use Narvi\Booking\Panel\BookingsController;
use Narvi\Booking\Panel\CalendarController;
use Narvi\Booking\Panel\SettingsController;
use Narvi\Booking\Site\BookController;
use Narvi\Booking\Site\CheckoutController;
use Narvi\Booking\Site\OnlyWhenOpen;
use Narvi\Booking\Site\ReservationController;

// With the language in front when it is not that of the site, as the pages do. A page of the site can have these addresses while there is nothing to book.
foreach (['', '{language}/'] as $start) {
    Route::middleware('web')->where(['language' => '[a-z]{2,3}(-[a-z0-9]+)*', 'slug' => '[a-z0-9-]+', 'secret' => '[A-Za-z0-9]{48}'])->group(function () use ($start) {
        $end = $start === '' ? '' : 'language.';

        Route::middleware([OnlyWhenOpen::class.':offers', 'throttle:booking'])->name("booking.site.$end")->group(function () use ($start) {
            Route::get("{$start}book", [BookController::class, 'offers'])->name('offers');
            Route::get("{$start}book/{slug}", [BookController::class, 'offer'])->name('offer');
        });

        Route::prefix("{$start}booking")->name("booking.buy.$end")->group(function () {
            Route::middleware([OnlyWhenOpen::class.':checkout', NotStored::class])->group(function () {
                Route::get('checkout', [CheckoutController::class, 'show'])->name('checkout');
                Route::post('checkout', [CheckoutController::class, 'place'])->middleware('throttle:booking')->name('place');
            });

            // These go on when nobody can book any more, for whoever booked before. None has the middleware "auth" or "guest": who books is nobody of the panel.
            Route::middleware([OnlyWhenOpen::class.':bookings', NotStored::class])->group(function () {
                Route::get('thanks', [ReservationController::class, 'thanks'])->name('thanks');
                Route::get('thanks/booking', [ReservationController::class, 'thanked'])->name('thanked');
                Route::get('find', [ReservationController::class, 'find'])->name('find');
                // It can send a mail to an address that somebody typed.
                Route::post('find', [ReservationController::class, 'send'])->middleware('throttle:booking-mails')->name('send');

                Route::middleware('throttle:booking')->prefix('reservations/{secret}')->group(function () {
                    Route::get('/', [ReservationController::class, 'show'])->name('booking');
                    Route::get('return', [ReservationController::class, 'return'])->name('return');
                    Route::post('pay', [ReservationController::class, 'pay'])->name('pay');
                    Route::post('cancel', [ReservationController::class, 'cancel'])->name('cancel');
                    Route::post('withdraw', [ReservationController::class, 'withdraw'])->name('withdraw');
                    Route::post('withdraw/confirm', [ReservationController::class, 'confirmWithdrawal'])->name('withdraw.confirm');
                });
            });
        });
    });
}

// Without a session: only other sites ask for it.
Route::get('booking/calendars/{resource}-{key}.ics', CalendarFile::class)->where(['resource' => '[1-9][0-9]{0,14}', 'key' => '[a-f0-9]{40}'])->middleware('throttle:booking-file')->name('booking.file');

Route::middleware(['web', 'auth', 'verified', 'approved'])->prefix('admin/booking')->name('booking.')->group(function () {
    Route::get('calendar', CalendarController::class)->name('calendar');

    Route::get('bookings', [BookingsController::class, 'index'])->name('bookings.index');
    Route::get('bookings/create', [BookingsController::class, 'create'])->name('bookings.create');
    Route::post('bookings', [BookingsController::class, 'store'])->name('bookings.store');

    Route::whereNumber('booking')->scopeBindings()->group(function () {
        Route::get('bookings/{booking}', [BookingsController::class, 'show'])->name('bookings.show');
        Route::post('bookings/{booking}/accept', [BookingsController::class, 'accept'])->name('bookings.accept');
        Route::post('bookings/{booking}/refuse', [BookingsController::class, 'refuse'])->name('bookings.refuse');
        Route::post('bookings/{booking}/move', [BookingsController::class, 'move'])->name('bookings.move');
        Route::post('bookings/{booking}/assign', [BookingsController::class, 'assign'])->name('bookings.assign');
        Route::post('bookings/{booking}/paid', [BookingsController::class, 'paid'])->name('bookings.paid');
        Route::post('bookings/{booking}/no-show', [BookingsController::class, 'noShow'])->name('bookings.no-show');
        Route::post('bookings/{booking}/problem/done', [BookingsController::class, 'endProblem'])->name('bookings.problem');
        Route::post('bookings/{booking}/mails/{mail}/again', [BookingsController::class, 'sendAgain'])->whereNumber('mail')->withoutScopedBindings()->name('bookings.mail');
        // Once money came in it asks for an administrator and the password.
        Route::post('bookings/{booking}/cancel', [BookingsController::class, 'cancel'])->name('bookings.cancel');

        Route::middleware('can:administer')->group(function () {
            Route::post('bookings/{booking}/secret', [BookingsController::class, 'renew'])->name('bookings.secret');
            Route::post('bookings/{booking}/payments/{payment}/ask', [BookingsController::class, 'ask'])->whereUuid('payment')->name('bookings.ask');
            Route::post('bookings/{booking}/refunds/{refund}/ask', [BookingsController::class, 'askRefund'])->whereUuid('refund')->name('bookings.refunds.ask');

            Route::middleware(RequirePassword::class)->group(function () {
                Route::get('bookings/{booking}/unlock', [BookingsController::class, 'unlock'])->name('bookings.unlock');
                Route::post('bookings/{booking}/refunds', [BookingsController::class, 'refund'])->name('bookings.refund');
                Route::post('bookings/{booking}/payments/{payment}/refund', [BookingsController::class, 'giveBack'])->whereUuid('payment')->name('bookings.give-back');
                Route::post('bookings/{booking}/keep', [BookingsController::class, 'keep'])->name('bookings.keep');
            });
        });
    });

    Route::get('offers', [OfferController::class, 'index'])->name('offers.index');
    Route::get('offers/create', [OfferController::class, 'create'])->name('offers.create');
    Route::post('offers', [OfferController::class, 'store'])->name('offers.store');

    Route::whereNumber('offer')->group(function () {
        Route::get('offers/{offer}', [OfferController::class, 'edit'])->name('offers.edit');
        Route::put('offers/{offer}', [OfferController::class, 'update'])->name('offers.update');
        Route::delete('offers/{offer}', [OfferController::class, 'destroy'])->name('offers.destroy');
        // Everybody may read what it costs, and only administrators change it.
        Route::get('offers/{offer}/terms', [OfferController::class, 'terms'])->name('offers.terms');
        Route::put('offers/{offer}/terms', [OfferController::class, 'updateTerms'])->middleware('can:administer')->name('offers.terms.update');
        Route::get('offers/{offer}/try', [OfferController::class, 'try'])->withTrashed()->name('offers.try');
    });

    Route::get('resources', [ResourceController::class, 'index'])->name('resources.index');
    Route::get('resources/create', [ResourceController::class, 'create'])->name('resources.create');
    Route::post('resources', [ResourceController::class, 'store'])->name('resources.store');

    Route::whereNumber('resource')->group(function () {
        Route::get('resources/{resource}', [ResourceController::class, 'edit'])->name('resources.edit');
        Route::put('resources/{resource}', [ResourceController::class, 'update'])->name('resources.update');
        Route::delete('resources/{resource}', [ResourceController::class, 'destroy'])->name('resources.destroy');

        Route::middleware('can:administer')->whereNumber('calendar')->scopeBindings()->group(function () {
            Route::post('resources/{resource}/address', [CalendarsController::class, 'renew'])->name('resources.address');
            Route::post('resources/{resource}/calendars', [CalendarsController::class, 'store'])->name('resources.calendars.store');
            Route::put('resources/{resource}/calendars/{calendar}', [CalendarsController::class, 'update'])->name('resources.calendars.update');
            Route::post('resources/{resource}/calendars/{calendar}/read', [CalendarsController::class, 'read'])->name('resources.calendars.read');
            Route::delete('resources/{resource}/calendars/{calendar}', [CalendarsController::class, 'destroy'])->name('resources.calendars.destroy');
        });
    });

    Route::get('closings', [ScheduleController::class, 'index'])->name('closings.index');
    Route::post('closings', [ScheduleController::class, 'store'])->name('closings.store');
    Route::delete('closings/{closing}', [ScheduleController::class, 'destroy'])->whereNumber('closing')->name('closings.destroy');

    Route::middleware('can:administer')->group(function () {
        Route::get('bookings/export', [BookingsController::class, 'export'])->name('bookings.export');
        Route::get('bookings/list', [BookingsController::class, 'list'])->name('bookings.list');
        Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    });
});
