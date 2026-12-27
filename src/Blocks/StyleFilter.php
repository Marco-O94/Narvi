<?php

namespace Narvi\Core\Blocks;

/**
 * Reads the "style" of a markup block by the structure of CSS and writes it again from what it understood: whatever is not on the lists is
 * refused, so nothing reaches a page that this class did not read. Only MarkupFilter uses it.
 *
 * In the result {{name}} stands for the id "name" of one use of the block, {{}} for that of the element around it, and url({{$name}}) for the image
 * of a prop: resources/js/blocks/markup.tsx fills them in.
 */
final class StyleFilter
{
    /** The variables of the theme, from resources/css/app.css. A block reads them and never sets one: the blocks inside it read them too. */
    public const array THEME = [
        'background', 'foreground', 'card', 'card-foreground', 'primary', 'primary-hover', 'primary-foreground', 'highlight',
        'secondary', 'secondary-foreground', 'muted', 'muted-foreground', 'accent', 'accent-foreground', 'danger', 'danger-soft',
        'success', 'success-soft', 'warning', 'warning-soft', 'border', 'input', 'ring', 'corner-sm', 'corner-md', 'corner-lg', 'density',
        'font-sans', 'heading-font', 'card-shadow', 'raised-shadow', 'texture',
    ];

    /** All of these hold inside the element that they are written for, which the block cuts off. */
    private const string PROPERTIES = '~^(?:all|display|position|visibility|float|clear|box-sizing|z-index|isolation|aspect-ratio|opacity|color|cursor|content|quotes|order|gap|resize'
        .'|top|right|bottom|left|inset(?:-[a-z-]+)?|(?:min-|max-)?(?:width|height|inline-size|block-size)|(?:margin|padding|border|outline|background)(?:-[a-z-]+)?|box-(?:shadow|decoration-break)'
        .'|overflow(?:-[a-z-]+)?|clip-path|(?:-webkit-)?mask(?:-[a-z-]+)?|transform(?:-[a-z]+)?|translate|rotate|scale|perspective(?:-origin)?|backface-visibility'
        .'|filter|(?:-webkit-)?backdrop-filter|mix-blend-mode|object-(?:fit|position|view-box)|image-(?:rendering|orientation)|shape-(?:outside|margin|image-threshold|rendering)|corner(?:-[a-z-]+)?-shape|offset(?:-(?:path|distance|rotate|anchor|position))?'
        .'|flex(?:-[a-z]+)?|grid(?:-[a-z-]+)?|(?:align|justify|place)-(?:items|content|self)|(?:row|column)-gap|columns|column-(?:count|width|fill|span|rule(?:-[a-z]+)?)|break-(?:before|after|inside)|orphans|widows'
        .'|font(?:-[a-z-]+)?|line-height|line-(?:clamp|break)|letter-spacing|word-(?:spacing|break)|white-space(?:-collapse)?|(?:-webkit-)?hyphens|hanging-punctuation|text-[a-z-]+|vertical-align|writing-mode|tab-size|initial-letter|ruby-[a-z]+|list-style(?:-type|-position)?'
        .'|table-layout|border-(?:collapse|spacing)|caption-side|empty-cells|pointer-events|(?:-webkit-)?(?:user-select|appearance|print-color-adjust)|accent-color|caret-color|color-scheme|forced-color-adjust'
        .'|-webkit-(?:text-fill-color|text-stroke(?:-width|-color)?|line-clamp|box-orient|box-decoration-break|background-clip|font-smoothing|tap-highlight-color|text-size-adjust|overflow-scrolling)|-moz-osx-font-smoothing'
        .'|scroll-(?:behavior|margin|padding|snap)(?:-[a-z-]+)?|scrollbar-(?:width|color|gutter)|overscroll-behavior(?:-[a-z]+)?|touch-action|will-change|contain(?:-intrinsic-[a-z-]+)?|content-visibility|container(?:-(?:type|name))?|counter-(?:reset|increment|set)'
        .'|transition(?:-(?:property|duration|delay|timing-function|behavior))?|interpolate-size|animation(?:-(?:name|duration|delay|timing-function|iteration-count|direction|fill-mode|play-state|composition|timeline|range(?:-start|-end)?))?'
        .'|fill(?:-(?:opacity|rule))?|stroke(?:-[a-z]+)?|stop-(?:color|opacity)|paint-order|marker(?:-(?:start|mid|end))?|dominant-baseline|alignment-baseline|baseline-shift|vector-effect|clip-rule|cx|cy|r|rx|ry|x|y|d)$~D';

