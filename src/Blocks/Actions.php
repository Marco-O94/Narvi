<?php

namespace Narvi\Core\Blocks;

use Closure;
use stdClass;

/**
 * What a press on one block does to another of the same content: a prop with the role "action", such as {"do": "open", "target": "guide"}.
 * It is data. resources/js/blocks/actions.tsx runs it, and knows only what is in ALL.
 */
final readonly class Actions
{
    public const array ALL = ['open', 'close', 'toggle', 'show', 'next', 'previous'];

    /** Of an id of a page, as in schemas/node.json: those inside a composite have a "/", and no page can name them. */
    private const string ID = '^[A-Za-z0-9_-]{1,64}$';

    /** How many targets a message names. */
    private const int NAMED = 10;

    private BlockRegistry $registry;

    public function __construct(BlockRegistry $registry)
    {
        // What a block can do does not wait for its approval: a page is as valid before it as after.
        $this->registry = $registry->revealed();
    }

    /**
     * Check that each action has a target that can do it.
     *
     * @param  list<stdClass>  $blocks  that passed BlockRegistry::check()
     * @param  bool  $onlyInside  leave out what a composite gets from its props: its target is on the page that uses it
     * @return list<Violation> with JSON Pointers into the list. For something inside a composite the path is that of the composite
     */
    public function check(array $blocks, string $file, bool $onlyInside = false): array
    {
        $targets = [];
        $actions = [];

        foreach ($blocks as $index => $block) {
            $this->collect($block, "/$index", false, $targets, $actions);
        }

        $violations = [];

        foreach ($actions as [$action, $path, $isInside]) {
            foreach (self::steps($action) as $at => $step) {
                // Only scoped() gives such an id.
                if ($onlyInside && preg_match('~^(/|$)~', $step->target) !== 1) {
                    continue;
                }

                if (($wrong = $this->wrong($step, $targets)) !== null) {
                    [$field, $message] = $wrong;
                    $violations[] = new Violation($file, $isInside ? $path : "$path$at/$field", 'action', $message, $step->{$field} ?? null);
                }
            }
        }

        return $violations;
    }

    /**
     * What no schema says of the props of one block with an action: a press leads somewhere or acts, and has a name.
     *
     * @return list<Violation>
     */
    public static function ofProps(stdClass $props, stdClass $schema, string $file, string $path): array
    {
        $names = [];

        foreach (get_object_vars($schema->properties ?? new stdClass) as $name => $prop) {
            $names[$prop->role ?? ''][] = $name;
        }

        if (! isset($names['action'])) {
            return [];
        }

        $given = fn (string $role): int|string|null => array_find($names[$role] ?? [], fn (int|string $name): bool => isset($props->{$name}));
        [$action, $link, $label] = [$given('action'), $given('link'), $given('label')];

        return match (true) {
            $action !== null && $link !== null => [new Violation($file, "$path/$action", 'action', "A press does one thing: keep \"$link\", which leads somewhere, or \"$action\", and remove the other.", $props->{$action})],
            // Of a button, and not of a text that may also be plain.
            $action === null && $link === null && $label !== null => [new Violation($file, "$path/{$names['link'][0]}", 'action', "Nothing happens on a press. Send \"{$names['link'][0]}\" to lead somewhere, or \"{$names['action'][0]}\" to act on another block of the page.")],
            $action !== null && isset($names['alt']) && trim((string) ($props->{$names['alt'][0]} ?? '')) === '' => [new Violation($file, "$path/{$names['alt'][0]}", 'action', 'The image is pressed as a button, and this text is the name of the button for people who cannot see it: write what the press does.', $props->{$names['alt'][0]} ?? null)],
            default => [],
        };
    }

    /**
     * All that one press does, in order, by where each is in the action.
     *
     * @return array<string, stdClass>
     */
    public static function steps(stdClass $action): array
    {
        $steps = ['' => $action];

        foreach ($action->next ?? [] as $index => $step) {
            $steps["/next/$index"] = $step;
        }

        return $steps;
    }

    /**
     * Whether a prop with the role "action" takes what the browser can run, and nothing else.
     */
    public static function isSchema(stdClass $schema, bool $isStep = false): bool
    {
        $props = get_object_vars($schema->properties ?? new stdClass);
        $next = $props['next'] ?? null;

        return array_diff(array_keys($props), ['do', 'target', 'index', ...$isStep ? [] : ['next']]) === []
            && ($next === null || (($next->type ?? null) === 'array' && ($next->items ?? null) instanceof stdClass && self::isSchema($next->items, true)))
            && array_diff(['do', 'target'], $schema->required ?? []) === []
            && isset($props['do']->enum, $props['target'])
            && array_all($props['do']->enum, fn (mixed $do): bool => in_array($do, self::ALL, true))
            && $props['target']->type === 'string'
            && ($props['target']->pattern ?? null) === self::ID
            && ($props['index']->type ?? 'integer') === 'integer';
    }

    /**
     * The tree of a composite for one instance of it. Its ids and the actions on them hold in the tree alone, so a page can have the same
     * composite many times. The first block of the tree gets the id of the instance, and can be the target of the page.
     */
    public static function scoped(stdClass $tree, string $scope): stdClass
    {
        $scoped = self::inScope($tree, '', fn (string $id): string => $id === ($tree->id ?? null) ? $scope : "$scope/$id");
        $scoped->id = $scope;

        return $scoped;
    }

    /**
     * @param  string  $place  where the block is in the tree. Without an id, a composite inside this one would share its scope with the next
     * @param  Closure(string): string  $name
     */
    private static function inScope(stdClass $node, string $place, Closure $name): stdClass
    {
        $copy = clone $node;
        $copy->id = $name($node->id ?? "#$place");
        $copy->props = self::retarget($node->props, $name);
        $copy->children = [];

        foreach ($node->children as $index => $child) {
            $copy->children[] = BlockRegistry::isPlace($child) ? $child : self::inScope($child, "$place.$index", $name);
        }

        return $copy;
    }

    /**
     * The same props with another id for the target of each action.
     *
     * @param  Closure(string): string  $rename
     */
    public static function retarget(stdClass $props, Closure $rename): stdClass
    {
        $copy = clone $props;

        foreach (get_object_vars($props) as $name => $value) {
            // By its shape: the schema can be that of a block that is not installed. A target that is bound belongs to the page.
            if ($value instanceof stdClass && isset($value->do) && is_string($value->target ?? null)) {
                $copy->{$name} = clone $value;
                $copy->{$name}->target = $rename($value->target);

                if (is_array($value->next ?? null)) {
                    $copy->{$name}->next = array_map(fn (mixed $step): mixed => $step instanceof stdClass ? self::retarget((object) ['step' => $step], $rename)->step : $step, $value->next);
                }
            }
        }

        return $copy;
    }

    /**
     * @param  array<array-key, stdClass>  $targets  every block that has an id, expanded
     * @param  list<array{mixed, string, bool}>  $actions  each with its path, and whether it is inside a composite
     */
    private function collect(stdClass $node, string $path, bool $isInside, array &$targets, array &$actions): void
    {
        if (($block = $this->registry->blocks[$node->type] ?? null) === null) {
            return;
        }

        if ($block->tree !== null) {
            $shown = $this->registry->expand($node);
            $targets[$node->id] = $shown;
            $this->collect($shown, $path, true, $targets, $actions);

            return;
        }

        if (isset($node->id)) {
            $targets[$node->id] = $node;
        }

        foreach (get_object_vars($block->props->properties ?? new stdClass) as $name => $prop) {
            if (($prop->role ?? null) === 'action' && isset($node->props->{$name})) {
                $actions[] = [$node->props->{$name}, $isInside ? $path : "$path/props/$name", $isInside];
            }
        }

        foreach (BlockRegistry::blocksIn($node) as $index => $child) {
            $this->collect($child, $isInside ? $path : "$path/children/$index", $isInside, $targets, $actions);
        }
    }

    /**
     * @param  array<array-key, stdClass>  $targets
     * @return array{string, string}|null the field that is wrong, and what to do
     */
    private function wrong(stdClass $action, array $targets): ?array
    {
        $node = $targets[$action->target] ?? null;
        $id = substr((string) strrchr("/$action->target", '/'), 1);

        if ($node === null) {
            $able = array_filter($targets, fn (stdClass $target, int|string $id): bool => ! str_contains((string) $id, '/') && $this->registry->blocks[$target->type]->actions !== [], ARRAY_FILTER_USE_BOTH);

            return ['target', "No block here has the id \"$id\". ".($able === []
                ? 'Add the block that the press acts on, such as a core/dialog, and give it this id.'
                : 'Send the id of one of these: '.implode(', ', array_map(fn (int|string $id, stdClass $target): string => "\"$id\" ($target->type)", array_keys(array_slice($able, 0, self::NAMED, true)), array_slice($able, 0, self::NAMED))).', or give this id to the block that the press acts on.')];
        }

        $block = $this->registry->blocks[$node->type];

        if (! in_array($action->do, $block->actions, true)) {
            return ['do', "The block \"$id\" is a $node->type, which cannot do \"$action->do\". ".($block->actions === []
                ? 'Nothing can act on it: choose another block.'
                : 'It can do: '.implode(', ', $block->actions).'.')];
        }

        if ($action->do !== 'show') {
            return isset($action->index) ? ['index', 'Only "show" has an "index": remove it.'] : null;
        }

        // Such as the labels of the tabs, one for each child block.
        $titles = array_find_key(get_object_vars($block->props->properties), fn (stdClass $prop): bool => ($prop->role ?? null) === 'heading' && isset($prop->items));
        $count = count($titles === null ? $node->children : $node->props->{$titles} ?? []);

        return ($action->index ?? 0) >= 1 && $action->index <= $count
            ? null
            : ['index', "\"show\" needs an \"index\" from 1 to $count, which is how many the block \"$id\" has."];
    }
}
