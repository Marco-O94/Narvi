<?php

namespace Narvi\Shop;

use App\Models\Page;
use App\Models\Setting;
use App\RevisionConflict;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Narvi\Payments\Providers;
use Narvi\Payments\Seller;
use Narvi\Shop\Checkout\Vat;

/**
 * Who sells and by which rules: what Seller knows for every module, and in the same setting what only the shop asks. It is apart from Shop::settings(), so that saving one never loses the other.
 *
 * @phpstan-type Settings array{seller: array{name: string|null, address: string|null, email: string|null, phone: string|null, tax_number: string|null, register: string|null}, country: string|null, vat_mode: string, vat_note: string|null, orders_email: string|null, terms_page: int|null, privacy_page: int|null, withdrawal_page: int|null, guarantee_page: int|null, withdrawal_days: int, return_cost: string, keep_years: int}
 */
final class Selling
{
    /** Stored by id, so that a page can move. */
    public const array PAGES = Seller::PAGES;

    /** Without these nobody can buy. */
    private const array NEEDED = ['terms_page', 'privacy_page', 'withdrawal_page'];

    public const array CURRENCIES = Providers::CURRENCIES;

    /**
     * "vat_mode" is "destination" for the rates of the country of the buyer, or "home". "vat_note" is a sentence for the mails. "orders_email" gets those for
     * the shop, and null is the email of the seller. "return_cost" says who pays to send an article back, "customer" or "shop". After "keep_years" an order
     * forgets who bought it.
     *
     * @return Settings
     */
    public static function current(): array
    {
        /** @var Settings */
        return [
            'vat_mode' => 'destination', 'orders_email' => null, 'withdrawal_days' => 14, 'return_cost' => 'customer',
            ...Seller::stored(),
            ...Seller::current(),
        ];
    }

    /**
     * @param  array<string, mixed>  $settings  all of them, once checked
     */
    public static function save(array $settings): void
    {
        Setting::write(Seller::SETTING, $settings);
    }

    /**
     * As save(), for a form that a person opened.
     *
     * @param  string  $seen  RevisionConflict::seen() of what the form showed
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException when somebody else saved in the meantime
     */
    public static function change(string $seen, array $values): void
    {
        DB::transaction(function () use ($seen, $values): void {
            Seller::lock();
            RevisionConflict::refuseUnlessSeen($seen, self::current());
            self::save([...self::current(), ...$values]);
        });
    }

    /**
     * Where the shop may send its articles: its own country, and the whole European Union when it is there. Nothing is sold outside.
     *
     * @return list<string>
     */
    public static function countries(): array
    {
        $home = self::current()['country'];

        return match (true) {
            $home === null => [],
            in_array($home, Vat::EU, true) => Vat::EU,
            default => [$home],
        };
    }

    public static function knowsSeller(): bool
    {
        return Seller::knows();
    }

    /**
     * What a buyer accepts, as Markdown, for the copy that an order keeps: the conditions, the withdrawal and the guarantee as they are now.
     */
    public static function terms(string $language): string
    {
        return Seller::terms($language, ['terms_page', 'withdrawal_page', 'guarantee_page']);
    }

    public static function hasPages(): bool
    {
        return Seller::hasPages(self::NEEDED);
    }

    /**
     * The pages that visitors can read, each in their language when there is such a version, or else in that of the site.
     *
     * @return array<string, Page> by the names of PAGES
     */
    public static function pages(string $language): array
    {
        return Seller::pages($language);
    }
}
