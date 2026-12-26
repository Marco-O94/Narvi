<?php

namespace Narvi\Shop;

use App\Site;

/**
 * @see https://developers.openai.com/commerce/specs/file-upload/products the columns
 * @see https://developers.openai.com/ads/product-feeds the file for ads
 */
final class ChatGptChannel extends Channel
{
    public const bool NEEDS_BRAND = true;

    public const bool ANY_OPTION = true;

    /** Read once for the whole file. */
    private ?string $seller = null;

    public function title(): string
    {
        return 'ChatGPT Ads';
    }

    public function schema(): array
    {
        $schema = parent::schema();
        $schema['required'] = ['countries'];
        $schema['properties']['countries'] = [
            'type' => 'string',
            'pattern' => '^[A-Z]{2}(,[A-Z]{2})*$',
            'maxLength' => 200,
            'description' => __('The countries where the products are offered, in two capital letters and separated by commas, such as "US" or "US,CA". The specification of OpenAI names US, CA and MX: ask OpenAI before you write another one.'),
        ];

        return $schema;
    }

    public function row(array $item, array $settings): array
    {
        return [
            'item_id' => $item['sku'],
            'title' => $item['title'],
            'description' => $item['description'],
            'url' => $item['link'],
            'brand' => $item['brand'],
            'image_url' => $item['picture'],
            'additional_image_urls' => implode(',', $item['pictures']),
            'price' => $item['price'],
            'sale_price' => $item['sale_price'] ?? '',
            'availability' => $item['availability'] === 'preorder' ? 'pre_order' : $item['availability'],
            'seller_name' => $this->seller ??= Site::current()->name,
            'seller_url' => Site::url('/'),
            'target_countries' => $settings['countries'] ?? '',
            'group_id' => $item['group'] ?? '',
            'listing_has_variations' => $item['group'] === null ? '' : 'true',
            'variant_dict' => $item['group'] === null ? '' : (string) json_encode($item['options'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT),
            'gtin' => $item['gtin'],
            'mpn' => $item['mpn'],
            'condition' => $item['condition'],
            'product_category' => $item['category'],
            ...$item['details'],
            'is_ads_eligible' => 'true',
            // Buying inside ChatGPT is another agreement with OpenAI, also for a shop with a checkout of its own.
            'is_eligible_checkout' => 'false',
        ];
    }
}
