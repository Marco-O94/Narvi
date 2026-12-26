<?php

namespace Narvi\Shop;

use Illuminate\Support\Str;

/**
 * @see https://support.google.com/merchants/answer/7052112 the columns
 * @see https://support.google.com/merchants/answer/17085214 the options, in one column
 * @see https://support.google.com/merchants/answer/14998273 the quotes: a tab-separated file, because it asks for no CSV
 */
final class GoogleChannel extends Channel
{
    public const string EXTENSION = 'tsv';

    public const string CONTENT_TYPE = 'text/tab-separated-values; charset=UTF-8';

    public const string SEPARATOR = "\t";

    public const array PICTURES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public const bool ANY_OPTION = true;

    /** Read once for a whole file. */
    private ?bool $sells = null;

    public function description(): string
    {
        return __('A file with your products, made every hour.');
    }

    public function title(): string
    {
        return 'Google Merchant Center';
    }

    public function notes(): array
    {
        return [
            ...Shop::sells() ? [] : [__('Visitors cannot buy on this site yet, and Google shows only what they can buy. So the file tells Google to keep these products out of Shopping ads and free listings, and you can already see in Merchant Center what it thinks of them.')],
            __('Google wants to know what shipping costs in most countries. The file does not say it: set it in Merchant Center.'),
        ];
    }

    public function warnings(Variant $variant): array
    {
        return in_array($variant->availability(), ['preorder', 'backorder'], true) && $variant->available_on > now()->addYear()->toDateString()
            ? ['available_on' => __('Google takes a day within one year from now.')]
            : [];
    }

    public function row(array $item, array $settings): array
    {
        return [
            'id' => $item['sku'],
            // Google wants to know which texts an AI wrote, and takes them only there.
            'title' => $item['title_by_ai'] ? '' : $item['title'],
            'structured_title' => $item['title_by_ai'] ? $item['title'] : '',
            'description' => $item['description_by_ai'] ? '' : $item['description'],
            'structured_description' => $item['description_by_ai'] ? $item['description'] : '',
            'link' => $item['link'],
            'image_link' => $item['picture'],
            'additional_image_link' => implode(',', array_slice($item['pictures'], 0, 10)),
            'availability' => $item['availability'],
            'availability_date' => $item['available_on'] === null ? '' : "{$item['available_on']}T00:00Z",
            'price' => $item['price'],
            'sale_price' => $item['sale_price'] ?? '',
            'sale_price_effective_date' => self::period($item, 'Z'),
            'unit_pricing_measure' => $item['measure'],
            'unit_pricing_base_measure' => $item['base_measure'],
            'brand' => $item['brand'],
            'gtin' => $item['gtin'],
            'mpn' => $item['mpn'],
            'item_group_id' => $item['group'] ?? '',
            // It has no field that says that an AI wrote it.
            'item_group_title' => $item['group'] === null || $item['title_by_ai'] ? '' : $item['group_title'],
            'variant_option' => $item['group'] === null ? '' : implode(',', array_map(fn (string $name, string $value): string => addcslashes($name, ',:\\').':'.addcslashes($value, ',:\\'), array_keys($item['options']), $item['options'])),
            'google_product_category' => $item['google_category'],
            'product_type' => $item['category'],
            ...$item['details'],
            // What makes a listing an offer to buy. It goes when Shop::sells() is true.
            'excluded_destination' => ($this->sells ??= Shop::sells()) ? '' : 'Shopping_ads,Free_listings',
            // Never empty, because Google takes no tab at the end of a line.
            'condition' => $item['condition'],
        ];
    }

    /**
     * One line for each product, with spaces in place of tabs and line breaks. The two parts of a structured text are between a colon, and the whole
     * of it has no quotes around.
     */
    public function line(array $row): string
    {
        $cells = [];

        foreach ($row as $name => $value) {
            $value = Str::squish($value);
            $cells[] = match (true) {
                // The first line has the name itself.
                $value === '' || $value === $name => $value,
                str_starts_with($name, 'structured_') => 'trained_algorithmic_media:'.self::quoted($value),
                default => str_contains($value, '"') ? self::quoted($value) : $value,
            };
        }

        return implode(self::SEPARATOR, $cells)."\n";
    }
}
