<?php

namespace App;

use App\Models\Media;
use App\Models\Page;
use Narvi\Core\Blocks\Actions;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\InlineText;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;
use stdClass;

/**
 * What the blocks of a page may hold and is likely a mistake, for whoever cannot look at the page. Nothing here stops a save.
 */
final class PageWarnings
{
    /** How many columns a core/grid has on a large screen. */
    private const array COLUMNS = ['halves' => 2, 'thirds' => 3, 'quarters' => 4, 'sixths' => 6];

    private const array SPANS = ['two' => 2, 'three' => 3];

    /** How many characters a vertical text may have before it is likely too long. */
    private const int VERTICAL = 20;

    /** The blocks that show nothing of their own. */
    private const array HOLDERS = ['core/section', 'core/grid', 'core/columns', 'core/stack', 'core/box', 'core/dialog'];

    /** @var list<Violation> */
    private array $warnings = [];

    /** @var array<string, bool> whether a link reaches the first box with the anchor */
    private array $anchors = [];

    /** @var list<array{string, string}> the address of each link and where it is */
    private array $links = [];

    /** @var list<array{int, string}> the level of each heading and where it is */
    private array $headings = [];

    /** @var list<array{string, string}> the address of each image and where it is */
    private array $images = [];

    /** @var list<array{string, string}> the address of each image of another site that a markup block should show, and where it is */
    private array $outside = [];

    /** @var list<string> where an alternative text is empty */
    private array $emptyAlts = [];

    /** @var array<string, true> the types of the blocks that show something */
    private array $types = [];

    /** @var list<array{stdClass, string, stdClass|null}> each action, where it is and the window around it */
    private array $actions = [];

    /** @var array<array-key, list<string>> what an action can make each block with an id do, by that id */
    private array $able = [];

    /** @var list<array{string|null, string}> the id of each window without a button of its own, and where it is */
    private array $windows = [];

    /** @var array<array-key, stdClass|null> the window around each block with an id, by that id, but for a window itself */
    private array $around = [];

    /** @var array<string, true> the ids of the navigations that have no menu to open */
    private array $unfolded = [];

    /** @var array<string, true> the types that the template around the page holds */
    private array $framed = [];

    /** Whether that template has a title of level 1. */
    private bool $isTitled = false;

    private function __construct(private readonly BlockRegistry $registry) {}

    /**
     * @param  list<stdClass>  $blocks  that passed PageValidator, with the same registry
     * @param  string|null  $page  the path of the page, when it is known
     * @param  array{before: list<stdClass>, after: list<stdClass>}  $around  the template that the page is inside, from SiteFrame::around(). What is wrong in it is not of the page
     * @return list<Violation> with "page" as the file. For something inside a composite the path is that of the composite
     */
    public static function for(array $blocks, BlockRegistry $registry, ?string $page = null, array $around = ['before' => [], 'after' => []]): array
    {
        $found = new self($registry);
        $template = new self($registry);
        array_map(fn (stdClass $block) => $template->visit($block, ''), [...$around['before'], ...$around['after']]);
        $found->framed = $template->types;
        $found->isTitled = in_array(1, array_column($template->headings, 0), true);
        $found->anchors = $template->anchors;

        foreach ($blocks as $index => $block) {
            $found->visit($block, "/$index");
        }

        // A window that a block opens, or a part that it names, is there once the block is approved: held() says that it waits.
        $all = new self($registry->revealed());

        foreach ($blocks as $index => $block) {
            $all->visit($block, "/$index");
        }

        $found->anchors += $all->anchors;

        foreach ($found->links as [$link, $path]) {
            $found->follow($link, $path, $page);
        }

        $opened = array_map(fn (array $action): string => $action[0]->target, array_filter([...$found->actions, ...$all->actions], fn (array $action): bool => in_array($action[0]->do, ['open', 'toggle'], true)));

        foreach ($found->windows as [$id, $path]) {
            if ($id === null || ! in_array($id, $opened, true)) {
                $found->warn($path, 'action', __('Nothing opens this window. Give it a button with "label", or open it with the "action" of a button, an image or a styled text.'), $id);
            }
        }

        $held = self::held($blocks, $registry);

        foreach ($found->actions as [$action, $path, $window]) {
            // The page is valid, so what is missing here is there once the block is approved.
            if ($held !== [] && ! in_array($action->do, $found->able[$action->target] ?? [], true)) {
                $found->warn($path, 'action', __('This press does nothing now: visitors do not get the block that it acts on, or it is inside one that they do not get. As long as they do not get it, give the button an "href" in place of the action, or leave it out.'), $action->target);
            }

            if (isset($found->unfolded[$action->target])) {
                $found->warn($path, 'action', __('This navigation has no menu to open: its links are always there. Let it fold on a phone, or remove the action.'), $action->target);
            }

            if (array_key_exists($action->target, $found->around) && $found->around[$action->target] !== $window) {
                $found->warn($path, 'action', __('Visitors do not see what this press does: one of the two blocks is in a window, and the other is not in the same one. Put both in the same window, or both on the page.'), $action->target);
            }
        }

        array_push($found->warnings, ...$held);

        $missing = Media::missing(array_column($found->images, 0));

        foreach ($found->images as [$src, $path]) {
            if (in_array($src, $missing, true)) {
                $found->warn($path, 'image', __('The media library has no image with this address, so visitors see an empty frame. Choose one of the library, or upload it there again.'), $src);
            }
        }

        foreach ($all->outside as [$src, $path]) {
            $found->warn($path, 'image', __('A markup block shows only images of this site, so visitors do not see this one. Add it to the media library, and use the address that it gets.'), $src);
        }

        return $found->warnings;
    }

