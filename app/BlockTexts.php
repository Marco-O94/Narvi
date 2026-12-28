<?php

namespace App;

use Closure;
use Illuminate\Support\Str;
use Narvi\Core\Blocks\Actions;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\SchemaValidator;
use stdClass;

/**
 * The texts and the links in the props of blocks: which there are, and the same blocks with those of another language. The blocks themselves
 * are never changed. App\SiteFrame uses it for the header and the footer that a language shows as the site has them, and translate_page of the MCP
 * server for a page.
 */
final readonly class BlockTexts
{
    private BlockRegistry $registry;

    public function __construct(BlockRegistry $registry, private LanguageLinks $languages)
    {
        // Also those that wait for an approval: their texts are translated before visitors see them.
        $this->registry = $registry->revealed();
    }

    /**
     * What visitors can read or hear, also in the composites, and where a prop is left out what the component writes in its place.
     *
     * @param  list<stdClass>  $blocks  as SiteFrame::validBlocks() gives them
     * @return array<string|int, list<stdClass>> the schemas of the props that hold each text, by the text. PHP makes a number of one such as "24"
     */
    public function in(array $blocks): array
    {
        $found = [];

        $this->rewrite(array_map($this->registry->expand(...), $blocks), function (string $value, stdClass $schema) use (&$found): string {
            if (SchemaValidator::isText($schema) && trim($value) !== '' && ! in_array($schema, $found[$value] ?? [], true)) {
                $found[$value][] = $schema;
            }

            return $value;
        });

        return $found;
    }

    /**
     * The translations that the same blocks written in two languages give. None when they do not hold the same number of texts.
     *
     * @param  list<stdClass>  $blocks
     * @param  list<stdClass>  $translated
     * @return array<string|int, string> by text, without those that both say the same way
     */
    public function pairs(array $blocks, array $translated): array
    {
        $texts = function (array $blocks): array {
            $found = [];

            $this->rewrite(array_map($this->registry->expand(...), $blocks), function (string $value, stdClass $schema) use (&$found): string {
                array_push($found, ...SchemaValidator::isText($schema) ? [$value] : []);

                return $value;
            });

            return $found;
        };
        [$from, $to] = [$texts($blocks), $texts($translated)];

        return count($from) !== count($to) ? [] : array_filter(array_combine($from, $to), fn (string $translation, string|int $text): bool => $translation !== (string) $text, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * The blocks with their texts translated, and with each link to a page led to its version in the language. A text without a translation and a
     * link to what is not public in that language stay as they are.
     *
     * @param  list<stdClass>  $blocks
     * @param  stdClass  $translations  by text
     * @param  string  $language  one of the languages of the site
     * @return list<stdClass>
     */
    public function translate(array $blocks, stdClass $translations, string $language): array
    {
        $blocks = $this->rewrite($blocks, fn (string $value, stdClass $schema): string => SchemaValidator::isText($schema) ? $translations->{$value} ?? $value : $value);
        $paths = [];

        $this->rewrite($blocks, self::leading(function (string $path) use (&$paths): string {
            $paths[$path] = true;

            return $path;
        }));

        $found = $this->languages->paths(array_map(strval(...), array_keys($paths)), $language);

        return $this->rewrite($blocks, self::leading(fn (string $path): string => $found[$path] ?? $path));
    }

    /**
     * The same for who changes the blocks from there. A composite whose tree holds a text or a link that changes gives its place to the blocks that
     * it is made of: its props cannot say it.
     *
     * @param  list<stdClass>  $blocks  as they are stored
     * @param  stdClass  $translations  by text
     * @param  string  $language  one of the languages of the site
     * @return list<stdClass>
     */
    public function start(array $blocks, stdClass $translations, string $language): array
    {
        return $this->translate($this->unfold($blocks, fn (stdClass $block): stdClass => $this->translate([$block], $translations, $language)[0]), $translations, $language);
    }

    /**
     * @param  list<stdClass>  $blocks
     * @param  Closure(stdClass): stdClass  $translate
     * @return list<stdClass>
     */
    private function unfold(array $blocks, Closure $translate): array
    {
        return array_map(function (stdClass $node) use ($translate): stdClass {
            if (($this->registry->blocks[$node->type] ?? null)?->tree === null) {
                return (object) [...(array) $node, 'children' => $this->unfold($node->children, $translate)];
            }

            $shown = $this->registry->expand($node);

            return json_encode($this->registry->expand($translate($node))) === json_encode($translate($shown)) ? $node : self::stored($shown);
        }, $blocks);
    }

    /**
     * A block of BlockRegistry::expand() as a page stores it.
     */
    private static function stored(stdClass $node): stdClass
    {
        // An id of the tree of a composite is not one that a page can store.
        $id = fn (string $id): string => str_contains($id, '/') ? hash('xxh128', $id) : $id;

        return (object) ['id' => isset($node->id) ? $id($node->id) : (string) Str::uuid(), ...isset($node->slot) ? ['slot' => $node->slot] : [], 'type' => $node->type, 'version' => 1, 'props' => Actions::retarget($node->props, $id), 'children' => array_map(self::stored(...), $node->children)];
    }

    /**
     * What changes the paths of this site in a value: that of an address, without its "?" and its "#", or those of the links in a text.
     *
     * @param  Closure(string): string  $lead
     * @return Closure(string, stdClass): string
     */
    private static function leading(Closure $lead): Closure
    {
        return function (string $value, stdClass $schema) use ($lead): string {
            $pattern = match (true) {
                ($schema->format ?? null) === 'inline' => '~(?<=\]\()/[^?#()\s]*~',
                isset($schema->format) || SchemaValidator::isText($schema) => null,
                default => '~^/[^?#]*~',
            };

            return $pattern === null ? $value : (string) preg_replace_callback($pattern, fn (array $match): string => $lead($match[0]), $value);
        };
    }

    /**
     * @param  list<stdClass>  $blocks
     * @param  Closure(string, stdClass): string  $change  gets each string of the props and the schema of its prop
     * @return list<stdClass>
     */
    private function rewrite(array $blocks, Closure $change): array
    {
        return array_map(function (stdClass $node) use ($change): stdClass {
            $block = $this->registry->blocks[$node->type] ?? null;

            // One that is not there: SiteFrame::validBlocks() says what becomes of it.
            return $block === null ? $node : (object) [
                ...(array) $node,
                'props' => self::value($node->props, $block->props, $change),
                'children' => $this->rewrite($node->children, $change),
                ...isset($node->fallback) ? ['fallback' => $this->rewrite([$node->fallback], $change)[0]] : [],
            ];
        }, $blocks);
    }

    /**
     * @param  Closure(string, stdClass): string  $change
     */
    private static function value(mixed $value, stdClass $schema, Closure $change): mixed
    {
        if (is_string($value)) {
            return $change($value, $schema);
        }

        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => self::value($item, $schema->items ?? new stdClass, $change), $value);
        }

        if (! $value instanceof stdClass) {
            return $value;
        }

        $changed = clone $value;

        foreach ((array) ($schema->properties ?? []) as $name => $prop) {
            // Without the prop the component writes its default, which is a text too.
            $item = $value->{$name} ?? $prop->default ?? null;
            $new = self::value($item, $prop, $change);

            if ($new !== $item) {
                $changed->{$name} = $new;
            }
        }

        return $changed;
    }
}
