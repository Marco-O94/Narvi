<?php

namespace Narvi\Payments;

use App\Models\Page;
use App\Models\Setting;
use App\PublicPage;
use App\RevisionConflict;
use App\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Who sells, for every module that sells something: the name and the address, the legal pages, and how long the names of who bought are kept. Each module keeps its own
 * rules elsewhere.
 *
 * @phpstan-type Settings array{seller: array{name: string|null, address: string|null, email: string|null, phone: string|null, tax_number: string|null, register: string|null}, country: string|null, vat_note: string|null, terms_page: int|null, privacy_page: int|null, withdrawal_page: int|null, guarantee_page: int|null, keep_years: int}
 */
final class Seller
{
    /** Stored by id, so that a page can move. */
    public const array PAGES = ['terms_page', 'privacy_page', 'withdrawal_page', 'guarantee_page'];

    /** Kept from when only the shop sold something, which has more in the same setting. */
    public const string SETTING = 'shop.selling';

    /**
     * "vat_note" is a sentence for the mails. After "keep_years" a sale forgets who bought.
     *
     * @return Settings
     */
    public static function current(): array
    {
        $stored = self::stored();
        $default = ['country' => null, 'vat_note' => null, ...array_fill_keys(self::PAGES, null), 'keep_years' => 10];

        /** @var Settings */
        return [
            ...$default,
            ...array_intersect_key($stored, $default),
            'seller' => [...array_fill_keys(['name', 'address', 'email', 'phone', 'tax_number', 'register'], null), ...$stored['seller'] ?? []],
        ];
    }

    /**
     * All of the setting, also what only the shop knows.
     *
     * @return array<string, mixed>
     */
    public static function stored(): array
    {
        return json_decode((string) json_encode(Setting::read(self::SETTING)), true) ?? [];
    }

    /**
     * Save what a person typed in a form, and leave the rest as it is.
     *
     * @param  string  $seen  RevisionConflict::seen() of current(), as the form showed it
     * @param  array<string, mixed>  $values  some of current(), once checked
     *
     * @throws ValidationException when somebody else saved in the meantime, here or in the shop
     */
    public static function change(string $seen, array $values): void
    {
        DB::transaction(function () use ($seen, $values): void {
            self::lock();
            RevisionConflict::refuseUnlessSeen($seen, self::current());
            Setting::write(self::SETTING, [...self::stored(), ...$values]);
        });
    }

    /**
     * Let nobody else change the setting until the end of the transaction.
     */
    public static function lock(): void
    {
        // Without a row there is nothing to lock, and of two that save for the first time one would be lost.
        Setting::query()->insertOrIgnore(['key' => self::SETTING, 'value' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        Setting::query()->lockForUpdate()->find(self::SETTING);
    }

    /**
     * Whether a buyer can be told who sells.
     */
    public static function knows(): bool
    {
        ['seller' => $seller, 'country' => $country] = self::current();

        return $country !== null && $seller['name'] !== null && $seller['address'] !== null && $seller['email'] !== null;
    }

    /**
     * @param  list<value-of<self::PAGES>>  $needed
     */
    public static function hasPages(array $needed): bool
    {
        return array_diff($needed, array_keys(self::pages(Site::current()->language))) === [];
    }

    /**
     * What a buyer accepts, as Markdown, for the copy that a sale keeps: these pages as they are now.
     *
     * @param  list<value-of<self::PAGES>>  $names
     */
    public static function terms(string $language, array $names): string
    {
        $public = app(PublicPage::class);
        $pages = array_intersect_key(self::pages($language), array_flip($names));

        return implode("\n\n", array_map(fn (Page $page): string => trim((string) $public->markdown($page)->getContent()), $pages));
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