    /**
     * The blocks that visitors do not see because no administrator approved them, also inside composites: each type once, at its first place.
     *
     * @param  list<stdClass>  $blocks  valid or not
     * @param  string  $file  what holds them, such as "header"
     * @return list<Violation>
     */
    public static function held(array $blocks, BlockRegistry $registry, string $file = 'page'): array
    {
        $held = array_filter($registry->blocks, fn (BlockDefinition $block): bool => $block->isHeld());
        $found = [];
        $look = function (stdClass $node, string $path) use (&$look, &$found, $held, $registry): void {
            foreach ($held as $type => $block) {
                if (! isset($found[$type]) && ($node->type === $type || $registry->uses($node->type, $type))) {
                    $found[$type] = $path;
                }
            }

            foreach ($node->children as $index => $child) {
                $look($child, "$path/children/$index");
            }
        };

        foreach ($held === [] ? [] : $blocks as $index => $block) {
            $look($block, "/$index");
        }

        return array_map(fn (string $type, string $path): Violation => new Violation($file, $path, 'approval', self::whyHeld($held[$type]), $type), array_keys($found), $found);
    }

    private static function whyHeld(BlockDefinition $block): string
    {
        $type = ['type' => $block->type];
        // One with code that is approved and still held: the switch of the site is off, or there is no file to run.
        $runs = $block->review === 'approved' && Site::current()->runs_code_blocks;

        if ($block->fallback !== null) {
            $why = match ($block->review) {
                'refused' => __('An administrator refused the block ":type", so visitors see its fallback in its place. Use another block, or ask what to change in this one.', $type),
                'approved' => $runs
                    ? __('Visitors see the fallback of the block ":type" in its place: it is approved, but its file could not be written. The web server needs permission to write in storage/app/public/blocks.', $type)
                    : __('Visitors see the fallback of the block ":type" in its place: "Run blocks with code" is off in the admin panel, under Site, Identity. Only an administrator turns it on.', $type),
                default => __('The block ":type" waits for an administrator to approve it in the admin panel, under Blocks. Until then visitors see its fallback in its place.', $type),
            };

            return $block->children === [] || $block->showsInside() ? $why : $why.' '.__('They do not see the blocks inside it: its fallback has no place for them. Send it again with {"$bind": "children"} among the children of the block of the fallback that should hold them.');
        }

        $why = match ($block->review) {
            'refused' => __('An administrator refused the block ":type", so visitors see nothing in its place, nor the blocks inside it. Use another block, or ask what to change in this one.', $type),
            'approved' => $runs
                ? __('Visitors see nothing in the place of the block ":type", nor the blocks inside it: it is approved, but its file could not be written. The web server needs permission to write in storage/app/public/blocks.', $type)
                : __('Visitors see nothing in the place of the block ":type", nor the blocks inside it: "Run blocks with code" is off in the admin panel, under Site, Identity. Only an administrator turns it on.', $type),
            default => __('The block ":type" waits for an administrator to approve it in the admin panel, under Blocks. Until then visitors see nothing in its place, nor the blocks inside it.', $type),
        };

        return $block->isSent() ? $why.' '.($block->children !== [] ? __('It has no "fallback". Send it again with one in block.json: a tree of other blocks, with {"$bind": "children"} among the children of the one that should hold the blocks inside it, so that visitors and search engines find those in its place.') : __('It has no "fallback", which is right for a decoration. When it says something, send it again with one in block.json, a tree of other blocks that says the same, so that visitors and search engines find that in its place.')) : $why;
    }

