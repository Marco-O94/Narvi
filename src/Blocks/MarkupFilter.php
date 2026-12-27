<?php

namespace Narvi\Core\Blocks;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use stdClass;

/**
 * The one gate for the "markup" and the "style" of a block. BlockLoader calls it for every block, so the registry, the Installer and narvi:verify
 * do. It keeps a tree of what schemas/markup.json allows, and refuses the rest: nothing is left out in silence. The browser gets the tree and the
 * style as this class wrote them, and never what the author sent. resources/js/blocks/markup.tsx draws them, by the same lists.
 */
final class MarkupFilter
{
    /** Elements and texts together. */
    public const int MAX_NODES = 1000;

    public const int MAX_DEPTH = 32;

    private const string SVG = 'http://www.w3.org/2000/svg';

    private const array VOID = ['br', 'hr', 'img', 'wbr'];

    /** What can hold any block. In a <p> or a title the browser would close it before the first one. */
    private const array AROUND_SLOT = ['body', 'div', 'section', 'article', 'header', 'nav', 'main', 'aside', 'footer', 'figure', 'blockquote', 'details', 'li', 'dd', 'td'];

    /** What a visitor presses. None is inside another, where a press would have two meanings. */
    private const string PRESSED = 'a, button, summary';

    /** In these a browser drops a space. */
    private const array SPACELESS = ['table', 'thead', 'tbody', 'tfoot', 'tr'];

    private const string PROP = '~\{\{\s*([a-zA-Z]\w*)\s*\}\}~';

    private const string NAME = '~^[a-zA-Z][\w-]*$~D';

    /** The "pattern" of "anchor" in core/box: the name of a place of a page that a link leads to. */
    public const string ANCHOR = '^[a-z][a-z0-9-]*$';

    /** An attribute with its value in quotes. */
    private const string ATTRIBUTE = '\s++[a-zA-Z][a-zA-Z0-9:-]*+(?:\s*+=\s*+(?:"[^"<>]*+"|\'[^\'<>]*+\'))?+';

    /** @var array<string, Violation> by what is wrong, because one mistake can be there a thousand times */
    private array $violations = [];

    /** @var array<string, true> the props that the markup shows */
    private array $shown = [];

    /** @var array<string, true> */
    private array $ids = [];

    /** @var array<string, true> the ids that something refers to */
    private array $wanted = [];

    private int $nodes = 0;

    /** Whether a part of the markup could not be read, so what misses may be there. */
    private bool $isCut = false;

    /** @var list<string> the name of each slot, "" for one without */
    private array $slots = [];

    /** @var list<array{tag: string, classes: list<string>, id: string|null}> the elements around the slots */
    private array $around = [];

    private readonly StyleFilter $style;

    private function __construct(private readonly stdClass $manifest)
    {
        $this->style = new StyleFilter($manifest->type, holdsBlocks: $manifest->children !== []);
    }

    /**
     * @param  stdClass  $manifest  the block.json of a markup block, valid against its schema or at least as BlockLoader::READABLE_MARKUP asks
     * @return array{stdClass, list<Violation>} for the browser, only to use when nothing is wrong: "nodes" and "style", and where there are some "images", the props
     *                                          that the style shows, "slots", the names of the places for blocks, and "blends", for one that mixes its colours with the page
     */
    public static function read(stdClass $manifest): array
    {
        $filter = new self($manifest);
        // First, because the markup reads the variables that it sets.
        $style = $filter->style->sheet($manifest->style ?? '');
        $images = array_map(fn (string $name): ?stdClass => $filter->prop($name, 'image'), array_keys($filter->style->images));
        $nodes = $filter->markup($manifest->markup);
        $filter->style->keepOut($filter->around);

        return [(object) [
            'nodes' => $nodes,
            'style' => $style,
            ...$images === [] ? [] : ['images' => $images],
            ...array_filter($filter->slots) === [] ? [] : ['slots' => $filter->slots],
            ...$filter->style->blends ? ['blends' => true] : [],
        ], [...array_values($filter->violations), ...array_values($filter->style->violations)]];
    }

