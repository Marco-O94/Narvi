<?php

namespace Narvi\Shop;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A price that an agent wants for a variant and that a person has not confirmed. Any change of the price of the variant deletes it.
 *
 * @property int $variant_id
 * @property int $price
 * @property int|null $sale_price
 * @property Carbon|null $sale_from
 * @property Carbon|null $sale_until
 * @property Carbon|null $created_at
 */
#[Table('shop_waiting_prices', key: 'variant_id', incrementing: false)]
#[Fillable(['variant_id', 'price', 'sale_price', 'sale_from', 'sale_until'])]
class WaitingPrice extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sale_from' => 'datetime', 'sale_until' => 'datetime'];
    }

    /**
     * @return array<string, int|string|null>
     */
    public function asked(): array
    {
        return Price::shown($this->only(['price', 'sale_price', 'sale_from', 'sale_until']));
    }
}
