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
use Narvi\Shop\Orders\Order;

#[Name('shop_list_orders')]
#[Description('List the orders of the shop, the newest first: id, number, status, day, country, total, what was given back and the "problem" that a person must look at. A "status" of "paid" is an order to send. Amounts are whole numbers of the smallest unit of "currency", with VAT. Nothing here says who bought: that is only in the panel. Answers with one page of the list: call again with "next_page" as "page" until it is null.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListOrders extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'state' => $schema->string()->enum(OrdersController::STATES)->description('"send" for those paid and not sent yet, "sent", "problem", "all" without the tests, which is the default, or "test".'),
            ...$this->pagingSchema($schema),
        ];
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, ['state' => ['nullable', 'in:'.implode(',', OrdersController::STATES)], ...self::PAGING])) !== []) {
            return $this->refuse($violations);
        }

        return Response::structured([
            ...$this->paginate($request, OrdersController::in(Order::query(), $request->get('state') ?? 'all')->orderByDesc('id'), 'orders', OrdersController::row(...)),
            'personal_data' => 'left out',
        ]);
    }
}
