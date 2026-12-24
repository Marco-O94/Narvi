<?php

namespace Narvi\Shop;

use App\Mcp\Tools\NarviTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Core\Blocks\Violation;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderEntry;
use Narvi\Shop\Orders\OrderLine;
use Narvi\Shop\Payments\Refund;

#[Name('shop_get_order')]
#[Description('Read one order: what was sold, the amounts with the VAT of each rate, how it is sent, what was given back and what happened to it. "withdrawal_waits" says that the buyer withdrew and that a person must act. Amounts are whole numbers of the smallest unit of "currency", with VAT, and "vat_rate" is in hundredths of a percent. The name, the email, the address, the phone and the message of the buyer are left out: a person finds them in the panel. No tool cancels an order or gives money back.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetOrder extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()->description('The id from shop_list_orders, which is not the number.')];
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, ['id' => ['required', 'integer:strict']])) !== []) {
            return $this->refuse($violations);
        }

        $order = Order::query()->firstWhere('id', $request->get('id'));

        return $order === null ? $this->refuse([self::unknown($request->get('id'))]) : Response::structured(['order' => self::shown($order), 'personal_data' => 'left out']);
    }

    public static function unknown(mixed $id): Violation
    {
        return new Violation('arguments', '/id', 'exists', 'No order has this id. Call shop_list_orders to see them.', $id);
    }

    /**
     * @return array<string, mixed>
     */
    public static function shown(Order $order): array
    {
        return [
            ...OrdersController::row($order),
            ...$order->only(['language', 'items_total', 'discount_total', 'discount_code', 'shipping_total', 'vat_total', 'vat', 'shipping', 'carrier', 'tracking']),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'shipped_at' => $order->shipped_at?->toIso8601String(),
            'lines' => $order->lines->map(fn (OrderLine $line): array => $line->only(['sku', 'title', 'options', 'quantity', 'unit_price', 'total', 'discount', 'paid', 'vat_rate', 'withdrawal', 'available_on']))->all(),
            'refunds' => $order->refunds->map(fn (Refund $refund): array => [...$refund->only(['amount', 'reason']), 'status' => $refund->status->value, 'created_at' => $refund->created_at?->toIso8601String()])->all(),
            'withdrawal_waits' => $order->withdrawals->contains('handled_at', null),
            'history' => $order->history->map(fn (OrderEntry $entry): array => ['at' => $entry->at->toIso8601String(), 'what' => $entry->what, 'data' => (object) $entry->data])->all(),
        ];
    }
}