    /**
     * The same for every header and footer of the site.
     *
     * @return list<Violation> with the name of the list as the file, as Site::lists() has it
     */
    public static function heldInSite(Site $site, BlockRegistry $registry): array
    {
        $lists = $site->lists();

        return array_merge([], ...array_map(fn (array $blocks, string $list): array => self::held($blocks, $registry, $list), $lists, array_keys($lists)));
    }

    /**
     * What to propose when a page gets a path or a language, and is in another language than the site but not under its tag. One that stays
     * where it was is left alone: nobody has to move a page.
     *
     * @param  Page  $page  with the change, and not stored yet
     * @return list<Violation> with "arguments" as the file
     */
    public static function ofPath(Page $page): array
    {
        if ($page->language === null || str_starts_with("$page->path/", '/'.strtolower($page->language).'/') || ! $page->isDirty(['path', 'language', 'translation_group'])) {
            return [];
        }

        return [new Violation('arguments', '/path', 'path', "The page is in \"$page->language\", and the addresses in that language usually start with its tag: \"{$page->usualPath()}\" for this page. This one works too. Take the usual one for a new page, unless the user chose this one. Before you move a page that was there already ask the user, and send \"keep_redirect\" when it is public.", $page->path)];
    }

    /**
     * What the same walk finds in the blocks, for a check of the whole site. Each entry says where it is, as the path of a warning
     * does. A heading of a primitive block that is not of the core is known by its prop "level", also when it has nothing to show.
     *
     * @param  list<stdClass>  $blocks  as SiteFrame::validBlocks() gives them
     * @return array{links: list<array{string, string}>, headings: list<array{int, string}>, emptyAlts: list<string>, types: list<string>}
     */
    public static function read(array $blocks, BlockRegistry $registry): array
    {
        $found = new self($registry);

        foreach ($blocks as $index => $block) {
            $found->visit($block, "/$index");
        }

        return ['links' => $found->links, 'headings' => $found->headings, 'emptyAlts' => $found->emptyAlts, 'types' => array_keys($found->types)];
    }