    /**
     * @return list<string|stdClass>
     */
    private function markup(string $markup): array
    {
        $body = $this->parse($markup);

        if ($body === null) {
            return [];
        }

        // What is left out below was said already.
        $isWhole = $this->violations === [];
        $nodes = $this->children($body, 0);

        foreach ($body->getElementsByTagName('use') as $use) {
            $id = substr((string) $use->getAttribute('href'), 1);
            $shape = preg_match(self::NAME, $id) === 1 ? $body->querySelector("#$id") : null;

            if ($shape?->localName === 'use' || $shape?->querySelector('use') !== null) {
                $this->refuse('element', 'A <use> shows a shape that holds no other <use>.', "#$id");
            }

            // It draws all of it again.
            $this->nodes += $shape?->getElementsByTagName('*')->length ?? 0;
        }

        if ($this->nodes > self::MAX_NODES) {
            $this->refuse('markup', sprintf('The markup has more than %d elements and texts, or they are nested deeper than %d levels.', self::MAX_NODES, self::MAX_DEPTH), $this->nodes);
        }

        if (($this->slots === []) !== ($this->manifest->children === []) || $this->slots !== array_unique($this->slots)) {
            $this->refuse('slot', 'A block that accepts "children" has a <slot></slot>, where they go, and any other has none. With more than one, each has a name of its own, such as <slot name="menu"></slot>.', count($this->slots));
        }

        if (! $isWhole) {
            return $nodes;
        }

        foreach (array_keys(array_diff_key($this->wanted + $this->style->ids, $this->ids)) as $id) {
            $this->refuse('id', 'No element of the markup has this id.', $id);
        }

        foreach (array_keys(array_diff_key(get_object_vars($this->manifest->props->properties), $this->shown)) as $name) {
            $this->refuse('prop', 'The markup does not show this prop. Write {{name}} where it goes, or remove it.', $name);
        }

        return $nodes;
    }

    /**
     * The <body> with the markup in it, or null when the parser of HTML would read something else than what is written.
     */
    private function parse(string $markup): ?Element
    {
        $written = [];
        $closed = 0;
        $whole = '';

        for ($at = 0; $at < strlen($markup); $at += strlen($match[0])) {
            if (preg_match('~\G(?:[^<>]++|(</)[a-zA-Z][a-zA-Z0-9-]*+\s*+>|<([a-zA-Z][a-zA-Z0-9-]*+)((?:'.self::ATTRIBUTE.')*+)\s*+(/?)>)~', $markup, $match, PREG_UNMATCHED_AS_NULL, $at) !== 1) {
                $this->refuse('markup', 'The markup cannot be read from here. It holds elements, with the values of their attributes in quotes, and props, and no comment. Write &lt; and &gt; for the signs.', mb_strcut($markup, $at, 60));
                // Go on after it, to report the rest too.
                $this->isCut = true;
                $length = substr($markup, $at, 4) === '<!--'
                    ? (strpos($markup, '-->', $at) ?: strlen($markup)) + 3 - $at
                    : 1 + strcspn($markup, '<>', $at + 1);
                $match = [substr($markup, $at, $length + (int) (substr($markup, $at + $length, 1) === '>'))];

                continue;
            }

            $whole .= $match[0];

            if ($match[2] !== null) {
                $written[] = [strtolower($match[2]), preg_match_all('~'.self::ATTRIBUTE.'~', (string) $match[3]), $match[4] === '/'];
            }

            $closed += (int) ($match[1] !== null);
        }

        $known = array_map(strtolower(...), ['slot', ...self::lists()->html, ...self::lists()->svg]);

        foreach (array_unique(array_diff(array_column($written, 0), $known)) as $name) {
            $this->refuse('element', sprintf('A markup block cannot have this element. It takes these: %s.', implode(', ', [...self::lists()->html, 'slot', ...self::lists()->svg])), "<$name>");
        }

        $before = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $body = HTMLDocument::createFromString("<!DOCTYPE html><body>$whole", overrideEncoding: 'UTF-8')->body;
        $error = libxml_get_last_error();
        libxml_clear_errors();
        libxml_use_internal_errors($before);

        // The parser moves, adds and drops elements without always saying so: they must be those that are written, in that order.
        $read = [];
        $unclosed = 0;

        foreach ($body?->getElementsByTagName('*') ?? [] as $index => $element) {
            $isEmpty = ($written[$index][2] ?? false) && $element->namespaceURI === self::SVG;
            $isVoid = in_array($element->localName, self::VOID, true);
            $unclosed += (int) ($isEmpty || $isVoid);
            // "<div/>" opens a <div>, whatever it looks like.
            $read[] = [strtolower($element->localName), $element->attributes->length, $isEmpty || ($isVoid && ($written[$index][2] ?? false))];
        }

        if ($body === null || $error !== false || $read !== $written || $closed !== count($written) - $unclosed) {
            // Likely for what was said already.
            if ($this->violations !== []) {
                return null;
            }

            $wrong = array_find_key($written, fn (array $tag, int $index): bool => $tag !== ($read[$index] ?? null));
            $this->refuse('markup', 'A browser would read another structure than the one that is written. Close each element where it ends, also <li> and <p>, write <tbody> in a <table>, no <div> in a <p>, and no attribute twice.', $wrong === null ? null : "<{$written[$wrong][0]}>");

            return null;
        }

        return $body;
    }

