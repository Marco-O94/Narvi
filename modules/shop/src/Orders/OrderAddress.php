<?php

namespace Narvi\Shop\Orders;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Personal data, so it is encrypted.
 *
 * @property int $order_id
 * @property string $kind "shipping" or "billing"
 * @property array{name: string, company: string|null, line1: string, line2: string|null, postcode: string, city: string, region: string|null, country: string} $data
 */
#[Table('shop_order_addresses')]
#[Fillable(['kind', 'data'])]
class OrderAddress extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['data' => 'encrypted:array'];
    }
}
