<?php

namespace Narvi\Booking;

use App\Models\Integration;
use App\Models\Setting;
use App\Site;
use Illuminate\Http\Request;
use Narvi\Booking\Mails\Mail;
use Narvi\Booking\Offers\Offer;
use Narvi\Payments\Providers;
use Narvi\Payments\Seller;

/**
 * What holds for all the bookings of the site.
 *
 * @phpstan-type Settings array{timezone: string, currency: string, emails_to: string|null, klarna: bool}
 */
final class Bookings
{
    private const string SETTING = 'booking';

    /**
     * What a person must still set up before visitors can book.
     *
     * @return list<string> "seller": the name, address, email or country of who sells. "pages": the conditions, the privacy, or the withdrawal when a public offer
     *                      has it. "timezone": nobody chose one. "offer": none is public. "payment": a public offer asks for money at once, and no service that takes
     *                      real money is connected. "mail": the mails go to the log. "scheduler": nothing sent them for an hour
     */
    public static function missing(): array
    {
        $offers = Offer::query()->public();

        return array_keys(array_filter([
            'seller' => ! Seller::knows(),
            'pages' => ! Seller::hasPages(['terms_page', 'privacy_page', ...$offers->clone()->where('withdrawal', true)->exists() ? ['withdrawal_page'] : []]),
            'timezone' => ! isset(self::stored()['timezone']),
            'offer' => $offers->clone()->doesntExist(),
            'payment' => $offers->clone()->where('payment', '!=', 'arrival')->exists() && app(Providers::class)->live() === [],
            'mail' => app()->isProduction() && in_array(config('mail.default'), ['log', 'array'], true),
            'scheduler' => ! Mail::isRunning(),
        ]));
    }

    /**
     * Whether whoever asks can book. Before visitors do, an administrator can try everything with the test keys of a provider, once nothing else is missing.
     */
    public static function opensFor(Request $request): bool
    {
        $missing = self::missing();

        // Whoever tries it can do without a mail.
        return $missing === [] || (array_diff($missing, ['mail', 'scheduler']) === ['payment'] && $request->user()?->can('administer') === true && app(Providers::class)->connected() !== []);
    }

    /**
     * Those with which this visitor can pay now. The ones with test keys are only for an administrator, while visitors cannot book yet.
     *
     * @return array<string, Integration> by the name of the provider
     */
    public static function providers(Request $request): array
    {
        return match (true) {
            self::missing() === [] => app(Providers::class)->live(),
            self::opensFor($request) => app(Providers::class)->connected(),
            default => [],
        };
    }

    /**
     * An address below /booking, with the language in front when it is not that of the site.
     */
    public static function path(string $language, string $below): string
    {
        return self::start($language)."/booking/$below";
    }

    /**
     * What stands in front of an address in a language.
     */
    public static function start(string $language): string
    {
        return $language === Site::current()->language ? '' : '/'.strtolower($language);
    }

    /**
     * @param  string|null  $named  as an address has it, null for the language of the site
     * @return string|null null when the site does not have it
     */
    public static function languageOf(?string $named): ?string
    {
        $site = Site::current();

        return $named === null ? $site->language : array_find(array_slice($site->allLanguages(), 1), fn (string $language): bool => strtolower($language) === $named);
    }

    /**
     * "timezone" is that of the places that have none of their own. "emails_to" gets the mails for the owner, and null is the email of who sells.
     *
     * @return Settings
     */
    public static function settings(): array
    {
        /** @var Settings */
        return [...['timezone' => 'UTC', 'currency' => 'EUR', 'emails_to' => null, 'klarna' => false], ...self::stored()];
    }

    /**
     * @param  Settings  $settings
     */
    public static function save(array $settings): void
    {
        Setting::write(self::SETTING, $settings);
    }

    /**
     * @return array<string, mixed>
     */
    private static function stored(): array
    {
        return (array) Setting::read(self::SETTING);
    }
}