    /** What is left out on purpose, and why. For any other nobody asked yet. */
    private const array REFUSED = [
        '~^(?:direction|unicode-bidi)$~' => 'The direction of the text is that of the page, and this one would also turn the blocks in a slot. Align with "text-align" and "justify-content".',
        '~^(?:timeline-|scroll-timeline|view-timeline)~' => 'It gives a name that holds in the whole page, where another block can have the same. Without a name: "animation-timeline: scroll(root)" follows the page, and "view()" the element itself.',
        '~^(?:anchor-|position-)~' => 'It gives or takes a name that holds in the whole page, where another block can have the same. Place the element with "position: absolute" in one with "position: relative".',
        '~^view-transition-~' => 'It gives a name that holds in the whole page, where another block can have the same.',
        '~^zoom$~' => 'It would also enlarge the blocks in a slot. Use "scale", or other sizes.',
        '~^field-sizing$~' => 'A markup block has no fields.',
        '~^(?:behavior|-moz-binding)$~' => 'It runs code.',
    ];

    /** The properties that take the image of a prop, as a background, a mask, a border or the shape of the text around it. */
    private const string PICTURES = '~^(?:background(?:-image)?|(?:-webkit-)?mask(?:-image)?|border-image(?:-source)?|shape-outside)$~D';

    /** What stops with the page by a rule with "!important" of resources/css/app.css, which another one could beat. "all" sets them too. */
    private const string STOPPED = '~^(?:all|animation|transition|scroll-behavior)~';

    /** None can read a file, an attribute or another element. "url(#name)" and "url({{name}})" are read apart. */
    private const string FUNCTIONS = '~^(?:var|env|calc|calc-size|min|max|clamp|round|mod|rem|abs|sign|sin|cos|tan|asin|acos|atan|atan2|pow|sqrt|hypot|log|exp'
        .'|rgba?|hsla?|hwb|lab|lch|oklab|oklch|color|color-mix|contrast-color|light-dark|(?:repeating-)?(?:linear|radial|conic)-gradient'
        .'|translate(?:x|y|z|3d)?|rotate(?:x|y|z|3d)?|scale(?:x|y|z|3d)?|skew(?:x|y)?|matrix(?:3d)?|perspective'
        .'|blur|brightness|contrast|drop-shadow|grayscale|hue-rotate|invert|opacity|saturate|sepia'
        .'|circle|ellipse|inset|polygon|path|shape|rect|xywh|ray|superellipse|cubic-bezier|steps|linear|minmax|repeat|fit-content|counters?|scroll|view)$~D';

    /** What a string with letters is for in these. In any other it could be a text that people read, and nobody could translate it. */
    private const array NAMES = ['font', 'font-family', 'font-feature-settings', 'font-variation-settings', 'grid', 'grid-template', 'grid-template-areas'];

    private const string PSEUDO = '~^(?:hover|active|focus|focus-visible|focus-within|link|any-link|visited|target|open|first-child|last-child|only-child|first-of-type|last-of-type|only-of-type|empty|before|after|marker|first-letter|first-line|selection'
        .'|details-content|-webkit-details-marker|-webkit-scrollbar(?:-(?:thumb|track|track-piece|button|corner))?)$~D';

    /** What a selector asks of an attribute: the states that a press changes, and the language. */
    private const string ATTRIBUTES = '~^(?:open|aria-expanded|lang)$~D';

    /** What @scope does not stop at the slot, because it is drawn on the lines of the blocks in it and not inherited. */
    private const string PAST_THE_SLOT = '~^(?:first-letter|first-line|selection|text-(?:decoration|box)(?:-[a-z-]+)?)$~D';

    private const string PSEUDO_FUNCTIONS = '~^(?:not|is|where|has|lang|nth-child|nth-last-child|nth-of-type|nth-last-of-type)$~D';

    private const string ANIMATION = '~^(?:none|initial|inherit|unset|revert|revert-layer|infinite|normal|reverse|alternate|alternate-reverse|forwards|backwards|both|running|paused|linear|ease|ease-in|ease-out|ease-in-out|step-start|step-end|start|end|jump-start|jump-end|jump-none|jump-both)$~D';

