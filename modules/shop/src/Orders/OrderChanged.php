<?php

namespace Narvi\Shop\Orders;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something happened to an order. It is sent inside the transaction that changes it, so a listener only writes to the database: what it writes is then
 * there exactly when the change is.
 */
final readonly class OrderChanged
{
    use Dispatchable;

    /**
     * @param  string  $what  as in the history of the order: "placed", "processing", "paid", "shipped", "cancelled", "expired" or "problem", and what later parts add
     * @param  array<string, mixed>  $data  amounts and codes, never a name or an address
     */
    public function __construct(public Order $order, public string $what, public array $data = []) {}
}
