<?php

namespace Narvi\Shop;

use App\Mcp\Tools\NarviTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Core\Blocks\Violation;

#[Name('shop_save_product')]
#[Description('Add a product to the shop, or change one. Only the arguments you send change. A product is what a visitor looks at, and a variant is what they buy: a product without choices has one variant. Everything here is a fact about something that is sold, and goes to visitors, to search engines and to sales channels: never make up a code, a GTIN, an MPN, a brand, a material, a measure, a stock number, a VAT rate, a manufacturer, a warning or a certification, and never take one from a product that looks the same. Write what the user told you or gave you, leave out what you do not know, and ask. Prices are not here: shop_save_prices changes them. A new product is a draft. "status" "published" makes it public, only when the user wants it: "missing" of shop_get_product says what it still needs. A new variant of a public product stays hidden until an administrator gives it a price. A product follows its category to the sales channels, but only a person sends one there or takes one out: when this call would, "waiting_channels" names the channels where nothing changes until an administrator confirms it in the admin panel, under Sales channels. Tell the user.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SaveProduct extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        $text = fn (int $max, string $description) => $schema->string()->nullable()->max($max)->description($description);

        return [
            'id' => $schema->integer()->description('The product to change. Leave it out to add one.'),
            'revision' => $this->revisionSchema($schema, 'shop_get_product', 'Required with id, refused without it. '),
            'title' => $schema->string()->max(150)->description('What it is, such as "Wool coat", without its size or colour, prices, capitals for emphasis or "free shipping". Required for a new product.'),
            'description' => $text(5000, 'What a buyer needs to know, as plain text with line breaks: no HTML and no Markdown. Only facts that the user gave you.'),
            'written_by' => $schema->string()->enum(['ai', 'person'])->default('ai')->description('Who wrote the titles and the descriptions in this call. "person" only when the user gave you the exact text: sales channels must be told which texts are of an AI.'),
            'slug' => $text(150, 'The end of its address, "/products/<slug>". Left out, it is made from the title of a new product. After a change the old address of a public product leads to the new one.'),
            'code' => $text(50, 'The code that groups its variants in the sales channels. Left out, it is made from the slug. It can never be changed.'),
            'brand' => $text(70, 'The brand on the product.'),
            'condition' => $schema->string()->enum(Product::CONDITIONS)->description('A new product is "new" without it.'),
            'category' => $schema->string()->nullable()->description('The "slug" of one of the "categories" of shop_list_products.'),
            'options' => $schema->array()->max(4)->description('What a visitor chooses, such as the size. An empty list for a product with one variant.')->items($schema->object([
                'name' => $schema->string()->required()->max(50)->description('In the language of the site, such as "Size".'),
                'kind' => $schema->string()->nullable()->enum(Product::KINDS)->description('What it is for the sales channels. Leave it out for anything else.'),
            ])->withoutAdditionalProperties()),
            'details' => $schema->object([
                ...array_map(fn (?array $values) => $values === null ? $schema->string()->nullable()->max(100) : $schema->string()->nullable()->enum($values), Product::DETAILS),
            ])->withoutAdditionalProperties()->description('What holds for every variant, such as the material, when it is not one of the options. It is replaced as a whole. Channels ask for colour, size, gender and age group of clothes.'),
            'pictures' => $schema->array()->max(20)->description('The pictures, the main one first, as a whole list. Only pictures of this product.')->items($schema->object([
                'src' => $schema->string()->required()->description('The src of an image from list_media.'),
                'alt' => $schema->string()->nullable()->max(1000)->description('What it shows.'),
            ])->withoutAdditionalProperties()),
            'vat_rate' => $schema->integer()->nullable()->min(0)->max(10000)->description('In hundredths of a percent, 2200 for 22%, as the user said.'),
            'manufacturer' => $text(1000, 'Name, postal address and email or website of the manufacturer, which the European rules on product safety ask for.'),
            'responsible_person' => $text(1000, 'The same for who answers for it in the European Union, when the manufacturer is elsewhere.'),
            'warnings' => $text(5000, 'The safety warnings, word for word as they are on the product.'),
            'withdrawal' => $schema->boolean()->description('Whether a buyer can send it back within 14 days, true for a new product. false only when the user says so: the law lists the few goods without this right, such as made to measure ones.'),
            'translations' => $schema->object()->description('The texts in the other languages of the site, by language: {"en": {"title", "description", "slug", "warnings", "words"}}. What you leave out stays, and null for a language takes it away. "words" gives the names and the values of the options and of the details in that language, such as {"Taglia": "Size"}, and is replaced as a whole. Translate only what the product says.'),
            'variants' => $schema->array()->max(200)->description('The variants to add or change, by sku. Those you leave out stay as they are.')->items($schema->object([
                'sku' => $schema->string()->required()->max(50)->description('The code that the shop gave it. It identifies the variant for good: it never changes, and is never used for another one. Ask the user for it.'),
                'options' => $schema->array()->max(4)->items($schema->string()->max(100))->description('One value for each of the options of the product, in the same order.'),
                'gtin' => $text(14, 'The number under the barcode, EAN or UPC, as the manufacturer gives it.'),
                'mpn' => $text(70, 'The part number of the manufacturer.'),
                'picture' => $schema->string()->nullable()->description('The src of a picture of this variant, when it looks different.'),
                'stock' => $schema->integer()->min(0)->max(1_000_000)->description('How many there are, as the user said. Left out, it stays, and is 0 for a new variant. Orders lower it: never send a number that you read before.'),
                'when_sold_out' => $schema->string()->enum(Variant::WHEN_SOLD_OUT)->description('What happens at a stock of 0: "stop", or orders for "available_on" as a "preorder" or a "backorder".'),
                'available_on' => $schema->string()->nullable()->format('date')->description('The day on which a preorder or a backorder is sent, such as "2027-03-01".'),
                'measure' => $schema->integer()->nullable()->min(1)->description('How much is in it, in "measure_unit": 750 with "ml". The price per unit is worked out from it.'),
                'measure_unit' => $schema->string()->nullable()->enum(array_keys(Variant::UNITS))->description('The unit of "measure".'),
            ])->withoutAdditionalProperties()),
            'remove_variants' => $schema->array()->max(200)->items($schema->string())->description('The sku of each variant that the user wants taken away. For one that is only sold out, set its stock to 0 instead: sales channels take a long time to show a product again after it was gone.'),
            'status' => $schema->string()->enum(['draft', 'published'])->description('Left out, it stays as it is.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    protected function changesPublicSite(Request $request): bool
    {
        return $request->get('status') === 'published' || self::isPublic(Product::query(), $request->get('id'));
    }

    public function run(Request $request): ResponseFactory
    {
        $id = $request->get('id');
        $product = is_int($id) ? Product::query()->firstWhere('id', $id) : new Product;

        if ($product === null) {
            return $this->refuse([GetProduct::unknown('id', $id)]);
        }

        $rules = Product::rules($id === null);
        $this->trim($request, ['title', 'description', 'brand', 'manufacturer', 'responsible_person', 'warnings']);
        $violations = $this->check($request, [
            'id' => ['nullable', 'integer:strict'],
            'revision' => $id === null ? ['prohibited'] : ['required', 'integer:strict'],
            ...$rules,
            'written_by' => ['in:ai,person'],
            'remove_variants' => [$id === null ? 'prohibited' : 'nullable', 'array', 'list', 'max:200'],
            'remove_variants.*' => ['string'],
            'status' => ['in:draft,published'],
            'dry_run' => ['boolean:strict'],
        ], Product::messages());

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $dryRun = $request->get('dry_run', false);
        $values = Arr::only($request->all(), [...array_keys($rules), 'status']);
        $removed = $request->get('remove_variants') ?? [];

        if ($id !== null && (isset($values['variants']) || $removed !== [])) {
            // Without the stock, which an order may lower before it is written.
            $stored = $product->variants->keyBy('sku')->map(fn (Variant $variant): array => $variant->only(array_diff(Variant::FIELDS, ['stock'])))->all();

            if (($unknown = array_diff($removed, array_map(strval(...), array_keys($stored)))) !== []) {
                return $this->refuse([new Violation('arguments', '/remove_variants', 'exists', 'The product has no variant with these codes.', array_values($unknown))]);
            }

            foreach ($values['variants'] ?? [] as $variant) {
                $stored[$variant['sku']] = [...$stored[$variant['sku']] ?? [], ...$variant];
            }

            $values['variants'] = array_values(array_diff_key($stored, array_flip($removed)));

            if ($values['variants'] === []) {
                return $this->refuse([new Violation('arguments', '/remove_variants', 'argument', 'A product keeps at least one variant. To take the product off the site send "status": "draft".')]);
            }
        }

        $before = $product->published_at === null ? null : $product->category_id;
        [$row, $waiting] = Shop::attempt($dryRun, function () use ($product, $values, $request, $before): array {
            $product->write($values, $request->get('revision'), $request->get('written_by', 'ai') === 'ai');

            return [GetProduct::row($product), ChannelChoice::hold($product, $before)];
        });

        return Response::structured([
            'ok' => true,
            'dry_run' => $dryRun,
            'action' => $id === null ? 'create' : 'update',
            'revision' => $row['revision'],
            'product' => [...$row, ...$dryRun && $id === null ? ['id' => null] : []],
            'waiting_channels' => $waiting,
        ]);
    }
}
