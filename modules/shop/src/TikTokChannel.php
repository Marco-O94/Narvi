<?php

namespace Narvi\Shop;

use Illuminate\Support\Arr;

/**
 * @see https://ads.tiktok.com/help/article/catalog-product-parameters the columns
 * @see https://ads.tiktok.com/help/article/create-manage-catalogs the file
 */
final class TikTokChannel extends Channel
{
    public const ?int TITLE = null;

    public const bool NEEDS_BRAND = true;

    public function title(): string
    {
        return 'TikTok';
    }

    public function row(array $item, array $settings): array
    {
        return [
            'sku_id' => $item['sku'],
            'title' => $item['title'],
            'description' => $item['description'],
            'availability' => ['in_stock' => 'in stock', 'out_of_stock' => 'out of stock', 'preorder' => 'preorder', 'backorder' => 'available for order'][$item['availability']],
            'condition' => $item['condition'],
            'price' => $item['price'],
            'link' => $item['link'],
            'image_link' => $item['picture'],
            'additional_image_link' => implode(',', array_slice($item['pictures'], 0, 10)),
            'brand' => $item['brand'],
            'gtin' => $item['gtin'],
            'mpn' => $item['mpn'],
            'sale_price' => $item['sale_price'] ?? '',
            'sale_price_effective_date' => self::period($item),
            'item_group_id' => $item['group'] ?? '',
            'google_product_category' => $item['google_category'],
            'product_type' => $item['category'],
            // Its values for the age are sentences that it does not document as such.
            ...Arr::except($item['details'], 'age_group'),
        ];
    }
}
