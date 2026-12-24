<?php

namespace Narvi\Shop;

use App\Mcp\Administration;
use App\Mcp\Tools\NarviTool;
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

#[Name('shop_save_channel')]
#[Description('Ask for categories or products to go to a sales channel, "in", or not, "out". Nothing goes to a channel until it was chosen, and a product follows its category unless it has a choice of its own. **Nothing changes yet**: each choice with "waits": true waits until an administrator confirms it in the admin panel, under Sales channels. Tell the user. The channels refuse some kinds of goods, and one refused product can put the whole account at risk: read the policy of the channel first, give its address as "policy", and never say that a product is allowed when you did not read it there. shop_check_feeds shows what is chosen now. A new request for the same category or product takes the place of the one that waits.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SaveChannel extends NarviTool implements Administration
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'channel' => $schema->string()->required()->enum(array_keys(Channel::ALL)),
            'choices' => $schema->array()->required()->max(100)->items($schema->object([
                'category' => $schema->string()->max(255)->description('The "slug" of a category, or else send "product".'),
                'product' => $schema->integer()->description('The id of a product.'),
                'choice' => $schema->string()->required()->enum(['in', 'out', 'category'])->description('"category" is only for a product that shall follow its category again.'),
                'reason' => $schema->string()->required()->max(500)->description('Why, in one or two sentences for the administrator. It stays in the history.'),
                'policy' => $schema->string()->nullable()->max(2000)->description('The https address of the policy of the channel that you read.'),
            ])->withoutAdditionalProperties()),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    /**
     * All that it writes waits for a person, on every site.
     */
    protected function changesPublicSite(Request $request): bool
    {
        return false;
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [
            'channel' => ['required', 'string', 'in:'.implode(',', array_keys(Channel::ALL))],
            ...ChannelChoice::rules(),
            'dry_run' => ['boolean:strict'],
        ])) !== []) {
            return $this->refuse($violations);
        }

        $dryRun = $request->get('dry_run', false);

        return Response::structured([
            'ok' => true,
            'dry_run' => $dryRun,
            'choices' => Shop::attempt($dryRun, fn (): array => ChannelChoice::decide($request->get('channel'), $request->get('choices'), null)),
        ]);
    }
}
