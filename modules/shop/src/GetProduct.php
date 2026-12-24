<?php

namespace Narvi\Shop;

use App\Mcp\Tools\NarviTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Core\Blocks\Violation;

#[Name('shop_get_product')]
#[Description('Read one product with everything it holds, by its id or by the sku of one of its variants. The texts are in the language of the site, and "translations" holds the others by language. "title_by_ai" and "description_by_ai" say who wrote them, which some channels ask for. Prices are whole numbers of the smallest unit of "currency", with VAT, and "vat_rate" is in hundredths of a percent: 2200 is 22%. "earlier_price" is the lowest price of the days before a reduction, the only one it may be announced from, and null when none may be. "waiting_price" is a change that an agent asked for and that a person has not confirmed. "picture_problems" says which pictures a sales channel may refuse and why: tell the user, because only a person uploads one. "missing" says by field what stops a draft from being published: ask the user for it, and never make it up.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetProduct extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The id from shop_list_products. Send this or "sku".'),
            'sku' => $schema->string()->max(50)->description('The code of one of its variants.'),
        ];
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [
            'id' => ['nullable', 'integer:strict', 'required_without:sku', 'prohibits:sku'],
            'sku' => ['nullable', 'string', 'max:50', self::NO_NUL],
        ])) !== []) {
            return $this->refuse($violations);
        }

        $id = $request->get('id');
        $product = Product::query()
            ->when($id !== null, fn (Builder $query) => $query->where('id', $id), fn (Builder $query) => $query->whereRelation('variants', 'sku', $request->get('sku')))
            ->first();

        return $product === null
            ? $this->refuse([self::unknown($id === null ? 'sku' : 'id', $id ?? $request->get('sku'))])
            : Response::structured(['product' => self::row($product)]);
    }

    public static function unknown(string $argument, mixed $value): Violation
    {
        return new Violation('arguments', "/$argument", 'exists', "No product has this $argument. Call shop_list_products to see them.", $value);
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(Product $product): array
    {
        return [...$product->shown(), 'missing' => (object) $product->missing()];
    }
}
