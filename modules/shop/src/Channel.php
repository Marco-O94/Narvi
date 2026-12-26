<?php

namespace Narvi\Shop;

use App\Site;
use Narvi\Core\Modules\IntegrationAdapter;
use Narvi\Core\Modules\IntegrationGroup;

/**
 * A sales channel that reads the products from a file: the small map from the names of the catalogue to its own. Feed makes the file and checks
 * the products. For a new channel write a class and add it to ALL.
 *
 * @phpstan-type Item array{sku: string, group: string|null, group_title: string, title: string, title_by_ai: bool, description: string, description_by_ai: bool, link: string, picture: string, pictures: list<string>, availability: 'in_stock'|'out_of_stock'|'preorder'|'backorder', available_on: string|null, price: string, sale_price: string|null, sale_from: string|null, sale_until: string|null, brand: string, gtin: string, mpn: string, condition: string, category: string, google_category: string, details: array<string, string>, options: array<string, string>, measure: string, base_measure: string}
 */
abstract class Channel implements IntegrationAdapter
{
    /** @var array<string, class-string<self>> by the name that is in the address of the file and in the tools */
    public const array ALL = ['google' => GoogleChannel::class, 'meta' => MetaChannel::class, 'chatgpt' => ChatGptChannel::class, 'tiktok' => TikTokChannel::class];

    public const string EXTENSION = 'csv';

    public const string CONTENT_TYPE = 'text/csv; charset=UTF-8';

    public const string SEPARATOR = ',';

    /** The kinds of picture that it takes. */
    public const array PICTURES = ['image/jpeg', 'image/png'];

    /** The characters of a title that it takes, or null when it does not say. */
    public const ?int TITLE = 150;

    /** Whether it has a field for an option of any kind, and not only for those of Product::KINDS. */
    public const bool ANY_OPTION = false;

    /** Whether it refuses a product without a brand, and does not only ask for one. */
    public const bool NEEDS_BRAND = false;

    /**
     * One line of the file: the same columns for every variant, with an empty text for what is not there.
     *
     * @param  Item  $item
     * @param  array<string, mixed>  $settings
     * @return array<string, string>
     */
    abstract public function row(array $item, array $settings): array;

    public function description(): string
    {
        return __('A file with the products that you choose, made again every hour.');
    }

    public function group(): IntegrationGroup
    {
        return IntegrationGroup::ProductFeeds;
    }

    public function visitorData(): ?string
    {
        return null;
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'properties' => [
            'language' => ['type' => 'string', 'enum' => Site::current()->allLanguages(), 'description' => __('The language of the texts and of the pages that the products lead to. Without one, that of the site. The address of the file, and which products are in it, are under Sales channels.')],
        ]];
    }

    public function secrets(): array
    {
        return [];
    }

    /**
     * What a person should know before they give the channel the address of the file.
     *
     * @return list<string>
     */
    public function notes(): array
    {
        return Shop::sells() ? [] : [__('Visitors cannot buy on this site yet. The file does not say that they can: each product leads to its page, with the true price and stock. Ask :channel whether it takes such a shop before you give it the address.', ['channel' => $this->title()])];
    }

    /**
     * What this channel alone would not like about a variant, by field.
     *
     * @return array<string, string>
     */
    public function warnings(Variant $variant): array
    {
        return [];
    }

    /**
     * A line of the file, with the values as they are on the page: only the channel reads it, and it would show whatever is added to them.
     *
     * @param  array<string, string>  $row
     */
    public function line(array $row): string
    {
        return implode(static::SEPARATOR, array_map(fn (string $value): string => preg_match('/[",\s]/u', $value) === 1 ? self::quoted($value) : $value, $row))."\n";
    }

    protected static function quoted(string $value): string
    {
        return '"'.str_replace('"', '""', $value).'"';
    }

    /**
     * When a reduction begins and ends, as ISO 8601 with the offset from UTC.
     *
     * @param  Item  $item
     */
    protected static function period(array $item, string $offset = '+00:00'): string
    {
        return $item['sale_until'] === null ? '' : "{$item['sale_from']}$offset/{$item['sale_until']}$offset";
    }
}
