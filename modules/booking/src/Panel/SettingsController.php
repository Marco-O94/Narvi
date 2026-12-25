<?php

namespace Narvi\Booking\Panel;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\RevisionConflict;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Locale;
use Narvi\Booking\Bookings;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\Price;
use Narvi\Payments\Klarna;
use Narvi\Payments\Providers;
use Narvi\Payments\Seller;
use Narvi\Payments\Stripe;

/**
 * What holds for all the bookings, and who sells, which is one fact of the site for all that is sold on it.
 */
class SettingsController extends Controller
{
    private const array OWN = ['timezone', 'currency', 'emails_to', 'klarna'];

    /** Those of Seller that say something about a service. The legal guarantee is for goods. */
    private const array PAGES = ['terms_page', 'privacy_page', 'withdrawal_page'];

    public function edit(): Response
    {
        $seller = Seller::current();
        $ids = array_filter(Arr::only($seller, self::PAGES));
        $paths = $ids === [] ? [] : Page::query()->whereKey($ids)->pluck('path', 'id')->all();
        $settings = Bookings::settings();

        return Inertia::render('modules/booking/settings', [
            'settings' => [
                ...$settings,
                ...Arr::only($seller, ['seller', 'country', 'vat_note', 'keep_years']),
                ...array_map(fn (?int $id): ?string => $paths[$id ?? 0] ?? null, Arr::only($seller, self::PAGES)),
            ],
            'missing' => Bookings::missing(),
            'hasPrices' => self::hasPrices(),
            'noKlarna' => self::whyNoKlarna(),
            'currencies' => Providers::CURRENCIES,
            'seen' => ['own' => RevisionConflict::seen($settings), 'seller' => RevisionConflict::seen($seller)],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $text = fn (int $max): array => ['bail', 'nullable', 'string', 'regex:/^[^\x00]*$/Du', "max:$max"];
        $isCountry = fn (string $name, string $value, Closure $fail) => ! extension_loaded('intl') || Locale::getDisplayRegion("-$value", 'en') !== $value || $fail(__('No country has this code.'));
        $values = $request->validate([
            'seen' => ['required', 'array:own,seller'],
            'seen.*' => ['required', 'string'],
            'timezone' => ['required', 'string', 'timezone:all'],
            'currency' => ['required', Rule::in(Providers::CURRENCIES)],
            'emails_to' => [...$text(254), 'email'],
            'klarna' => ['required', 'boolean:strict'],
            'seller' => ['required', 'array:name,address,email,phone,tax_number,register'],
            'seller.name' => $text(255),
            'seller.address' => $text(500),
            'seller.email' => [...$text(254), 'email'],
            'seller.phone' => $text(50),
            'seller.tax_number' => $text(50),
            'seller.register' => $text(255),
            'country' => ['bail', 'nullable', 'string', 'regex:/^[A-Z]{2}$/D', $isCountry],
            'vat_note' => $text(500),
            ...array_fill_keys(self::PAGES, [...$text(255), Rule::exists('pages', 'path')->withoutTrashed()]),
            'keep_years' => ['required', 'integer:strict', 'between:1,30'],
        ], [
            'country.regex' => __('Write the code of the country with two capital letters, such as IT.'),
            ...array_fill_keys(array_map(fn (string $name): string => "$name.exists", self::PAGES), __('No page has this path.')),
        ], ['seller.email' => __('email'), 'emails_to' => __('email'), 'keep_years' => __('number of years')]);

        // It may ask Stripe, so before the transaction.
        $noKlarna = $values['klarna'] ? self::whyNoKlarna() : null;

        DB::transaction(function () use ($values, $noKlarna): void {
            // The first lock is that of who sells, which has a row to lock also before anybody saved.
            Seller::lock();
            $before = Bookings::settings();
            RevisionConflict::refuseUnlessSeen($values['seen']['own'], $before);

            if ($values['currency'] !== $before['currency'] && self::hasPrices()) {
                // The amounts would stay as they are and mean something else.
                throw ValidationException::withMessages(['currency' => __('There are prices in this currency already, so it stays.')]);
            }

            if ($noKlarna !== null && ! $before['klarna']) {
                throw ValidationException::withMessages(['klarna' => __('Klarna must be on for Stripe first.')]);
            }

            /** @var array{timezone: string, currency: string, emails_to: string|null, klarna: bool} $own */
            $own = Arr::only($values, self::OWN);

            if ($own['timezone'] !== $before['timezone']) {
                // Whoever is booking one finishes first, and is then found.
                BookingResource::query()->whereNull('timezone')->orderBy('id')->lockForUpdate()->get(['id']);
            }

            Bookings::save($own);
            Offer::refuseTwoZones('timezone');
            $pages = Arr::only($values, self::PAGES);
            $ids = Page::query()->whereIn('path', array_filter($pages))->pluck('id', 'path')->all();
            Seller::change($values['seen']['seller'], [...Arr::only($values, ['seller', 'country', 'vat_note', 'keep_years']), ...array_map(fn (?string $path): ?int => $ids[$path ?? ''] ?? null, $pages)]);
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Settings saved.')]);

        return redirect()->route('booking.settings.edit');
    }

    /**
     * @return 'not_connected'|'not_chosen'|'off'|null null when it can be offered
     */
    private static function whyNoKlarna(): ?string
    {
        $stripe = app(Providers::class)->connected()[Stripe::NAME] ?? null;

        return match (true) {
            $stripe === null => 'not_connected',
            ($stripe->settings->klarna ?? null) !== 'yes' => 'not_chosen',
            Klarna::state($stripe) === 'off' => 'off',
            default => null,
        };
    }

    private static function hasPrices(): bool
    {
        return Price::query()->exists() || Offer::withTrashed()->whereNotNull('deposit_amount')->exists();
    }
}