    /**
     * @return list<string|stdClass>
     */
    private function children(Node $parent, int $depth): array
    {
        if ($depth > self::MAX_DEPTH) {
            $this->nodes = self::MAX_NODES + 1;
        }

        $nodes = [];

        foreach ($parent->childNodes as $node) {
            // Counted before it is read, so that a large one costs nothing.
            if ($this->nodes > self::MAX_NODES) {
                return [];
            }

            if ($node instanceof Element) {
                $this->nodes++;
                $nodes[] = $this->element($node, $depth);
            } elseif ($node instanceof Text) {
                array_push($nodes, ...$this->text($node));
            }
        }

        return $nodes;
    }

    private function element(Element $element, int $depth): stdClass
    {
        $tag = $element->localName;
        $isDrawing = $element->namespaceURI === self::SVG;
        $lists = self::lists();

        if (! $isDrawing && $tag === 'slot') {
            $name = $element->getAttribute('name');
            $this->slots[] = $name ?? '';

            if ($element->attributes->length > (int) ($name !== null) || $element->hasChildNodes() || preg_match('~^[a-z][a-z0-9-]{0,39}$~D', $name ?? 'a') !== 1) {
                $this->refuse('slot', 'Write <slot></slot>, with nothing in it, or <slot name="menu"></slot>, with a name of lowercase letters, digits and hyphens.', $name);
            }

            if (self::isHidden($element)) {
                $this->refuse('a11y', 'The blocks in the <slot></slot> are for everybody, so nothing around it has aria-hidden="true".', '<slot>');
            }

            for ($around = $element->parentElement; $around !== null && $around->localName !== 'html'; $around = $around->parentElement) {
                if (! in_array($around->localName, self::AROUND_SLOT, true)) {
                    $this->refuse('slot', 'The <slot></slot> cannot be in this element, which does not hold every block. Use a <div>.', "<$around->localName>");
                }

                $this->around[] = ['tag' => $around->localName, 'classes' => $this->classes($around), 'id' => $around->getAttribute('id')];
            }

            return (object) ['slot' => $name ?? true];
        }

        // Said already. What is in it is read all the same, to report the rest too.
        if (! self::isKnown($tag)) {
            return (object) ['tag' => $tag, 'attributes' => new stdClass, 'children' => $this->children($element, $depth + 1)];
        }

        // <title> and <text> are elements of a drawing, and in HTML they are something else.
        if (! in_array($tag, $isDrawing ? $lists->svg : $lists->html, true)) {
            $this->refuse('element', 'This element is only for inside an <svg>.', "<$tag>");
        }

        // The parser of HTML takes any element of HTML in these two, and the browser draws none there.
        if ($element->parentElement?->namespaceURI === self::SVG && in_array($element->parentElement->localName, ['title', 'desc'], true)) {
            $this->refuse('element', 'A <title> and a <desc> of an <svg> hold only text.', "<$tag>");
        }

        $attributes = new stdClass;

        foreach ($element->attributes as $attribute) {
            $name = $attribute->name;
            $kind = $lists->attributes->{$tag}->{$name} ?? ($isDrawing ? $lists->attributes->{'svg *'}->{$name} ?? null : null) ?? $lists->attributes->{'*'}->{$name} ?? null;

            if ($kind === null) {
                $names = [...array_keys((array) ($lists->attributes->{$tag} ?? [])), ...array_keys((array) $lists->attributes->{'*'}), ...$isDrawing ? array_keys((array) $lists->attributes->{'svg *'}) : []];
                $this->refuse('attribute', sprintf('This element cannot have this attribute. It takes these: %s.', implode(', ', $names)), "<$tag $name>");
            } else {
                $attributes->{$name} = $this->attribute($name, $kind, $attribute->value);
            }
        }

        $missing = match ($tag) {
            'img' => $element->hasAttribute('src') && $element->hasAttribute('alt') ? null : 'An <img> has a "src" and an "alt", both a prop. An alt="" is for a decoration.',
            'button' => $element->hasAttribute('action') ? null : 'A <button> has an "action", a prop that says what a press does: <button action="{{open}}">.',
            'image' => $element->hasAttribute('href') ? null : 'An <image> has an "href", a prop as "src" of core/image.',
            'use' => $element->hasAttribute('href') ? null : 'A <use> has an "href", the id of a shape of this block, such as #petal.',
            'details' => $element->firstElementChild?->localName === 'summary' ? null : 'A <details> starts with a <summary>, which opens it.',
            'summary' => $element->parentElement?->localName === 'details' && $element->previousElementSibling === null ? null : 'A <summary> is the first element of a <details>.',
            'main' => $element->parentElement?->closest('main, article, aside, footer, header, nav') === null ? null : 'A <main> is the content of the page, so it is not in another part of it.',
            default => null,
        };

        if ($missing !== null) {
            $this->refuse('attribute', $missing, "<$tag>");
        }

        if ($element->matches(self::PRESSED) && ($around = $element->parentElement?->closest(self::PRESSED)) !== null) {
            $this->refuse('a11y', 'A press does one thing, so nothing that is pressed is inside something else that is.', "<$around->localName> <$tag>");
        }

        if (! $this->isCut && (! $isDrawing || $element->parentElement?->namespaceURI !== self::SVG)) {
            $this->checkName($element);
        }

        $frame = $tag === 'img' ? $this->style->frame->heights($element) : [];

        return (object) ['tag' => $tag, 'attributes' => $attributes, 'children' => $this->children($element, $depth + 1), ...$frame === [] ? [] : ['frame' => $frame]];
    }