    /**
     * @param  bool  $isInside  the block is a part of an expanded composite, which has the path
     * @param  bool  $isColumn  the block is a column of what holds it
     * @param  stdClass|null  $window  the closest window around the block, which is closed until a visitor opens it
     * @param  list<array{stdClass, string, bool}>  $inner  in a fallback, the blocks of the page that go in its place for them, each with its path and $isInside
     */
    private function visit(stdClass $node, string $path, bool $isInside = false, bool $isColumn = false, ?stdClass $window = null, array $inner = []): void
    {
        $block = $this->registry->blocks[$node->type] ?? null;

        // One that is not there, or is of a module that is off, shows nothing. Nor does one that no administrator approved: see held().
        if ($block === null || ($block->isHeld() && $block->fallback === null)) {
            return;
        }

        if ($block->tree !== null || $block->isHeld()) {
            // The blocks of the page inside a fallback keep their own path.
            $inner = [];

            foreach ($node->children as $index => $child) {
                $inner[] = [$child, $isInside ? $path : "$path/children/$index", $isInside];
            }

            $this->visit($this->registry->expand((object) [...(array) $node, 'children' => $inner === [] ? [] : [(object) ['$bind' => 'children']]]), $path, true, window: $window, inner: $inner);

            return;
        }

        $this->types[$node->type] = true;
        $at = fn (string $place): string => $isInside ? $path : $path.$place;
        $children = [];

        foreach ($node->children as $index => $child) {
            array_push($children, ...BlockRegistry::isPlace($child) ? $inner : [[$child, $at("/children/$index"), $isInside]]);
        }

        $props = $node->props;

        // Without a source two of a type say two things.
        $isTwice = $block->data !== null && isset($this->framed[$node->type]);

        if ($isTwice) {
            $this->warn($path, 'template', __('The template around this page has the block ":type" too, so visitors may read the same twice. Remove it here, unless it shows something else.', ['type' => $node->type]), $node->type);
        }

        [$level, $place] = match ($node->type) {
            'core/heading', 'core/styled-text' => [$props->level ?? null, '/props/level'],
            'core/dialog' => [2, '/props/title'],
            'core/card' => [isset($props->title) ? 3 : null, '/props/title'],
            // By its name, for the blocks of the modules and of the site: a prop "level" is that of the title they write.
            default => [$props->level ?? $this->registry->blocks[$node->type]->props->properties->level->default ?? null, '/props/level'],
        };

        if (is_int($level) || is_float($level)) {
            if ($level == 1 && $this->isTitled && ! $isTwice) {
                $this->warn($at($place), 'heading', __('The template around this page shows a title of level 1 already. Remove this one, or give it level 2 when it says something else.'), 1);
            } elseif ($level == 1 && in_array(1, array_column($this->headings, 0), true)) {
                $this->warn($at($place), 'heading', __('The page has another title of level 1 above this one. Keep one, and give the others level 2 or 3.'), 1);
            }

            $this->headings[] = [(int) $level, $at($place)];
        }

        if (isset($node->id)) {
            $this->able[$node->id] = $block->actions;
        }

        if ($node->type === 'core/dialog' && ! isset($props->label)) {
            $this->windows[] = [$node->id ?? null, $path];
        }

        if ($node->type !== 'core/dialog' && isset($node->id)) {
            $this->around[$node->id] = $window;
        }

        if ($node->type === 'core/nav' && ($props->fold ?? 'never') === 'never' && isset($node->id)) {
            $this->unfolded[$node->id] = true;
        }

        foreach ((array) $this->registry->blocks[$node->type]->props->properties as $name => $prop) {
            if (($prop->role ?? null) === 'action' && isset($props->{$name})) {
                $from = $window;

                foreach (Actions::steps($props->{$name}) as $place => $step) {
                    $this->actions[] = [$step, $at("/props/$name$place"), $from];
                    // What comes after the window has closed is on the page.
                    $from = $step->do === 'close' ? null : $from;
                }
            }
        }

        foreach ($node->type === 'core/box' ? ['anchor' => $props->anchor ?? null] : self::places($block->drawing->nodes ?? [], $props) as $name => $anchor) {
            if ($anchor === null) {
                continue;
            }

            if (isset($this->anchors[$anchor])) {
                $this->warn($at("/props/$name"), 'anchor', __('Another block of the page has this anchor, and a link goes to the first one.'), $anchor);
            }

            $this->anchors[$anchor] ??= $window === null;
        }

        if ($node->type === 'core/styled-text' && ($props->direction ?? null) === 'vertical' && mb_strlen($props->text) > self::VERTICAL) {
            $this->warn($at('/props/direction'), 'direction', __('This text is long for one that runs from top to bottom: it goes on in more lines beside the first, and can make the page wider than the screen. Keep it within :count characters, or let it run from left to right.', ['count' => self::VERTICAL]), $props->direction);
        }

        if ($node->type === 'core/tabs' && count($children) !== count($props->labels)) {
            $this->warn(
                $at('/props/labels'),
                'tabs',
                __('The tabs have :labels labels and :children child blocks. Give each label one child, in the same order: a label without one opens nothing, and the last label shows the children left over.', ['labels' => count($props->labels), 'children' => count($children)]),
                $props->labels,
            );
        }

        // Nobody who writes the page can fill one inside a composite, and an empty box with an anchor can be there for the links to it.
        if ($node->children === [] && in_array($node->type, self::HOLDERS, true) && ! $isInside && ! isset($props->anchor)) {
            $this->warn($path, 'empty', match ($isColumn ? 'column' : $node->type) {
                'column' => __('This column is empty, and visitors see only the space it takes. Put blocks in it, or remove it.'),
                'core/section' => __('This section is empty, and visitors see only the space it takes. Put blocks in it, or remove it.'),
                'core/grid' => __('This grid is empty, and visitors see only the space it takes. Put blocks in it, or remove it.'),
                'core/columns' => __('This group of columns is empty, and visitors see only the space it takes. Put blocks in it, or remove it.'),
                'core/stack' => __('This stack is empty, and visitors see only the space it takes. Put blocks in it, or remove it.'),
                'core/dialog' => __('This dialog is empty, and its button opens a window with nothing in it. Put blocks in it, or remove it.'),
                default => __('This box is empty, and visitors see only the space it takes. Put blocks in it, or remove it.'),
            }, []);
        }

        $before = count($this->images);
        $this->readTexts($props, $this->registry->blocks[$node->type]->props, $at('/props'), $isInside);

        if ($block->drawing !== null) {
            array_push($this->outside, ...array_filter(array_slice($this->images, $before), fn (array $image): bool => ! str_starts_with($image[0], '/')));
        }

        foreach ($children as [$child, $place, $isPart]) {
            if ($node->type === 'core/grid') {
                $this->checkSpan($child, self::COLUMNS[$props->columns ?? 'halves'] ?? 2, $place, $isPart);
            }

            $this->visit($child, $place, $isPart, in_array($node->type, ['core/grid', 'core/columns'], true), $node->type === 'core/dialog' ? $node : $window, $inner);
        }
    }

