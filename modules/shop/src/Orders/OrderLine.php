<?php

namespace Narvi\Shop\Orders;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * What was sold, as it was then: the product may change or disappear later.
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $variant_id
 * @property int|null $product_id
 * @property string $sku
 * @property string $title in the language of the order
 * @property list<array{name: string, value: string}> $options
 * @property string|null $picture an image of the library, which may be gone
 * @property int $quantity
 * @property int $unit_price with VAT
 * @property int|null $list_price before the reduction, null without one
 * @property int $total
 * @property int $discount its part of the discount of the order
 * @property int $paid total without the discount
 * @property int $vat_rate as it was charged
 * @property int $home_vat_rate that of the country of the shop
 * @property bool $withdrawal
 * @property string|null $available_on the day that was announced, when not all pieces were there
 * @property int $taken pieces that left the stock for it
 * @property int $restocked pieces of those that went back
 * @property int $refunded_quantity
 * @property int $refunded
 * @property int $position
 */
#[Table('shop_order_lines')]
#[Fillable(['variant_id', 'product_id', 'sku', 'title', 'options', 'picture', 'quantity', 'unit_price', 'list_price', 'total', 'discount', 'paid', 'vat_rate', 'home_vat_rate', 'withdrawal', 'available_on', 'taken', 'restocked', 'refunded_quantity', 'refunded', 'position'])]
class OrderLine extends Model
{
    public $timestamps = false;

    /** @var array<string, mixed> */
    protected $attributes = ['taken' => 0, 'restocked' => 0, 'refunded_quantity' => 0, 'refunded' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['options' => 'array', 'withdrawal' => 'boolean'];
    }
}