    /**
     * The classes that an element can have: of a prop, any of its values.
     *
     * @return list<string>
     */
    private function classes(Element $element): array
    {
        $class = (string) $element->getAttribute('class');

        return preg_match(self::PROP.'D', $class, $match) === 1
            ? $this->manifest->props->properties->{$match[1]}->enum ?? []
            : (preg_split('/\s+/', $class, flags: PREG_SPLIT_NO_EMPTY) ?: []);
    }

    private static function isKnown(string $tag): bool
    {
        return in_array($tag, [...self::lists()->html, ...self::lists()->svg], true);
    }

    /**
     * Who does not see the block hears what a drawing and what is pressed are, or that the drawing says nothing.
     *
     * @param  Element  $element  of HTML, or a whole <svg>
     */
    private function checkName(Element $element): void
    {
        $tag = $element->localName;

        if (self::isHidden($element)) {
            if ($element->matches(self::PRESSED)) {
                $this->refuse('a11y', 'What is pressed in something with aria-hidden="true" takes the focus, and nobody hears what it is. Hide only the decoration in it.', "<$tag>");
            }
        } elseif ($element->matches(self::PRESSED) && ! self::says($element)) {
            $this->refuse('a11y', 'What is pressed says what happens: put a text in it, or an <img> with an "alt", or give it an "aria-label".', "<$tag>");
        } elseif ($element->getAttribute('role') === 'img' && ! self::isNamed($element)) {
            $this->refuse('a11y', 'With role="img" an element has a name: an "aria-label" or an "aria-labelledby", and an <svg> can have a <title>.', "<$tag>");
        } elseif ($tag === 'svg' && ! self::says($element)) {
            $this->refuse('a11y', 'A drawing that says nothing has aria-hidden="true". One that says something has role="img" and an "aria-label".', '<svg>');
        }
    }

    private static function isHidden(Element $element): bool
    {
        return $element->closest('[aria-hidden]') !== null;
    }

    private static function isNamed(Element $element): bool
    {
        return trim($element->getAttribute('aria-label').$element->getAttribute('aria-labelledby').$element->getAttribute('alt')) !== ''
            || ($element->namespaceURI === self::SVG && array_any(iterator_to_array($element->childNodes), fn (Node $node): bool => $node instanceof Element && $node->localName === 'title' && trim((string) $node->textContent) !== ''));
    }

