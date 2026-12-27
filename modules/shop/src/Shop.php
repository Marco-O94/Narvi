<?php

namespace Narvi\Shop;

use App\Models\Integration;
use App\Models\Setting;
use App\Site;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Narvi\Payments\PaymentMessage;
use Narvi\Payments\Providers;
use Narvi\Shop\Checkout\Delivery;
use Narvi\Shop\Mails\Mail;
use Throwable;

/**
 * What holds for the whole shop.
 */
final class Shop
{
    private const string SETTING = 'shop';

    /**
     * Whether a visitor can buy on this site. Everything that would claim it asks here, such as a feed or the
     * availability in the "Offer" of a product. The page of a product says only the price and the stock, which are true without a checkout.
     */
    public static function sells(): bool
    {
        return self::missing() === [];
    }

    /**
     * What a person must still set up before visitors can buy.
     *
     * @return list<string> "seller": the name, address, email or country of who sells. "pages": the conditions, the privacy or the withdrawal, public.
     *                      "delivery": no way for an order to arrive. "vat": no country has a rate of VAT for any product. "currency": one that the providers do
     *                      not take. "payment": no service that takes real money is connected. "mail": the mails go to the log
     *                      and not to who bought. "scheduler": nothing sent them for an hour
     */
    public static function missing(): array
    {
        $canDeliver = Delivery::countries() !== [] || Delivery::pickups() !== [];

        return array_keys(array_filter([
            'seller' => ! Selling::knowsSeller(),
            'pages' => ! Selling::hasPages(),
            'delivery' => ! $canDeliver,
            'vat' => $canDeliver && ! Delivery::hasRates(),
            'currency' => ! in_array(self::settings()['currency'], Selling::CURRENCIES, true),
            'payment' => app(Providers::class)->live() === [],
            'mail' => app()->isProduction() && in_array(config('mail.default'), ['log', 'array'], true),
            'scheduler' => ! Mail::isRunning(),
        ]));
    }

    /**
     * What a person should still do, although visitors can buy without it.
     *
     * @return list<string> "guarantee": no page about the legal guarantee. "phone": none of the seller. "withdraw": the footer has no link to the page on which
     *                      everybody can withdraw. "message": a provider sent no signed message since it has its real keys
     */
    public static function advice(): array
    {
        return array_keys(array_filter([
            'guarantee' => ! isset(Selling::pages(Site::current()->language)['guarantee_page']),
            'phone' => Selling::current()['seller']['phone'] === null,
            'withdraw' => ! str_contains((string) json_encode(Site::current()->footer, JSON_UNESCAPED_SLASHES), '/shop/withdraw'),
            'message' => array_any(app(Providers::class)->live(), fn (Integration $connection, string $name): bool => PaymentMessage::since($name, $connection)->doesntExist()),
        ]));
    }

    /**
     * Whether whoever asks sees the cart. Before visitors do, an administrator can try everything with the test keys of a provider, once nothing else
     * is missing.
     */
    public static function opensFor(Request $request): bool
    {
        $missing = self::missing();

        // Whoever tries it can do without a mail.
        return $missing === [] || (array_diff($missing, ['mail', 'scheduler']) === ['payment'] && $request->user()?->can('administer') === true && app(Providers::class)->connected() !== []);
    }

    /**
     * Those with which this visitor can pay now. The ones with test keys are only for an administrator, while the shop is closed to the others.
     *
     * @return array<string, Integration> by the name of the provider
     */
    public static function providers(Request $request): array
    {
        return match (true) {
            self::sells() => app(Providers::class)->live(),
            self::opensFor($request) => app(Providers::class)->connected(),
            default => [],
        };
    }

    /**
     * An address of the shop below /shop, with the language in front when it is not that of the site.
     */
    public static function path(string $language, string $below): string
    {
        return ($language === Site::current()->language ? '' : '/'.strtolower($language))."/shop/$below";
    }

    /**
     * @return array{currency: string, price_days: int, price_limit: int|null, timezone: string} "price_days" are those of the lowest price that a reduction shows,
     *                                                                                           and "price_limit" the percentage of a change above which the price of an agent waits for a person: null for none. "timezone" is where a day begins and ends for the visitors
     */
    public static function settings(): array
    {
        /** @var array{currency: string, price_days: int, price_limit: int|null, timezone: string} */
        return [...['currency' => 'EUR', 'price_days' => 30, 'price_limit' => 20, 'timezone' => 'UTC'], ...(array) Setting::read(self::SETTING)];
    }

    /**
     * @param  array{currency: string, price_days: int, price_limit: int|null, timezone: string}  $settings
     */
    public static function save(array $settings): void
    {
        Setting::write(self::SETTING, $settings);
    }

    /**
     * Write and give the answer, or for a dry run give the same answer and leave no trace.
     *
     * @template T
     *
     * @param  Closure(): T  $write
     * @return T
     */
    public static function attempt(bool $dryRun, Closure $write): mixed
    {
        DB::beginTransaction();

        try {
            $answer = $write();
            $dryRun ? DB::rollBack() : DB::commit();

            return $answer;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }
}
