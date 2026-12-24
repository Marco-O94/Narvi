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

#[Name('shop_check_feeds')]
#[Description('Check the products against what the sales channels ask for, before the channels do. For each channel: whether it is connected, how many products were chosen, are "sent" or are "left_out", and when its file was made. "problems" has a product for each channel that would refuse it or show it badly: "field" and "message" say what to change. An "error" keeps the product out of the file, and a "warning" does not. With "product" it checks that one for every channel, also a draft or one that was not chosen. "categories" says what was chosen for each, null for nobody chose yet, which is out. When a fact is missing, such as a brand or a GTIN, ask the user: never make one up to pass the check. Answers with one page of the problems: call again with "next_page" as "page" until it is null.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class CheckFeeds extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'channel' => $schema->string()->enum(array_keys(Channel::ALL))->description('Only this one.'),
            'product' => $schema->integer()->description('Only the product with this id.'),
            ...$this->pagingSchema($schema),
        ];
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [
            'channel' => ['nullable', 'string', 'in:'.implode(',', array_keys(Channel::ALL))],
            'product' => ['nullable', 'integer:strict'],
            ...self::PAGING,
        ])) !== []) {
            return $this->refuse($violations);
        }

        $id = $request->get('product');
        $product = $id === null ? null : Product::query()->with(['variants', 'translations', 'category'])->firstWhere('id', $id);

        if ($id !== null && $product === null) {
            return $this->refuse([GetProduct::unknown('product', $id)]);
        }

        [$page, $size] = [$request->get('page') ?? 1, $request->get('per_page') ?? 50];
        $channels = [];
        $problems = [];
        $total = 0;
        $choices = [];

        foreach ($request->get('channel') === null ? array_keys(Channel::ALL) : [$request->get('channel')] as $name) {
            $feed = Feed::query()->firstWhere('channel', $name) ?? new Feed(['channel' => $name]);
            $connection = $feed->connection();
            $choices[$name] = ChannelChoice::current($name);
            $counts = ['chosen' => 0, 'sent' => 0, 'left_out' => 0];
            $add = function (Product $product, bool $isSent, array $found) use (&$problems, &$total, $name, $page, $size): void {
                // Only those of the page that was asked for are kept.
                if ($found !== [] && intdiv($total++, $size) === $page - 1) {
                    $problems[] = ['channel' => $name, 'product' => $product->only(['id', 'code', 'title']), 'sent' => $isSent, 'problems' => $found];
                }
            };

            foreach ($product === null ? $feed->products() : [] as ['product' => $one, 'problems' => $found, 'sent' => $isSent]) {
                $counts['chosen']++;
                $counts[$isSent ? 'sent' : 'left_out']++;
                $add($one, $isSent, $found);
            }

            if ($product !== null) {
                $found = $feed->problems($product);
                $isChosen = ($choices[$name]['product'][$product->id] ?? $choices[$name]['category'][$product->category_id] ?? 'out') === 'in';
                $isSent = $isChosen && ! in_array('error', array_column($found, 'severity'), true);
                $counts = ['chosen' => (int) $isChosen, 'sent' => (int) $isSent, 'left_out' => (int) ($isChosen && ! $isSent)];
                $add($product, $isSent, $found);
            }

            $channels[] = [
                'name' => $name,
                'title' => $feed->map()->title(),
                'connected' => $connection !== null,
                ...$counts,
                'file_made_at' => $feed->made_at?->toIso8601String(),
                'file_variants' => $feed->rows,
                // A much smaller file, which a person has to agree to.
                'waiting_variants' => $feed->held_rows,
                'waiting_choices' => ChannelChoice::query()->where(['channel' => $name, 'waits' => true])->count(),
                'notes' => $feed->map()->notes(),
            ];
        }

        return Response::structured([
            'can_buy_on_site' => Shop::sells(),
            'channels' => $channels,
            'problems' => $problems,
            'total' => $total,
            'page' => $page,
            'next_page' => $page * $size < $total ? $page + 1 : null,
            'categories' => Category::query()->orderBy('name')->orderBy('id')->get()->map(fn (Category $category): array => [
                ...$category->only(['slug', 'name']),
                'channels' => array_map(fn (array $chosen): ?string => $chosen['category'][$category->id] ?? null, $choices),
            ])->all(),
        ]);
    }
}
