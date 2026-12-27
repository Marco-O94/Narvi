<?php

namespace App;

use App\Models\Page;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Modules\Modules;
use stdClass;
use Throwable;
use UnexpectedValueException;

/**
 * What the blocks with a source show now. A page stores the props of such a block, which are the question, and never the answer.
 */
final readonly class LiveData
{
    /** The sources of the core. A module cannot take one of these names: "core" is not one that a module can have. */
    public const array SOURCES = ['core/languages' => LanguageLinks::class];

    public function __construct(private BlockRegistry $registry, private Modules $modules, private SchemaValidator $schemas = new SchemaValidator) {}

    /**
     * Expand valid blocks, with the answer beside the props of each one that has a source. Without those that hold only blocks
     * with nothing to show: a section around them is an empty band.
     *
     * @param  list<stdClass>  $blocks
     * @param  string  $language  that of the page, for the sources
     * @param  Page|null  $page  the one that shows the blocks, for the sources
     * @param  bool  $runs  for a public page and for the builder: see BlockRegistry::expand()
     * @return list<stdClass>
     */
    public function expand(array $blocks, string $language, ?Page $page = null, bool $runs = false): array
    {
        $expanded = array_map(fn (stdClass $block): stdClass => $this->registry->answer($this->registry->expand($block, $runs), fn (BlockDefinition $block, stdClass $props): ?stdClass => $this->ask($block, $props, $language, $page)), $blocks);

        return array_values(array_filter($expanded, self::hasContent(...)));
    }

    private static function hasContent(stdClass $block): bool
    {
        return property_exists($block, 'data')
            ? $block->data !== null
            : $block->children === [] || array_any($block->children, self::hasContent(...));
    }

    /**
     * Null when the source has nothing to show, is not there, fails, or answers something else than the block says: losing the
     * block is better for a visitor than losing the page.
     */
    public function ask(BlockDefinition $block, stdClass $props, string $language, ?Page $page = null): ?stdClass
    {
        $source = $block->data->source ?? '';
        [$module, $name] = [...explode('/', $source, 2), ''];

        // Whoever turned it off was told which pages lose a block.
        if (in_array($module, $this->modules->off, true)) {
            return null;
        }

        try {
            $answer = isset(self::SOURCES[$source]) ? app(self::SOURCES[$source]) : $this->modules->sources[$module][$name] ?? throw new UnexpectedValueException("No module answers the source \"$source\" of the block \"$block->type\".");
            // As the browser gets it, whatever objects the module gives.
            $data = json_decode(json_encode($answer($props, $language, $page), JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);

            if ($data === null) {
                return null;
            }

            $violations = $this->schemas->check($data, $block->data->schema ?? new stdClass, 'data');

            return $violations === []
                ? $data
                : throw new UnexpectedValueException("The source \"$source\" does not answer what the block \"$block->type\" says. At \"{$violations[0]->path}\": {$violations[0]->message}");
        } catch (Throwable $exception) {
            Theme::hourly("source-$block->type", fn () => report($exception));

            return null;
        }
    }
}