    private const string TOKEN = <<<'REGEX'
        ~\G(?:
            (?:\s++|/\*.*?\*/)++                                     (*MARK:space)
            | (?:"[^"\\\r\n\f<{}]*"|'[^'\\\r\n\f<{}]*')             (*MARK:string)
            | url\(\s*(["']?)\#([a-z][\w-]*)\1\s*\)                 (*MARK:reference)
            | url\(\s*(["']?)\{\{\s*([a-z]\w*)\s*\}\}\3\s*\)         (*MARK:image)
            | !\s*+important\b                                      (*MARK:important)
            | [+-]?(?:\d*\.)?\d+(?:e[+-]?\d+)?(?:%|[a-z]+)?         (*MARK:number)
            | (?:-?[a-z_][\w-]*)\(                                  (*MARK:function)
            | @[a-z-]+                                              (*MARK:at)
            | \#[\w-]+                                              (*MARK:hash)
            | (?:--[\w-]+|-?[a-z_][\w-]*)                           (*MARK:name)
            | (?:[{}()\[\]:;,.>+\~*=<&-]|/(?!\*))                    (*MARK:sign)
        )~xsi
        REGEX;

    /** @var array<string, Violation> by what is wrong */
    public array $violations = [];

    /** @var array<string, true> the ids of the block that the style names */
    public array $ids = [];

    /** @var array<string, true> the props whose image the style shows */
    public array $images = [];

    /** Whether something mixes its colours with what is under the block, so that the block cannot be drawn apart from the page. */
    public bool $blends = false;

    /** @var list<array{list<array{tag: string|null, classes: list<string>, ids: list<string>}>, Violation}> what would reach the blocks in a slot, if one of these elements holds it */
    private array $reaching = [];

    /** @var list<array{tag: string|null, classes: list<string>, ids: list<string>}> what the rule that is read is for */
    private array $subjects = [];

    /** @var list<string> the values of "z-index" that a block without a layer of its own cannot have */
    private array $high = [];

    /** @var list<array{string, string}> the kind and the text of each token */
    private array $tokens = [];

    private int $at = 0;

    /** What the rules say of the height of an image. */
    public readonly ImageFrame $frame;

    /** @var string|null the condition of the @media around the rule that is read, "" without one, null inside anything else */
    private ?string $condition = '';

    /** @var array<string, true> */
    private array $variables = [];

    /** @var array<string, true> */
    private array $keyframes = [];

    /** @var array<string, true> */
    private array $containers = [];

    /** @var string in front of every name that would hold in the whole page */
    private readonly string $prefix;

    /**
     * @param  bool  $holdsBlocks  whether a page puts blocks in the slot of this one
     */
    public function __construct(string $type, private readonly bool $holdsBlocks)
    {
        // Of a type only the "/" is not part of a name, and none has a "_", so no two types get the same.
        $this->prefix = str_replace('/', '_', $type).'_';
        $this->frame = new ImageFrame;
    }

    /**
     * The whole style, which reaches only what is inside one use of the block, and not the blocks that a page puts in it. '' when it says nothing.
     */
    public function sheet(string $css): string
    {
        $this->tokens = $this->tokens($css);

        foreach ($this->tokens as $index => [$kind, $text]) {
            if ($kind === 'name' && str_starts_with($text, '--') && $this->next($index + 1) === ':') {
                $this->variables[$text] = true;
            } elseif ($kind === 'at' && strtolower($text) === '@keyframes') {
                $this->keyframes[$this->next($index + 1) ?? ''] = true;
            } elseif ($kind === 'name' && in_array(strtolower($text), ['container', 'container-name'], true) && $this->next($index + 1) === ':') {
                for ($at = $index + 1; ! in_array($this->tokens[$at][1] ?? ';', ['/', ';', '}'], true); $at++) {
                    $this->containers += $this->tokens[$at][0] === 'name' ? [$this->tokens[$at][1] => true] : [];
                }
            }
        }

        $moving = '';
        $rules = $this->rules($moving);

        foreach ($this->blends ? $this->high : [] as $value) {
            $this->note(self::violation('A block with "mix-blend-mode" is no layer of its own, so that it can melt into the page. Its "z-index" is a number from -9 to 9: a higher one could cover the menu of another block.', $value));
        }

        // A selector in @scope is for what is inside the element that it names, and never for that one.
        return ($rules === '' ? '' : "@scope (#{{}}) to ([data-markup-slot]){{$rules}}").$moving;
    }

    /**
     * Refuse what would also change the blocks in a slot, now that the elements around it are known.
     *
     * @param  list<array{tag: string, classes: list<string>, id: string|null}>  $around
     */
    public function keepOut(array $around): void
    {
        foreach ($this->reaching as [$subjects, $violation]) {
            if (array_any($around, fn (array $element): bool => array_any($subjects, fn (array $subject): bool => in_array($subject['tag'], [null, $element['tag']], true)
                && array_diff($subject['classes'], $element['classes']) === []
                && array_diff($subject['ids'], [$element['id']]) === []))) {
                $this->note($violation);
            }
        }
    }

    /**
     * The value of an attribute that takes one of CSS, such as "fill".
     *
     * @throws InvalidBlock
     */
    public function attribute(string $name, string $value): string
    {
        // Of an attribute the caller says what is wrong.
        $noted = $this->violations;
        [$this->tokens, $this->at] = [$this->tokens($value), 0];
        $wrong = array_diff_key($this->violations, $noted);
        $this->violations = $noted;

        return $wrong === [] ? $this->value($name, $this->until([null])) : throw new InvalidBlock('', array_values($wrong));
    }

    /**
     * Whether a text written in the block, and not in a prop, says nothing in any language.
     */
    public static function isWordless(string $text): bool
    {
        // Of the other symbols not the letters in a circle or a square, which could write a word.
        return preg_match('~[{}]|[^\s\p{Z}\p{Nd}\p{No}\p{P}\p{Sm}\p{Sc}\p{So}\x{FE0E}\x{FE0F}]|[\x{249C}-\x{24E9}\x{3200}-\x{33FF}\x{1F100}-\x{1F2FF}]~u', $text) === 0;
    }

    /**
     * @return list<array{string, string}>
     */
    private function tokens(string $css): array
    {
        $tokens = [];

        for ($at = 0; $at < strlen($css); $at += strlen($match[0])) {
            if (preg_match(self::TOKEN, $css, $match, 0, $at) !== 1) {
                $this->note(self::violation('The style cannot be read from here. It has no backslash, no address of a file, and no string with "<", "{" or "}".', mb_strcut($css, $at, 60)));
                // Go on after it, to report the rest too.
                $match = [substr($css, $at, max(1, strcspn($css, ';}', $at))), 'MARK' => 'unread'];
            }

            $tokens[] = match ($match['MARK']) {
                // A comment is a space, as in CSS, and never comes back.
                'space' => ['space', ' '],
                'reference' => ['reference', $match[2]],
                'image' => ['image', $match[4]],
                'function' => ['function', substr($match[0], 0, -1)],
                default => [$match['MARK'], $match[0]],
            };
        }

        return $tokens;
    }

    /**
     * Rules up to the end, or up to the "}" of the rule around them.
     */
    private function rules(string &$moving, bool $isInside = false): string
    {
        $css = '';

        while (($token = $this->tokens[$this->at] ?? null) !== null) {
            if ($token[0] === 'space') {
                $this->at++;
            } elseif ($isInside && $token[1] === '}') {
                $this->at++;

                return $css;
            } else {
                try {
                    $css .= $this->rule($token, $moving, $isInside);
                } catch (InvalidBlock $exception) {
                    $this->note(...$exception->violations);

                    if (! $this->skip() && $isInside) {
                        return $css;
                    }
                }
            }
        }

        if ($isInside) {
            $this->note(self::violation('A "}" is missing at the end of the style.', null));
        }

        return $css;
    }

    /**
     * @param  array{string, string}  $token  the first one
     *
     * @throws InvalidBlock after a token of which skip() can go on
     */
    private function rule(array $token, string &$moving, bool $isInside): string
    {
        if ($token[0] !== 'at') {
            $this->subjects = [];
            $selector = $this->attempt($this->selector(...), $written = $this->until(['{']));
            $declarations = $this->declarations();

            if ($this->condition !== null) {
                $this->frame->add($this->condition, self::text($written), $declarations);
            }

            return "$selector{".$declarations.'}';
        }

        $this->at++;
        $name = strtolower($token[1]);
        $prelude = $this->until(['{', ';']);

        if ($name === '@keyframes' && ! $isInside) {
            // Any element can move so.
            $this->subjects = [['tag' => null, 'classes' => [], 'ids' => []]];
            $moving .= $this->keyframes($prelude);

            return '';
        }

        if (in_array($name, ['@media', '@container', '@supports', '@starting-style'], true)) {
            $condition = $this->attempt(fn (array $tokens): string => $this->condition($name, $tokens), $prelude);

            $around = $this->condition;
            $this->condition = $name === '@media' && $around === '' ? $condition : null;
            $rules = $this->rules($moving, isInside: true);
            $this->condition = $around;

            return trim("$name $condition").'{'.$rules.'}';
        }

        self::refuse('A style has only the rules @media, @container, @supports and @starting-style, and @keyframes outside of them. '.match ($name) {
            '@font-face', '@import' => 'It loads no file: the fonts are those of the theme and those that a device has.',
            '@layer', '@property', '@counter-style', '@view-transition', '@page', '@keyframes' => 'The name or the effect of this one holds in the whole page.',
            default => 'Leave this one out.',
        }, $token[1]);
    }

    /**
     * Go on after a token that is refused: past the block in "{" and "}" that it opens, or past the end of its declaration.
     *
     * @return bool false at the end of the rules or of the declarations around it
     */
    private function skip(): bool
    {
        $depth = 0;

        for ($this->at--; ($text = $this->tokens[$this->at++][1] ?? null) !== null;) {
            if ($text === '{') {
                $depth++;
            } elseif ($text === '}' && --$depth <= 0) {
                return $depth === 0;
            } elseif ($text === ';' && $depth === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{string, string}>  $prelude
     */
    private function keyframes(array $prelude): string
    {
        $name = trim(self::text($prelude));

        if (preg_match('~^[a-z_][\w-]*$~Di', $name) !== 1 || preg_match(self::ANIMATION, strtolower($name)) === 1) {
            $this->note(self::violation('The name of @keyframes is one word that means nothing else in "animation".', $name));
        }

        $css = '';

        while (($token = $this->next($this->at)) !== '}') {
            try {
                $steps = str_replace(' ', '', self::text($this->until(['{'])));

                if ($token === null || preg_match('~^(?:(?:from|to|[\d.]+%)(?:,|$))+$~Di', $steps) !== 1) {
                    self::refuse('In @keyframes each step is "from", "to" or a percentage.', $steps);
                }
            } catch (InvalidBlock $exception) {
                $this->note(...$exception->violations);

                if (! $this->skip()) {
                    return '';
                }

                continue;
            }

            $css .= "$steps{".$this->declarations(isStep: true).'}';
        }

        $this->until(['}']);

        return "@keyframes $this->prefix$name{{$css}}";
    }

    /**
     * What is between "{" and "}", which it reads too.
     *
     * @param  bool  $isStep  of a movement
     */
    private function declarations(bool $isStep = false): string
    {
        $css = '';

        while (true) {
            try {
                $tokens = $this->until([';', '}']);
            } catch (InvalidBlock $exception) {
                $this->note(...$exception->violations);

                if (! $this->skip()) {
                    return $css;
                }

                continue;
            }

            $css .= $this->attempt(fn (array $tokens): string => $this->declaration($tokens, $isStep), $tokens);

            if ($this->tokens[$this->at - 1][1] === '}') {
                return $css;
            }
        }
    }

    /**
     * @param  list<array{string, string}>  $tokens
     */
    private function declaration(array $tokens, bool $isStep): string
    {
        // Said already.
        if (in_array('unread', array_column($tokens, 0), true)) {
            return '';
        }

        $tokens = self::trimmed($tokens);

        if ($tokens === []) {
            return '';
        }

        [$kind, $name] = array_shift($tokens);
        $tokens = self::trimmed($tokens);

        if ($kind !== 'name' || (array_shift($tokens)[1] ?? null) !== ':') {
            self::refuse('Here a style has "property: value".', $name);
        }

        if (str_starts_with($name, '--')) {
            if (in_array(substr($name, 2), self::THEME, true)) {
                self::refuse('A block does not change a variable of the theme. Choose another name.', $name);
            }
        } elseif (preg_match(self::PROPERTIES, $name = strtolower($name)) !== 1) {
            self::refuse('A markup block cannot set this property. '.(array_find(self::REFUSED, fn (string $why, string $names): bool => preg_match($names, $name) === 1) ?? 'Leave it out, and reach the look with others.'), $name);
        }

        $important = '';
        $tokens = self::trimmed($tokens, atEnd: true);

        if (($tokens[count($tokens) - 1][0] ?? null) === 'important') {
            array_pop($tokens);
            $important = '!important';

            if ($isStep || preg_match(self::STOPPED, $name) === 1) {
                self::refuse($isStep ? 'A browser leaves out what is "!important" in a step of a movement.' : 'What moves has no "!important": the visitor who stops the page, or asked for less movement, comes first.', "$name: ... !important");
            }
        }

        $value = trim($this->value($name, $tokens));

        if ($value === '') {
            self::refuse('Here a style has "property: value".', $name);
        }

        if (strtolower($value) !== 'none') {
            $this->checkReach($name, $name);
        }

        if ($name === 'mix-blend-mode' && strtolower($value) !== 'normal') {
            $this->blends = true;
        } elseif ($name === 'z-index' && preg_match('~^(?:auto|-?\d)$~Di', $value) !== 1) {
            $this->high[] = $value;
        }

        return (str_starts_with($name, '--') ? $this->variable($name) : $name).":$value$important;"
            // What follows the scroll has no end to stop at: it goes back to where it is without the movement. See "[data-markup]" in resources/css/app.css.
            .($name === 'animation-timeline' ? 'animation-fill-mode:var(--markup-fill, both);' : '');
    }

    /**
     * @param  list<array{string, string}>  $tokens
     * @return list<array{string, string}>
     */
    private static function trimmed(array $tokens, bool $atEnd = false): array
    {
        while (($tokens[$atEnd ? count($tokens) - 1 : 0][0] ?? null) === 'space') {
            $atEnd ? array_pop($tokens) : array_shift($tokens);
        }

        return $tokens;
    }

    /**
     * @param  string  $name  of a property or a pseudo-element, in small letters
     */
    private function checkReach(string $name, string $found): void
    {
        if ($this->holdsBlocks && preg_match(self::PAST_THE_SLOT, $name) === 1) {
            $this->reaching[] = [$this->subjects, self::violation('On an element around a <slot></slot> this would also change the blocks in it. Leave it out, or write it for an element that does not hold the slot.', $found)];
        }
    }

    /**
     * @param  list<array{string, string}>  $tokens
     */
    private function value(string $name, array $tokens): string
    {
        $css = '';
        // Also in a wrong place: the block does show the prop.
        $this->images += array_fill_keys(array_column(array_filter($tokens, fn (array $token): bool => $token[0] === 'image'), 1), true);
        $isNaming = in_array($name, ['container', 'container-name'], true);

        foreach ($tokens as $index => [$kind, $text]) {
            $isNaming = $isNaming && $text !== '/';
            $css .= match (true) {
                $kind === 'space', $kind === 'number' => $text,
                $kind === 'string' => self::isWordless(substr($text, 1, -1)) || in_array($name, self::NAMES, true) || (strtolower($tokens[$index - 1][1] ?? '') === 'path' && preg_match('~^[mzlhvcsqtae\d\s.,+-]*$~Di', substr($text, 1, -1)) === 1)
                    ? $text
                    : self::refuse('A text that people read is a prop, and never part of the style.', $text),
                $kind === 'hash' => ctype_xdigit(substr($text, 1)) ? $text : self::refuse('This is not a colour.', $text),
                $kind === 'reference' => 'url('.$this->id($text).')',
                $kind === 'image' => preg_match(self::PICTURES, $name) === 1 ? "url({{\$$text}})" : self::refuse('The image of a prop is a background, a mask, the image of a border or a "shape-outside".', $name),
                $kind === 'function' => preg_match(self::FUNCTIONS, strtolower($text)) === 1 ? "$text(" : self::refuse(match (strtolower($text)) {
                    'url', 'src', 'image', 'image-set', '-webkit-image-set', 'cross-fade' => 'An image is a prop, and no address is written: url({{name}}), with a prop as "src" of core/image, or url(#id) for a part of this block.',
                    'attr' => 'A style does not read the markup. Write the value, or choose a class with a prop.',
                    default => 'A markup block cannot use this function of CSS. A value has colours, gradients, calculations, transforms, filters, shapes, var() of the theme, url({{name}}) of a prop and url(#id) of this block.',
                }, "$text()"),
                $kind === 'name' && str_starts_with($text, '--') => $this->variable($text, hasFallback: $this->isBefore($tokens, $index, ',')),
                $kind === 'name' && in_array($name, ['animation', 'animation-name'], true) => $this->animation($text),
                $kind === 'name' && $isNaming && strtolower($text) !== 'none' => $this->prefix.$text,
                $kind === 'name', $kind === 'sign' && str_contains(',/()[]+-*', $text) => $text,
                default => self::refuse('This cannot be in a value.', $kind === 'important' ? '!important' : $text),
            };
        }

        // Also not from a variable, which could hold any other.
        if ($name === 'position' && ! in_array(strtolower(trim($css)), ['static', 'relative', 'absolute', 'sticky'], true)) {
            self::refuse('The position is "static", "relative", "absolute" or "sticky": a block does not leave its place.', trim($css));
        }

        if ($name === 'touch-action' && preg_match('~^(?:auto|manipulation|(?=.*\bpan-y\b|.*\bpan-up\b.*\bpan-down\b|.*\bpan-down\b.*\bpan-up\b)[a-z\s-]+)$~Di', trim($css)) !== 1) {
            self::refuse('Here "touch-action" lets a finger move the page up and down, such as "pan-y pinch-zoom", or nobody could get past the block.', trim($css));
        }

        // Of the short form the second value is the one from top to bottom, or the only one.
        if (str_starts_with($name, 'overscroll-behavior') && $name !== 'overscroll-behavior-x' && preg_match('~^(?:[a-z]+\s+)?auto$~Di', trim($css)) !== 1) {
            self::refuse('Here the page goes on when a part with a scroll bar of its own is at its end, or the wheel could not get past the block. For a row use "overscroll-behavior-x".', trim($css));
        }

        return $css;
    }

    /**
     * @param  list<array{string, string}>  $tokens
     */
    private function isBefore(array $tokens, int $index, string $sign): bool
    {
        return (self::trimmed(array_slice($tokens, $index + 1))[0][1] ?? null) === $sign;
    }

    private function variable(string $name, bool $hasFallback = false): string
    {
        return match (true) {
            in_array(substr($name, 2), self::THEME, true) => $name,
            isset($this->variables[$name]) || $hasFallback => "--$this->prefix".substr($name, 2),
            default => self::refuse(sprintf('This variable is not one of the theme, and the style does not set it. Set it in the style, or use one of the theme: %s.', '--'.implode(', --', self::THEME)), $name),
        };
    }

    private function animation(string $name): string
    {
        return match (true) {
            isset($this->keyframes[$name]) => $this->prefix.$name,
            preg_match(self::ANIMATION, strtolower($name)) === 1 => $name,
            default => self::refuse('The style has no @keyframes with this name.', $name),
        };
    }

    private function id(string $id): string
    {
        $this->ids[$id] = true;

        return "#{{{$id}}}";
    }

    /**
     * @param  list<array{string, string}>  $tokens
     */
    private function selector(array $tokens): string
    {
        $css = '';
        $refused = 'A markup block cannot use this in a selector. It takes elements, classes, ids, states such as :hover, :first-child and ::before, and [open], [aria-expanded="true"] and [lang="ja"].';

        if (in_array('unread', array_column($tokens, 0), true)) {
            return '';
        }

        $this->subjects = self::subjects($tokens);

        for ($at = 0; $at < count($tokens); $at++) {
            [$kind, $text] = $tokens[$at];
            [$after, $name] = $tokens[$at + 1] ?? [null, ''];

            if ($text === ':') {
                $colons = $name === ':' ? '::' : ':';
                $at += strlen($colons);
                [$after, $name] = $tokens[$at] ?? [null, ''];
                $this->checkReach(strtolower($name), $colons.$name);
                $css .= match (true) {
                    $after === 'name' && preg_match(self::PSEUDO, strtolower($name)) === 1 => $colons.$name,
                    $after === 'function' && preg_match(self::PSEUDO_FUNCTIONS, strtolower($name)) === 1 => "$colons$name(",
                    default => self::refuse(in_array(strtolower($name), ['root', 'host', 'scope', 'backdrop'], true) ? 'A style ends with its block. What is for all of it goes in a class of its outermost element.' : $refused, $colons.$name),
                };
            } elseif ($text === '.' && $after === 'name') {
                // As the browser writes the classes of a markup block, so that none is one of the site.
                $css .= "._$name";
                $at++;
            } elseif ($text === '[' && $after === 'name' && preg_match(self::ATTRIBUTES, $name) === 1) {
                $end = array_find_key(array_slice($tokens, $at, preserve_keys: true), fn (array $token): bool => $token[1] === ']') ?? $at;
                $asked = self::text(array_slice($tokens, $at, $end - $at + 1));
                $css .= preg_match('~^\[[a-z-]+(?:=(?:"[\w-]+"|\'[\w-]+\'|[a-z][\w-]*))?\]$~Di', $asked) === 1 ? $asked : self::refuse($refused, $asked);
                $at = $end;
            } else {
                $css .= match (true) {
                    $kind === 'name' && in_array(strtolower($text), ['html', 'body'], true) => self::refuse('A style ends with its block. What is for all of it goes in a class of its outermost element.', $text),
                    $kind === 'hash' => $this->id(substr($text, 1)),
                    $kind === 'space', $kind === 'name', $kind === 'number', $kind === 'sign' && str_contains('*>+~,)', $text) => $text,
                    default => self::refuse($refused, $text),
                };
            }
        }

        $css = trim($css);

        // A browser would drop the whole rule. In @scope a selector can start with a combinator.
        if (preg_match('~^(?:$|,)|[(,]\s*[,)]|[,>+\~]\s*(?:$|[,)>+\~])~D', $css) === 1) {
            self::refuse('This selector is not finished.', $css);
        }

        return $css;
    }

    /**
     * What each selector of a list is for: the element after its last combinator. What is in a function such as :not() counts for nothing, so one can
     * seem to be for more elements than it is, and never for fewer.
     *
     * @param  list<array{string, string}>  $tokens
     * @return list<array{tag: string|null, classes: list<string>, ids: list<string>}>
     */
    private static function subjects(array $tokens): array
    {
        $any = ['tag' => null, 'classes' => [], 'ids' => []];
        $subjects = [$any];
        $depth = 0;
        $isNext = false;

        foreach ($tokens as $index => [$kind, $text]) {
            $before = $tokens[$index - 1][1] ?? null;
            $depth += (int) ($kind === 'function' || $text === '[') - (int) ($text === ')' || $text === ']');

            if ($depth > 0) {
                continue;
            }

            if ($text === ',') {
                $subjects[] = $any;
                $isNext = false;
            } elseif ($kind === 'space' || in_array($text, ['>', '+', '~'], true)) {
                $isNext = true;
            } else {
                $last = count($subjects) - 1;
                $subjects[$last] = $isNext ? $any : $subjects[$last];
                $isNext = false;

                if ($kind === 'hash') {
                    $subjects[$last]['ids'][] = substr($text, 1);
                } elseif ($kind === 'name' && $before === '.') {
                    $subjects[$last]['classes'][] = $text;
                } elseif ($kind === 'name' && $before !== ':') {
                    $subjects[$last]['tag'] = strtolower($text);
                }
            }
        }

        return $subjects;
    }

    /**
     * @param  list<array{string, string}>  $tokens
     */
    private function condition(string $rule, array $tokens): string
    {
        $wrong = 'A condition holds only names, numbers and comparisons, such as (width >= 42rem).';
        $css = '';
        $tokens = self::trimmed($tokens);

        if (in_array('unread', array_column($tokens, 0), true)) {
            return '';
        }

        // The name of an element of the site is not one of the block.
        if ($rule === '@container' && ($tokens[0][0] ?? null) === 'name' && strtolower($tokens[0][1]) !== 'not') {
            [, $name] = array_shift($tokens);
            $css = isset($this->containers[$name]) ? $this->prefix.$name : self::refuse('No "container-name" of this style gives this name.', $name);
        }

        foreach ($tokens as [$kind, $text]) {
            $css .= match (true) {
                in_array($kind, ['space', 'number'], true), $kind === 'name' && ! str_starts_with($text, '--'), $kind === 'sign' && str_contains('():<>=/,', $text) => $text,
                $rule === '@supports' && $kind === 'function' && preg_match(self::FUNCTIONS, strtolower($text)) === 1 => "$text(",
                default => self::refuse($wrong, $text),
            };
        }

        $css = trim($css);

        // A style is written inside a <style> element: nothing in it may read as the end of one.
        if (str_contains($css, '</')) {
            self::refuse($wrong, '</');
        }

        $isWhole = match ($rule) {
            '@starting-style' => $css === '',
            '@media' => $css !== '',
            default => str_contains($css, '('),
        };

        if (! $isWhole) {
            self::refuse($rule === '@starting-style' ? 'Nothing goes between @starting-style and its "{".' : $wrong, $css);
        }

        return $css;
    }

    /**
     * The tokens before the first of these signs, which it reads too. The brackets in them are closed. Null is the end of the text.
     *
     * @param  non-empty-list<string|null>  $ends
     * @return list<array{string, string}>
     */
    private function until(array $ends): array
    {
        $tokens = [];
        $open = [];

        while (true) {
            $token = $this->tokens[$this->at++] ?? null;
            [$kind, $text] = $token ?? [null, null];

            if ($open === [] && in_array($text, $ends, true)) {
                return $tokens;
            }

            if ($token === null || in_array($text, ['{', '}', ';'], true)) {
                self::refuse('The brackets of the style do not match here, or a rule is inside another one. Write each rule on its own: ".a:hover { ... }", and not "&:hover { ... }" inside ".a { ... }".', trim(trim(self::text(array_slice($tokens, 0, 12))).' '.$text));
            }

            if ($kind === 'function' || $text === '(' || $text === '[') {
                $open[] = $text === '[' ? ']' : ')';
            } elseif (($text === ')' || $text === ']') && array_pop($open) !== $text) {
                self::refuse('The brackets of the style do not match here, or a rule is inside another one.', $text);
            }

            $tokens[] = $token;
        }
    }

    /**
     * The text of the first token from here that is not a space.
     */
    private function next(int $at): ?string
    {
        while (($this->tokens[$at][0] ?? null) === 'space') {
            $at++;
        }

        return $this->tokens[$at][1] ?? null;
    }

    /**
     * @param  list<array{string, string}>  $tokens
     */
    private static function text(array $tokens): string
    {
        return implode('', array_map(fn (array $token): string => $token[1].($token[0] === 'function' ? '(' : ''), $tokens));
    }

    /**
     * Go on after a mistake that ends with its own declaration or selector, to report all of them together.
     *
     * @param  callable(list<array{string, string}>): string  $read
     * @param  list<array{string, string}>  $tokens
     */
    private function attempt(callable $read, array $tokens): string
    {
        try {
            return $read($tokens);
        } catch (InvalidBlock $exception) {
            $this->note(...$exception->violations);

            return '';
        }
    }

    private function note(Violation ...$violations): void
    {
        foreach ($violations as $violation) {
            $this->violations[$violation->message.json_encode($violation->found)] ??= $violation;
        }
    }

    private static function violation(string $message, ?string $found): Violation
    {
        return new Violation(BlockLoader::MANIFEST, '/style', 'style', $message, $found);
    }

    /**
     * @throws InvalidBlock
     */
    private static function refuse(string $message, ?string $found): never
    {
        throw new InvalidBlock('', [self::violation($message, $found)]);
    }
}