    /**
     * Whether there is something to hear in it.
     */
    private static function says(Node $node): bool
    {
        return $node instanceof Text
            ? trim($node->data) !== ''
            : $node instanceof Element && ! $node->hasAttribute('aria-hidden') && (self::isNamed($node) || array_any(iterator_to_array($node->childNodes), self::says(...)));
    }

    /**
     * @param  string|list<string>  $kind
     */
    private function attribute(string $name, string|array $kind, string $value): string|stdClass|null
    {
        if (preg_match(self::PROP.'D', $value, $match) === 1) {
            if ($match[0] !== $value) {
                return $this->refuse('prop', 'In an attribute a prop is the whole value.', $value);
            }

            return $this->prop($match[1], is_array($kind) ? '' : $kind);
        }

        if (is_array($kind)) {
            return in_array($value, $kind, true) ? $value : $this->refuse('attribute', 'This attribute cannot have this value.', "$name=\"$value\"");
        }

        $names = preg_split('/\s+/', $value, flags: PREG_SPLIT_NO_EMPTY) ?: [];

        if ($kind === 'language') {
            return preg_match('~^([a-z]{2,3})(?:-[a-z0-9]{2,8})*$~Di', $value, $match) === 1 && isset(self::languages()->{strtolower($match[1])})
                ? $value
                : $this->refuse('attribute', 'This is not a language of schemas/languages.json, such as "ja" or "pt-BR".', $value);
        }

        if ($kind === 'value') {
            try {
                return $this->style->attribute($name, $value);
            } catch (InvalidBlock $exception) {
                return $this->refuse('attribute', $exception->violations[0]->message, "$name=\"$value\"");
            }
        }

        if ($kind === 'text') {
            return StyleFilter::isWordless($value) ? $value : $this->refuse('text', 'A text that people read or hear is a prop: write {{name}} in its place.', $value);
        }

        if (in_array($kind, ['address', 'local'], true)) {
            $names = str_starts_with($value, '#') ? [substr($value, 1)] : [];
        }

        if ($names === [] || in_array($kind, ['image', 'action'], true) || ($kind === 'id' && count($names) > 1) || array_any($names, fn (string $one): bool => preg_match(self::NAME, $one) !== 1)) {
            return $this->refuse('attribute', match ($kind) {
                'address', 'image' => 'An address is a prop, such as {{href}}, or for a link the id of an element of this block, such as #part.',
                'action' => 'What a press does is a prop, such as {{open}}.',
                default => 'This attribute cannot have this value.',
            }, "$name=\"$value\"");
        }

        if ($kind === 'id') {
            if (isset($this->ids[$value])) {
                return $this->refuse('id', 'Two elements have this id.', $value);
            }

            $this->ids[$value] = true;
        } elseif ($kind !== 'class') {
            $this->wanted += array_fill_keys($names, true);
        }

        return $value;
    }

    /**
     * A text of the markup as its parts: what is written, which has no words, and the props.
     *
     * @return list<string|stdClass>
     */
    private function text(Text $text): array
    {
        $parent = $text->parentElement;
        $isDrawing = $parent?->namespaceURI === self::SVG;
        $parts = [];

        if ($parent !== null && $parent->localName !== 'body' && ! self::isKnown($parent->localName)) {
            return [];
        }

        if (trim($text->data) === '' && ($isDrawing || in_array($parent?->localName, self::SPACELESS, true))) {
            return [];
        }

        if ($isDrawing && ! in_array($parent->localName, ['text', 'tspan', 'textPath', 'title', 'desc'], true)) {
            $this->refuse('text', 'In an <svg> a text is in a <text>, a <title> or a <desc>.', trim($text->data));

            return [];
        }

        foreach (preg_split(self::PROP, (string) preg_replace('/\s+/u', ' ', $text->data), flags: PREG_SPLIT_DELIM_CAPTURE) ?: [] as $index => $part) {
            if ($index % 2 === 1) {
                $prop = $this->prop($part, 'words');

                if (($prop->format ?? null) === 'inline' && ($isDrawing || $text->parentElement?->closest(self::PRESSED.', [aria-hidden]') !== null)) {
                    $this->refuse('prop', 'A prop with the format "inline" can hold a link, so it is not for here.', $part);
                }

                $parts[] = $prop;
            } elseif (! StyleFilter::isWordless($part)) {
                $this->refuse('text', 'A text that people read or hear is a prop: write {{name}} in its place.', trim($part));
            } elseif ($part !== '') {
                $parts[] = $part;
            }
        }

        $this->nodes += count($parts);

        return array_values(array_filter($parts, fn (string|stdClass|null $part): bool => $part !== null));
    }

