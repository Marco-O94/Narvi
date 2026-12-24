<?php

namespace Narvi\Shop\Customers;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Narvi\Shop\Orders\Order;

/**
 * Somebody said that they withdraw from the contract. It moves no money: a person looks at it and refunds.
 *
 * @property int $id
 * @property int|null $order_id null when no order has this number and this email
 * @property string $number as it was typed
 * @property string $name
 * @property string $email where the receipt went
 * @property list<array{line: int, quantity: int}>|null $lines of the order, when the form had them
 * @property string|null $articles in their words, when it had not
 * @property string $language
 * @property Carbon $sent_at
 * @property Carbon|null $handled_at
 * @property int|null $handled_by
 * @property-read Order|null $order
 */
#[Table('shop_withdrawals')]
#[Unguarded]
class Withdrawal extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['number' => 'encrypted', 'name' => 'encrypted', 'email' => 'encrypted', 'articles' => 'encrypted', 'lines' => 'array', 'sent_at' => 'datetime', 'handled_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * What it is about, a line each.
     *
     * @return list<string>
     */
    public function what(): array
    {
        $titles = $this->lines === null ? collect() : $this->order?->lines->keyBy('id');

        return $this->lines === null
            ? array_filter([$this->articles])
            : array_map(fn (array $line): string => "{$line['quantity']} × ".($titles?->get($line['line'])->title ?? $line['line']), $this->lines);
    }
}
