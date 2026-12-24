<?php

namespace Narvi\Shop;

use App\Mcp\Tools\NarviTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Narvi\Core\Blocks\Violation;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderStatus;

#[Name('shop_ship_order')]
#[Description('Mark a paid order as sent, or a pickup as handed over. The buyer gets a mail about it within a minute or two, which cannot be called back: do it only when the user said that this order left, and never because it was paid. "carrier" and "tracking" are what the user gave you: leave them out rather than make them up, and they hold no message to the buyer. Only an order with the status "paid" can be sent. Try it with "dry_run" first. A person can take the mark back in the panel.')]
#[IsDestructive(false)]
#[IsOpenWorld]
class ShipOrder extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required()->description('The id from shop_list_orders, which is not the number.'),
            'carrier' => $schema->string()->max(40)->description('The name of who brings it, such as "DHL" or "Poste Italiane": letters, digits, spaces and & \' + - only.'),
            'tracking' => $schema->string()->max(300)->description('The tracking code, with letters, digits and hyphens and without spaces, or the https address where the buyer can follow it.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    /**
     * Visitors of the site see nothing of it: only the buyer does.
     */
    protected function changesPublicSite(Request $request): bool
    {
        return false;
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [
            'id' => ['required', 'integer:strict'],
            // The mail to the buyer has them, so there is no room for the words of an agent.
            'carrier' => ['nullable', 'string', 'max:40', "regex:/^[\p{L}\p{N}][\p{L}\p{N} &'+-]*$/Du"],
            'tracking' => ['nullable', 'string', 'max:300', 'regex:~^([A-Za-z0-9-]{1,60}|https://[\x21-\x7E]+)$~D'],
            'dry_run' => ['boolean:strict'],
        ])) !== []) {
            return $this->refuse($violations);
        }

        $id = $request->get('id');

        if (Order::query()->whereKey($id)->doesntExist()) {
            return $this->refuse([GetOrder::unknown($id)]);
        }

        $dryRun = $request->get('dry_run', false);
        $order = Shop::attempt($dryRun, function () use ($request, $id): ?array {
            $order = Order::locked($id);

            if ($order->status !== OrderStatus::Paid) {
                return null;
            }

            $order->send($request->get('carrier'), $request->get('tracking'));

            return GetOrder::shown($order->refresh());
        });

        return $order === null
            ? $this->refuse([new Violation('arguments', '/id', 'state', 'Only an order with the status "paid" can be sent. Call shop_get_order to see how it stands.', $id)])
            : Response::structured(['ok' => true, 'dry_run' => $dryRun, 'order' => $order]);
    }
}
