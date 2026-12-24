<?php

namespace Narvi\Shop;

use App\Models\Page;
use App\Models\Setting;
use App\PublicPage;
use App\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Narvi\Shop\Checkout\Vat;

/**
 * Who sells and by which rules: the setting "shop.selling". It is apart from Shop::settings(), so that saving one never loses the other.
 *
 * @phpstan-type Settings array{seller: array{name: string|null, address: string|null, email: string|null, phone: string|null, tax_number: string|null, register: string|null}, country: string|null, vat_mode: string, vat_note: string|null, orders_email: string|null, terms_page: int|null, privacy_page: int|null, withdrawal_page: int|null, guarantee_page: int|null, withdrawal_days: int, return_cost: string, keep_years: int}
 */
final class Selling
{
    /** Stored by id, so that a page can move. */
    public const array PAGES = ['terms_page', 'privacy_page', 'withdrawal_page', 'guarantee_page'];

    /** Without these nobody can buy. */
    private const array NEEDED = ['terms_page', 'privacy_page', 'withdrawal_page'];

    /** Those that both providers take with two decimals. */
    public const array CURRENCIES = ['EUR', 'CZK', 'DKK', 'PLN', 'SEK', 'GBP', 'CHF', 'NOK', 'USD'];

    private const string SETTING = 'shop.selling';

    /**
     * "vat_mode" is "destination" for the rates of the country of the buyer, or "home". "vat_note" is a sentence for the mails. "orders_email" gets those for
     * the shop, and null is the email of the seller. "return_cost" says who pays to send an article back, "customer" or "shop". After "keep_years" an order
     * forgets who bought it.
     *
     * @return Settings
     */
    public static function current(): array
    {
        $stored = json_decode((string) json_encode(Setting::read(self::SETTING)), true) ?? [];

        /** @var Settings */
        return [
            'country' => null, 'vat_mode' => 'destination', 'vat_note' => null, 'orders_email' => null, ...array_fill_keys(self::PAGES, null),
            'withdrawal_days' => 14, 'return_cost' => 'customer', 'keep_years' => 10,
            ...$stored,
            'seller' => [...array_fill_keys(['name', 'address', 'email', 'phone', 'tax_number', 'register'], null), ...$stored['seller'] ?? []],
        ];
    }

    /**
     * @param  array<string, mixed>  $settings  all of them, once checked
     */
    public static function save(array $settings): void
    {
        Setting::write(self::SETTING, $settings);
    }

    /**
     * As save(), for a form that a person opened.
     *
     * @param  string  $seen  Shop::seen() of what the form showed
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException when somebody else saved in the meantime
     */
    public static function change(string $seen, array $values): void
    {
        DB::transaction(function () use ($seen, $values): void {
            Setting::query()->lockForUpdate()->find(self::SETTING);
            Shop::refuseUnlessSeen($seen, self::current());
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
        ['seller' => $seller, 'country' => $country] = self::current();

        return $country !== null && $seller['name'] !== null && $seller['address'] !== null && $seller['email'] !== null;
    }

    /**
     * What a buyer accepts, as Markdown, for the copy that an order keeps: the conditions, the withdrawal and the guarantee as they are now.
     */
    public static function terms(string $language): string
    {
        $public = app(PublicPage::class);
        $pages = array_diff_key(self::pages($language), ['privacy_page' => 0]);

        return implode("\n\n", array_map(fn (Page $page): string => trim((string) $public->markdown($page)->getContent()), $pages));
    }

    public static function hasPages(): bool
    {
        return array_diff(self::NEEDED, array_keys(self::pages(Site::current()->language))) === [];
    }

    /**
     * The pages that visitors can read, each in their language when there is such a version, or else in that of the site.
     *
     * @return array<string, Page> by the names of PAGES
     */
    public static function pages(string $language): array
    {
        $ids = array_filter(array_intersect_key(self::current(), array_flip(self::PAGES)));
        $stored = $ids === [] ? collect() : Page::query()->whereKey($ids)->get()->keyBy('id');
        $versions = Page::versionsOf($stored->map(fn (Page $page): string => $page->group())->all(), Site::current());
        $pages = [];

        foreach ($ids as $name => $id) {
            $other = array_find($versions[$id] ?? [], fn (array $version): bool => $version['language'] === $language && $version['published']);
            $page = $other === null ? $stored->get($id) : Page::query()->find($other['id']);

            if ($page?->published_at !== null) {
                $pages[$name] = $page;
            }
        }

        return $pages;
    }
}
