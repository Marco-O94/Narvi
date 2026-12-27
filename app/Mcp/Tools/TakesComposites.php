<?php

namespace App\Mcp\Tools;

use App\Models\Revision;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\ArrayType;
use Illuminate\Support\Facades\File;
use Laravel\Mcp\Request;
use Narvi\Core\Blocks\BlockLoader;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Blocks\Violation;
use stdClass;

/**
 * For a tool that takes the blocks of a page, and with them the composites they need.
 *
 * App\Mcp\Servers\NarviServer asks for the rights of install_block when a call sends any.
 *
 * @phpstan-require-extends NarviTool
 */
trait TakesComposites
{
    private const int MAX_COMPOSITES = 10;

    protected function compositesSchema(JsonSchema $schema): ArrayType
    {
        return $schema->array()->max(self::MAX_COMPOSITES)->items($schema->object([
            'block' => $schema->object()->required()
                ->description('The content of block.json, as install_block takes it. A prop that the page leaves out takes the "default" that you declare for it here.'),
            'fixtures' => $schema->array()->min(1)->max(50)->items($schema->object())
                ->description('The content of fixtures.json, as install_block takes it. Leave it out when "blocks" uses the composite: the props of its first use are then the example, and a violation in "<type>/fixtures.json" is about them. Required for one that only another composite uses.'),
            'replace' => $schema->boolean()->default(false)
                ->description('true replaces a different block of this type that was installed before, on every page that uses it.'),
        ])->withoutAdditionalProperties())
            ->description('New composite blocks that "blocks" uses, installed together with the page: all or nothing. A block of kind "markup" goes here too, where "agents_send_markup" of get_site is true, and visitors see it once an administrator approves it. A block with code does not: send it with submit_block before the page. Send one when no block of list_blocks shows what the design needs, built from core/section, core/box, core/stack, core/grid, core/styled-text, core/badge and the others. They may use each other, in any order. One that is installed already with the same content is left as it is. Over HTTP this needs the scope "admin".');
    }

    /**
     * What complete() does for blocks, for the definitions in "composites".
     *
     * @return list<array{path: string, added: array<string, mixed>}>
     */
    protected function completeComposites(Request $request): array
    {
        $sent = $request->get('composites');
        $filled = [];

        foreach (is_array($sent) ? $sent : [] as $index => $composite) {
            array_push($filled, ...self::completeComposite($composite->block ?? null, "/composites/$index"));
        }

        return $filled;
    }

    /**
     * The composites of a call: the files of those to install, by type, what happens to each, and what is wrong.
     *
     * @return array{array<string, array<string, string>>, list<array{type: string, action: 'install'|'replace'|'unchanged'}>, list<Violation>}
     */
    protected function composites(Request $request, BlockRegistry $registry, Installer $installer): array
    {
        $sent = $request->get('composites', []);

        if (! is_array($sent) || ! array_is_list($sent) || count($sent) > self::MAX_COMPOSITES) {
            return [[], [], [new Violation('arguments', '/composites', 'argument', sprintf('The composites must be a list of %d at most.', self::MAX_COMPOSITES))]];
        }

        $install = [];
        $actions = [];
        $violations = [];

        foreach ($sent as $index => $composite) {
            $path = "/composites/$index";
            $type = $composite->block->type ?? null;

            if (! $composite instanceof stdClass || ! is_string($type)) {
                $violations[] = new Violation('arguments', $path, 'argument', 'A composite must be an object with a "block", which is an object with a text "type", such as "site/intro".');

                continue;
            }

            if (($markup = self::refusedMarkup($composite->block, "$path/block")) !== null) {
                $violations[] = $markup;

                continue;
            }

            foreach (array_diff(array_keys(get_object_vars($composite)), ['block', 'fixtures', 'replace']) as $name) {
                $violations[] = new Violation('arguments', $path.SchemaValidator::pointer($name), 'argument', 'Unknown field. Accepted: block, fixtures, replace.');
            }

            $replace = $composite->replace ?? false;

            if (! is_bool($replace)) {
                $violations[] = new Violation('arguments', "$path/replace", 'argument', 'The replace field must be true or false.');
            }

            if (in_array($type, array_column($actions, 'type'), true)) {
                $violations[] = new Violation('arguments', "$path/block/type", 'unique', 'Another composite in this list has the same type.', $type);

                continue;
            }

            $fixtures = property_exists($composite, 'fixtures') ? $composite->fixtures : self::exampleIn($request->get('blocks'), $type);
            $files = $this->blockFiles($composite->block, $fixtures, $path);

            if ($files instanceof Violation) {
                $violations[] = $files;

                continue;
            }

            $installed = $registry->blocks[$type] ?? null;
            $action = match (true) {
                // On disk but not in the registry: it is no longer valid, and still not ours to overwrite.
                $installed === null && $installer->holds($type) => 'replace',
                $installed?->installed !== true => 'install',
                Revision::sameJson(File::get($installed->directory.'/'.BlockLoader::MANIFEST), $files[BlockLoader::MANIFEST]) => 'unchanged',
                default => 'replace',
            };
            $actions[] = ['type' => $type, 'action' => $action];

            if ($action === 'unchanged') {
                continue;
            }

            if ($action === 'replace' && $replace !== true) {
                $violations[] = new Violation('arguments', "$path/replace", 'installed', "A different block \"$type\" is already installed".($installed === null ? ', and it is not valid any more' : '').'. Nothing was changed. Choose another type, or send "replace": true to change it on every page that uses it.', $type);
            }

            if ($fixtures === null) {
                $violations[] = new Violation('arguments', "$path/fixtures", 'argument', "Send the fixtures of \"$type\": \"blocks\" does not use it, so there is no example to check it with.");
            }

            $install[$type] = $files;
        }

        return [$install, $actions, $violations];
    }

    /**
     * Whether a composite would take the place of one that visitors see. One that is sent again as it is installed does not.
     *
     * @param  string|null  $except  as for isShown()
     */
    protected function replacesShown(Request $request, Installer $installer, ?string $except = null): bool
    {
        $sent = $request->get('composites');

        return array_any(is_array($sent) ? $sent : [], function (mixed $composite) use ($installer, $except): bool {
            $type = $composite->block->type ?? null;

            // One that is not there may still be missing in a public page.
            return is_string($type) && (($composite->replace ?? false) === true || ! $installer->holds($type)) && self::isShown($type, $except);
        });
    }

    /**
     * Fixtures made of the first use of a block in a page that is not checked yet, or null when there is none.
     *
     * @return list<stdClass>|null
     */
    private static function exampleIn(mixed $blocks, string $type): ?array
    {
        foreach (is_array($blocks) ? $blocks : [] as $block) {
            if (($block->type ?? null) === $type && isset($block->props)) {
                return [(object) ['name' => 'default', 'props' => $block->props]];
            }

            if (($example = self::exampleIn($block->children ?? null, $type)) !== null) {
                return $example;
            }
        }

        return null;
    }
}
