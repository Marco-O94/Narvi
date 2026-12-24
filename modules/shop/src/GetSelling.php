<?php

namespace Narvi\Shop;

use App\Mcp\Tools\NarviTool;
use App\Models\Integration;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Shop\Checkout\Discount;
use Narvi\Shop\Checkout\Way;
use Narvi\Shop\Checkout\Zone;
use Narvi\Shop\Payments\Providers;

#[Name('shop_get_selling')]
#[Description('Read whether visitors can buy, and by which rules. "missing" says what still stops them: "seller", "pages" (conditions, privacy, withdrawal), "delivery", "vat" (no rate for a country of delivery), "currency", "payment" (no real keys), "mail" (no mail server) or "scheduler" (cron does not run). "advice" is worth doing but stops nobody. Then the zones and the ways of delivery, the pickups, the VAT rates of other countries in hundredths of a percent, the discount codes with their uses, and each connected payment service as "live" or "test". Nothing of this can be changed by a tool: an administrator does it in the panel. Never propose a rate, a price of delivery or a discount as if it were a fact.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetSelling extends NarviTool
{
    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [])) !== []) {
            return $this->refuse($violations);
        }

        $providers = app(Providers::class);
        $way = fn (Way $way): array => $way->only(['names', 'price', 'free_from', 'days_min', 'days_max', 'place', 'is_active']);

        return Response::structured([
            'sells' => Shop::sells(),
            'missing' => Shop::missing(),
            'advice' => Shop::advice(),
            'currency' => Shop::settings()['currency'],
            'rules' => Arr::only(Selling::current(), ['country', 'vat_mode', 'withdrawal_days', 'return_cost']),
            'zones' => Zone::query()->with('ways')->orderBy('id')->get()->map(fn (Zone $zone): array => [...$zone->only(['name', 'countries']), 'ways' => $zone->ways->map($way)->all()])->all(),
            'pickups' => Way::query()->where('kind', 'pickup')->orderBy('id')->get()->map($way)->all(),
            'vat_rates' => DB::table('shop_vat_rates')->orderBy('country')->orderBy('home_rate')->get(['country', 'home_rate', 'rate'])->all(),
            // shortcut: the newest 100, page them when a shop has more
            'discount_codes' => Discount::query()->orderByDesc('id')->limit(100)->get()->map(fn (Discount $discount): array => [
                ...$discount->only(['code', 'kind', 'value', 'minimum', 'max_uses', 'max_uses_each', 'is_active']),
                'starts_at' => $discount->starts_at?->toIso8601String(), 'ends_at' => $discount->ends_at?->toIso8601String(), 'uses' => $discount->uses()->count(),
            ])->all(),
            'payments' => (object) array_map(fn (Integration $connection): string => $providers->of(str_replace('shop/', '', $connection->name))?->isTest($connection) === false ? 'live' : 'test', $providers->connected()),
        ]);
    }
}