    /**
     * A prop where the markup shows it, with what the browser needs to draw it when a page leaves it out.
     *
     * @param  string  $kind  that of the attribute, or "words" for a text
     */
    private function prop(string $name, string $kind): ?stdClass
    {
        $schema = $this->manifest->props->properties->{$name} ?? null;

        if ($schema === null) {
            return $this->refuse('prop', 'The block has no prop with this name.', $name);
        }

        $this->shown[$name] = true;
        $isNumber = in_array($schema->type, ['integer', 'number'], true);
        $isText = $schema->type === 'string' && SchemaValidator::isText($schema);
        $words = 'A text comes from a prop that is a number or a string for people: without "enum", without a "pattern" from ^ to $, and with no "format" but "inline".';

        $wrong = match ($kind) {
            'words' => $isNumber || $isText ? null : $words,
            'text' => $isText && ! isset($schema->format) ? null : 'The text of an attribute comes from a prop that is a string for people, without a "format".',
            'id' => $schema->type === 'string' && ($schema->pattern ?? null) === self::ANCHOR ? null : 'An "id" that is a prop is the name of this place for the links of any page, such as "prices". It has the "pattern" of "anchor" in core/box.',
            'action' => match (true) {
                ($schema->role ?? null) !== 'action' || ! Actions::isSchema($schema) => 'What a press does comes from a prop with the role "action". Copy "action" of core/button.',
                ! in_array($name, $this->manifest->props->required ?? [], true) => 'A button without an action does nothing on a press, so the prop is in "required".',
                default => null,
            },
            'value' => $isNumber ? null : 'This attribute takes a prop that is a number.',
            'class' => $schema->type === 'string' && isset($schema->enum) && ! array_any($schema->enum, fn (mixed $one): bool => ! is_string($one) || preg_match(self::NAME, $one) !== 1) ? null : 'A class comes from a prop with an "enum" of names.',
            'address' => $schema->type === 'string' && ($schema->pattern ?? null) === SchemaValidator::ADDRESS ? null : 'The address of a link comes from a prop with the "pattern" of "href" in core/button.',
            // A default is part of the block, which loads nothing from another address by itself. Any other comes from who writes the page.
            'image' => match (true) {
                $schema->type !== 'string' || ($schema->format ?? null) !== 'image' || ($schema->pattern ?? null) !== SchemaValidator::ADDRESS => 'An image comes from a prop with "format": "image" and the "pattern" of "src" in core/image.',
                is_string($schema->default ?? null) && ! str_starts_with($schema->default, '/') => 'The "default" of an image is a path of this site, such as "/storage/media/...". Upload the image there, or leave the default out.',
                default => null,
            },
            default => 'This attribute takes no prop.',
        };

        if ($wrong !== null) {
            return $this->refuse('prop', $wrong, $name);
        }

        return (object) [
            'prop' => $name,
            ...isset($schema->format) ? ['format' => $schema->format] : [],
            ...isset($schema->default) ? ['default' => $schema->default] : [],
        ];
    }

    private function refuse(string $rule, string $message, mixed $found): null
    {
        $this->violations[$message.json_encode($found)] ??= new Violation(BlockLoader::MANIFEST, '/markup', $rule, $message, $found);

        return null;
    }

    private static function languages(): stdClass
    {
        static $languages = null;

        return $languages ??= json_decode((string) file_get_contents(dirname(__DIR__, 2).'/schemas/languages.json'), flags: JSON_THROW_ON_ERROR);
    }

    /**
     * What the markup can hold, from schemas/markup.json.
     */
    public static function lists(): stdClass
    {
        static $lists = null;

        return $lists ??= json_decode((string) file_get_contents(dirname(__DIR__, 2).'/schemas/markup.json'), flags: JSON_THROW_ON_ERROR);
    }
}
