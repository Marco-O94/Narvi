<?php

namespace App\Mcp\Tools;

use App\Mcp\Administration;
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
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Blocks\MarkupFilter;
use Narvi\Core\Blocks\StyleFilter;
use Narvi\Core\Blocks\Violation;

#[Name('install_block')]
#[Description('Add a block made of other blocks, or replace one that was added. It is a composite block: a JSON tree of blocks that are already installed, usable in pages at once, without a build. Kind "composite" is accepted, outside the "core" namespace and those of the modules, and only a block with source "installed" can be replaced, never one with source "shipped". Replacing a block changes every page that uses it at once, and is refused when it would make a stored page, the header or footer of the site, or another block not valid. Every fixture is checked against the tree. Blocks of the tree sent without a version or children get them, and "filled" lists each. A block of kind "markup" is a drawing or a layout of its own in HTML, SVG and CSS, for what no block and no composite can show. A <button> in it can open a window or act on another block, and other behaviour is for submit_block. It is refused unless "agents_send_markup" of get_site is true, and visitors see it only once an administrator approved it in the admin panel: "review" in the answer is "waiting" until then, and a new content waits again. No tool approves it: give the user the "review_url". For a block that a page you are about to save needs, send it in "composites" of save_page instead.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class InstallBlock extends NarviTool implements Administration
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'block' => $schema->object()->required()
                ->description('The content of block.json: contract (1), type such as "site/intro", version (1), kind ("composite" or "markup"), title, description, props (JSON Schema), children ([] for a composite, and for a markup block with a <slot></slot> the types that go there, or ["*"]) and tree. In the tree, a prop value of {"$bind": "name"} takes the value of the prop "name" of this block. get_block shows the props the blocks of the tree take. A markup block has "markup" and "style" in place of the tree, both texts: HTML and SVG from a closed list, with {{name}} where the prop "name" goes, and the CSS for it. Each text that people read, each link and each image is a prop, and nothing in it is code. <button action="{{open}}"> takes a prop as "action" of core/button, and <section id="{{place}}"> one as "anchor" of core/box, for the links to it. The elements: '.implode(', ', [...MarkupFilter::lists()->html, ...MarkupFilter::lists()->svg]).'. Where child blocks go, <slot></slot>, or several with names, <slot name="menu"></slot>: a child then says "slot": "menu". The style has @media, @container, @supports, @starting-style and @keyframes, an image only as url({{name}}) of a prop, no other address and no position "fixed", and reads the theme with var(): --'.implode(', --', StyleFilter::THEME).'. Anything else is refused, and the violation says what is accepted.'),
            'fixtures' => $schema->array()->required()->min(1)->max(50)->items($schema->object())
                ->description('The content of fixtures.json: examples of valid props, each {"name": "default", "props": {...}}. Cover the shortest and the fullest content.'),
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
            'dry_run' => ['boolean:strict'],
        ]);

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $block = $request->get('block');
        $type = $block->type ?? null;
        $dryRun = $request->get('dry_run', false);

        if (! is_string($type)) {
            return $this->refuse([new Violation('arguments', '/block', 'argument', 'The block must be an object with a text "type", such as "site/intro".')]);
        }

        if (($refused = self::refusedMarkup($block, '/block')) !== null) {
            return $this->refuse([$refused]);
        }

        $filled = self::completeComposite($block, '');
        $files = $this->blockFiles($block, $request->get('fixtures'));

        if ($files instanceof Violation) {
            return $this->refuse([$files]);
        }

        $warnings = [];
        $review = null;
        // Before the change: after it, the blocks may not be read again until the call ends.
        $violations = $installer->install([$type => $files], $dryRun, inspect: function (BlockRegistry $future) use ($type, $registry, &$warnings, &$review): array {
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
            ...$review === null ? [] : ['review' => $review, 'review_url' => self::reviewUrl($type)],
            'warnings' => $warnings,
        ]);
    }
}