    /**
     * The names that a markup block gives to its parts, for the links to them, by the prop that each comes from.
     *
     * @param  list<string|stdClass>  $nodes  of its drawing
     * @return array<string, string|null>
     */
    private static function places(array $nodes, stdClass $props): array
    {
        $places = [];

        foreach ($nodes as $node) {
            if (isset($node->tag)) {
                $id = $node->attributes->id ?? null;
                $places += [...$id instanceof stdClass ? [$id->prop => $props->{$id->prop} ?? $id->default ?? null] : [], ...self::places($node->children, $props)];
            }
        }

        return $places;
    }

    private function checkSpan(stdClass $child, int $columns, string $path, bool $isInside): void
    {
        $isComposite = ($this->registry->blocks[$child->type] ?? null)?->tree !== null;
        $child = $this->registry->expand($child);
        $span = $child->type === 'core/box' ? self::SPANS[$child->props->columnSpan ?? 'one'] ?? 1 : 1;

        if ($span > $columns) {
            $this->warn(
                $path.($isInside || $isComposite ? '' : '/props/columnSpan'),
                'columns',
                __('The box takes :span columns and the core/grid around it has :columns, which breaks the columns. Use "all" for the whole width.', ['span' => $span, 'columns' => $columns]),
                $child->props->columnSpan,
            );
        }
    }

    /**
     * Collect the links of the props, those inside a text included, and the images, and look for HTML where Markdown is meant.
     */
    private function readTexts(mixed $value, ?stdClass $schema, string $path, bool $isInside): void
    {
        if (is_string($value) && ($schema->format ?? null) === 'inline') {
            foreach (InlineText::links($value) as $link) {
                $this->links[] = [$link, $path];
            }

            if (preg_match('~</?[a-z][a-z0-9]*(\s[^<>]*)?/?>~i', $value, $tag) === 1) {
                $this->warn($path, 'html', __('HTML is shown as it is typed. For bold write **text**, for italic *text*, and for a link [text](/path).'), $tag[0]);
            }
        }

        if (is_string($value) && ($schema->format ?? null) === 'image') {
            $this->images[] = [$value, $path];
        }

        foreach (is_array($value) || $value instanceof stdClass ? (array) $value : [] as $name => $item) {
            $place = $isInside ? $path : "$path/$name";

            // Of a markup block the name can be any.
            if (is_string($item) && ($name === 'href' || ($value instanceof stdClass && ($schema->properties->{$name}->role ?? null) === 'link'))) {
                $this->links[] = [$item, $place];
            } elseif ($name === 'alt' && is_string($item) && trim($item) === '') {
                $this->emptyAlts[] = $place;
            } else {
                $this->readTexts($item, is_array($value) ? $schema?->items : $schema->properties->{$name} ?? null, $place, $isInside);
            }
        }
    }

    private function follow(string $link, string $path, ?string $page): void
    {
        if (preg_match('~^(/[^?#]*)(?:\?[^#]*)?#(.+)$~', $link, $parts) !== 1) {
            return;
        }

        [, $target, $anchor] = $parts;

        if (($this->anchors[$anchor] ?? false) && ($page === null || $target === $page)) {
            return;
        }

        if ($target !== $page) {
            $linked = Page::query()->firstWhere('path', $target);

            // A page that is not there yet, a route of the application, or blocks that cannot be expanded: nothing to say.
            if ($linked === null || (new PageValidator($this->registry))->check($linked->blocks) !== []) {
                return;
            }

            $other = new self($this->registry->revealed());
            array_map(fn (stdClass $block) => $other->visit($block, ''), app(SiteFrame::class)->dress($linked));

            if ($other->anchors[$anchor] ?? false) {
                return;
            }
        }

        $this->warn($path, 'anchor', __('No block of the page ":page" has the anchor ":anchor", so the link opens the page at its top. Put what it leads to in a core/box with "anchor": ":anchor", or give that name to a part of a markup block, and not inside a core/dialog, which no link opens.', ['page' => $target, 'anchor' => $anchor]), $link);
    }

    private function warn(string $path, string $rule, string $message, mixed $found): void
    {
        $this->warnings[] = new Violation('page', $path, $rule, $message, $found);
    }
}
