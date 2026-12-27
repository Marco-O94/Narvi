<?php

namespace App\Mcp\Tools;

use App\Mcp\Administration;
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
use Narvi\Core\Blocks\BlockLoader;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Blocks\Verifier;
use Narvi\Core\Blocks\Violation;

#[Name('submit_block')]
#[Description('Send a block with code for an administrator to approve. It is a React component, for behaviour or a drawing over time that no block, composite or markup block has. It never runs because you sent it: it is held until an administrator, who reads its source and its preview in the admin panel, approves exactly this content. No tool approves it: give the user the "review_url". Until then, without JavaScript and after an error, visitors and search engines get its "fallback", a tree of other blocks in block.json: always give one that says the same without the behaviour and holds the blocks inside with {"$bind": "children"}, so that a page works before the approval. A page can use the block at once. It is refused unless "agents_send_code" of get_site is true. The same rules hold as for the blocks of Narvi: a component only shows its props, imports only what is on a closed list, and makes no request. The violations name the line and what to do. "source_checked" in the answer says whether this server could check the source: when it is false, the checks run in the browser of the administrator, and get_block then gives you what they found in "checks" and "violations". Correct it, and send all three files again. Sending the same type with any other content replaces the block and holds it again. The same content keeps its answer, also when that is refused.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SubmitBlock extends NarviTool implements Administration
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'block' => $schema->object()->required()
                ->description('The content of block.json: contract (1), type in the namespace "site" such as "site/counter", version (1), kind ("primitive"), title, description, props (JSON Schema, each text that people read with a "role"), children (the types that go inside, ["*"] or []), and "fallback": a tree of other blocks as that of a composite, {"type", "props", "children"}, where {"$bind": "name"} takes the value of the prop "name". Start it with a core/stack or a core/box, never with a core/section, and make it about as tall as the block, so that the page does not jump when the code arrives. Leave it out for a decoration. When this block takes blocks inside, put {"$bind": "children"} once among the "children" of the block of the fallback that should hold them, or {"$bind": "children", "slot": "name"} for a place of a markup block: without it visitors do not see those blocks before the approval. "actions" says what a press on another block can make it do. get_block of a block with "kind": "primitive", such as core/tabs, shows how one is described.'),
            'fixtures' => $schema->array()->required()->min(1)->max(50)->items($schema->object())
                ->description('The content of fixtures.json: examples of valid props, each {"name": "default", "props": {...}}, with "children" when it takes blocks inside. The administrator sees each of them, and each must render.'),
            'code' => $schema->string()->required()
                ->description('The content of index.tsx: one file in TypeScript with a default export, the component, which takes the props by name and "children". It exports nothing else but types, and names nothing "exports", "require" or "module". Style it with the classes of Tailwind and the colours of the theme, such as bg-primary and text-muted-foreground. It imports from "react", "lucide-react", "@/components/ui/button", "@/lib/utils" and the helpers of Narvi, such as Canvas from "@/blocks/canvas" for a drawing over time, useNow from "@/lib/use-now" for a clock, useMovement from "@/blocks/movement", useTarget from "@/blocks/actions", BlockText from "@/lib/block-text", BlockImage from "@/lib/block-image", BlockForm from "@/lib/block-form", safeUrl from "@/lib/safe-url" and own from "@/lib/own". No request, timer, storage, raw HTML, eval or dynamic import. "children" is an array when the page put more than one block inside: Array.isArray(children) ? children : [children]. useTarget takes one function, which gets a word of "actions", so a row that the buttons of another block turn has "actions": ["next", "previous"] and useTarget((what) => setFirst(what === \'next\' ? first + 1 : first - 1)), and a window has "actions": ["open", "close"] and useTarget((what) => setOpen(what === \'open\'), { isOpen: open }). A drawing: <Canvas className="h-64 text-highlight" draw={(pen, { width, height, time, color }) => { pen.set({ fillStyle: color }); pen.fillRect(0, 0, width * (1 - (time % 5) / 5), height); }} />. It gets the methods of the 2D context of a canvas, and "set" for its colours and widths. "time" is in seconds: draw something whole at the time 0, which is all that visitors who asked for less movement see, and put a core/motion-toggle in the page when it moves for more than five seconds.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    protected function changesPublicSite(Request $request): bool
    {
        $type = $request->get('block')->type ?? null;

        return is_string($type) && self::isShown($type);
    }

    public function run(Request $request, Installer $installer, BlockRegistry $registry): ResponseFactory
    {
        $violations = $this->check($request, [
            'block' => ['required'],
            'fixtures' => ['present'],
            'code' => ['required', 'string'],
            'dry_run' => ['boolean:strict'],
        ]);

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        if (! Site::current()->agents_send_code) {
            return $this->refuse([new Violation('arguments', '', 'not_allowed', 'This site does not take blocks with code from an agent, and nothing was written. Look first whether the blocks of list_blocks, a composite of them or, where "agents_send_markup" is true, a markup block can do it. When only code can, tell the user: an administrator allows it in the admin panel, under Site, Identity, with "Agents may send blocks with code". No tool changes that, so do not try again before the user says that it is on.')]);
        }

        $block = $request->get('block');
        $type = $block->type ?? null;
        $dryRun = $request->get('dry_run', false);

        if (! is_string($type)) {
            return $this->refuse([new Violation('arguments', '/block', 'argument', 'The block must be an object with a text "type", such as "site/counter".')]);
        }

        if (($block->kind ?? null) !== 'primitive') {
            return $this->refuse([new Violation('arguments', '/block/kind', 'kind', 'This tool takes only a block of kind "primitive", which has code. Send a composite or a markup block with install_block, or with "composites" of save_page.', $block->kind ?? null)]);
        }

        $filled = self::completeComposite($block, '');
        $files = $this->blockFiles($block, $request->get('fixtures'));

        if ($files instanceof Violation) {
            return $this->refuse([$files]);
        }

        $warnings = [];
        $review = null;
        $violations = $installer->install([$type => [...$files, BlockLoader::COMPONENT => $request->get('code')]], $dryRun, inspect: function (BlockRegistry $future) use ($type, $registry, &$warnings, &$review): array {
            $review = $future->blocks[$type]->review;
            $warnings = self::warningsOf($type, $future, $registry);

            return [];
        });

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        return Response::structured([
            'ok' => true,
            'dry_run' => $dryRun,
            'action' => isset($registry->blocks[$type]) ? 'replace' : 'install',
            'type' => $type,
            'filled' => $filled,
            'source_checked' => Verifier::readsSource(base_path()),
            'review' => $review,
            'review_url' => self::reviewUrl($type),
            'warnings' => $warnings,
        ]);
    }
}
