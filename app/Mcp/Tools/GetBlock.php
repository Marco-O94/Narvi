<?php

namespace App\Mcp\Tools;

use App\Models\BlockReview;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Violation;

#[Name('get_block')]
#[Description('Read one block in full: the JSON Schema of its props, the child types it accepts, its source ("shipped" with the code, or "installed" at runtime), and fixtures, which are examples of valid props and children. For a composite block, "tree" is what it expands to: read it to know what the block shows, and never copy it into a page. For a markup block, "markup" and "style" are its HTML and its CSS. "review" is there for a markup block and a block with code that were sent to the site: visitors see it only when it is "approved", which an administrator does in the admin panel at the "review_url". "waiting" has no answer yet, "refused" was turned down, and "warnings" says why visitors do not see it. A block with code also has its "code", its "fallback" and "checks", which run in the browser of an administrator who opens that address: "not_run", "passed", or "failed" with the "violations" to correct before you send it again. A block with "data" gets its content from the site at each view, from the "source" and in the shape of the "schema" it names: write only its props, which are the question, and never the "data" of a fixture. Send "types" to read all the blocks you need in one call.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetBlock extends NarviTool
{
    private const int MAX_TYPES = 30;

    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->description('A type from list_blocks, such as "core/heading". Send this or "types".'),
            'types' => $schema->array()->min(1)->max(self::MAX_TYPES)->items($schema->string())->description('Several types. The answer is then {"blocks": [...]}, in the same order.'),
        ];
    }

    public function run(Request $request, BlockRegistry $registry): ResponseFactory
    {
        $violations = $this->check($request, [
            'type' => array_key_exists('types', $request->all()) ? ['prohibited'] : ['required', 'string'],
            'types' => ['bail', 'array', 'list', 'between:1,'.self::MAX_TYPES],
        ], [
            'type.required' => 'Send "type", or "types" for several blocks.',
            'type.prohibited' => 'Send "type" or "types", not both.',
        ]);

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $types = $request->get('types');
        $wanted = $types ?? [$request->get('type')];

        foreach ($wanted as $index => $type) {
            if (! is_string($type) || ! isset($registry->blocks[$type])) {
                $violations[] = new Violation('arguments', $types === null ? '/type' : "/types/$index", 'reference', 'No block of this type is installed. Installed: '.implode(', ', array_keys($registry->blocks)).'.', $type);
            }
        }

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $reviews = BlockReview::query()->whereIn('type', $wanted)->get()->keyBy('type')->all();
        $blocks = array_map(fn (string $type): array => $this->definition($registry->blocks[$type], $reviews[$type] ?? null, $registry), $wanted);

        return Response::structured($types === null ? $blocks[0] : ['blocks' => $blocks]);
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(BlockDefinition $block, ?BlockReview $review, BlockRegistry $registry): array
    {
        return [
            'type' => $block->type,
            'version' => $block->version,
            'kind' => $block->kind,
            'source' => $block->source(),
            ...$block->review === null ? [] : ['review' => $block->review, 'review_url' => self::reviewUrl($block->type), 'warnings' => self::held($block->type, $registry)],
            ...$block->isSent() ? BlockReview::checksOf($block, $review) : [],
            'title' => $block->title,
            'description' => $block->description,
            'props' => $block->props,
            'children' => $block->children,
            ...$block->actions === [] ? [] : ['actions' => $block->actions],
            'fixtures' => $block->fixtures,
            ...$block->data === null ? [] : ['data' => $block->data],
            ...$block->tree === null ? [] : ['tree' => $block->tree],
            ...$block->fallback === null ? [] : ['fallback' => $block->fallback],
            ...(array) $block->written,
        ];
    }
}
