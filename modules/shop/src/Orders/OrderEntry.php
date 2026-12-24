<?php

namespace Narvi\Shop\Orders;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One line of the history of an order. It holds amounts and codes, and never a name or an address.
 *
 * @property int $id
 * @property int $order_id
 * @property Carbon $at
 * @property string $what
 * @property int|null $user_id who did it in the panel
 * @property array<string, mixed> $data
 */
#[Table('shop_order_history')]
#[Fillable(['at', 'what', 'user_id', 'data'])]
class OrderEntry extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['at' => 'datetime', 'data' => 'array'];
    }
}
