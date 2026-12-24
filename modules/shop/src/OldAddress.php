<?php

namespace Narvi\Shop;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * A slug under which visitors know or knew a product, the present one included. It leads to the product, wherever that is now: see Product::at().
 *
 * @property int $product_id
 * @property string $language empty for that of the site
 * @property string $slug
 */
#[Table('shop_old_addresses')]
#[Fillable(['product_id', 'language', 'slug'])]
class OldAddress extends Model
{
    public const UPDATED_AT = null;
}
