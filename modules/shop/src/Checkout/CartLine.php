<?php

namespace Narvi\Shop\Checkout;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $cart_id
 * @property int $variant_id
 * @property int $quantity from 1 to Cart::PIECES
 */
#[Table('shop_cart_lines')]
#[Fillable(['variant_id', 'quantity'])]
class CartLine extends Model
{
    public $timestamps = false;
}
