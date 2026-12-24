<?php

namespace Narvi\Shop;

/**
 * @see https://developers.facebook.com/docs/commerce-platform/catalog/fields/ the columns
 * @see https://developers.facebook.com/documentation/ads-commerce/catalog/reference the file
 */
final class MetaChannel extends Channel
{
    public const ?int TITLE = 200;

    public function title(): string
    {
        return 'Meta';
    }

    public function warnings(Variant $variant): array
    {
        return in_array($variant->availability(), ['preorder', 'backorder'], true)
            ? ['available_on' => __('Meta takes orders in advance only from shops with an agreement for it, so it is told that the variant :sku is out of stock.', ['sku' => $variant->sku])]
            : [];
    }

    public function row(array $item, array $settings): array
    {
        return [
            'id' => $item['sku'],
            'title' => $item['title'],
            'description' => $item['description'],
            'availability' => $item['availability'] === 'in_stock' ? 'in stock' : 'out of stock',
            'condition' => $item['condition'],
            'price' => $item['price'],
            'link' => $item['link'],
            'image_link' => $item['picture'],
            'additional_image_link' => implode(',', $item['pictures']),
            'brand' => $item['brand'],
            'gtin' => $item['gtin'],
            'mpn' => $item['mpn'],
            'sale_price' => $item['sale_price'] ?? '',
            'sale_price_effective_date' => self::period($item),
            'item_group_id' => $item['group'] ?? '',
            'google_product_category' => $item['google_category'],
            'product_type' => $item['category'],
            ...$item['details'],
        ];
    }
}
