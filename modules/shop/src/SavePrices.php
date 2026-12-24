<?php

namespace Narvi\Shop;

use App\Mcp\Administration;
use App\Mcp\Tools\NarviTool;
use App\Site;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('shop_save_prices')]
#[Description('Change the prices of up to 200 variants, all or none, and answer with the old and the new price of each. Prices are whole numbers of the smallest unit of the currency, with VAT: 12900 is 129.00 EUR. Send only prices that the user gave you: never make one up, round one, or copy that of another shop. For a reduction send "sale_price", with the price staying as it is. A reduction is announced from "earlier_price", the lowest price of the days before it, which the shop works out: a sale price that is not below it is refused. A price with "waits": true did not change: a person confirms it in the admin panel, under Products. The first price of a variant always waits when the shop has a limit, and so does one further than the limit from the last price of a person. Tell the user.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SavePrices extends NarviTool implements Administration
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'currency' => $schema->string()->required()->description('That of shop_list_products, such as "EUR". Another one is refused: the shop converts nothing.'),
            'prices' => $schema->array()->required()->max(200)->items($schema->object([
                'sku' => $schema->string()->required()->max(50)->description('The variant.'),
                'revision' => $schema->integer()->required()->description('The revision of its product, from shop_get_product or shop_list_products: the same for all the variants of one product. The rule "conflict" means that the product changed since: read it again.'),
                'price' => $schema->integer()->min(1)->max(999_999_999)->description('The price without a reduction. Left out, it stays.'),
                'sale_price' => $schema->integer()->nullable()->min(1)->max(999_999_999)->description('The price during the reduction. null ends it. Left out, it stays.'),
                'sale_from' => $schema->string()->nullable()->format('date-time')->description('When it begins, with the offset from UTC, such as "2027-01-02T00:00:00+01:00". Left out, now.'),
                'sale_until' => $schema->string()->nullable()->format('date-time')->description('The first moment without it, in the same form. Left out or null, it goes on until somebody ends it.'),
            ])->withoutAdditionalProperties()),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    /**
     * Where a person publishes, the price of a public product waits for one: see Price::change().
     */
    protected function changesPublicSite(Request $request): bool
    {
        return false;
    }

    public function run(Request $request): ResponseFactory
    {
        $currency = Shop::settings()['currency'];

        if (($violations = $this->check($request, [
            'currency' => ['required', "in:$currency"],
            ...Price::rules(),
            'dry_run' => ['boolean:strict'],
        ], ['currency.in' => "The prices of this shop are in $currency."])) !== []) {
            return $this->refuse($violations);
        }

        $dryRun = $request->get('dry_run', false);

        return Response::structured([
            'ok' => true,
            'dry_run' => $dryRun,
            'prices' => Shop::attempt($dryRun, fn (): array => Price::change($request->get('prices'), byAgent: true, personPublishes: Site::current()->person_publishes)),
        ]);
    }
}
