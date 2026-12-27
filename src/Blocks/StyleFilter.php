<?php

namespace Narvi\Core\Blocks;

/**
 * Reads the "style" of a markup block by the structure of CSS and writes it again from what it understood: whatever is not on the lists is
 * refused, so nothing reaches a page that this class did not read. Only MarkupFilter uses it.
 *
 * In the result {{name}} stands for the id "name" of one use of the block, and {{}} for that of the element around it:
 * resources/js/blocks/markup.tsx fills them in.
 */
final class StyleFilter
{
    /** The variables of the theme, from resources/css/app.css. A block reads them and never sets one: the blocks inside it read them too. */
    public const array THEME = [
        'background', 'foreground', 'card', 'card-foreground', 'primary', 'primary-hover', 'primary-foreground', 'highlight',
        'secondary', 'secondary-foreground', 'muted', 'muted-foreground', 'accent', 'accent-foreground', 'danger', 'danger-soft',
        'success', 'success-soft', 'warning', 'warning-soft', 'border', 'input', 'ring', 'corner-sm', 'corner-md', 'corner-lg', 'density',
        'font-sans', 'heading-font', 'card-shadow', 'raised-shadow',
    ];

    /**
     * Left out on purpose: what gives a name to the whole page (view-transition-name, anchor-name), what changes the queries of the blocks inside
     * (container), what moves by itself and does not stop with the page (animation-timeline), and what sets the direction or the language.
     */
    private const string PROPERTIES = '~^(?:display|position|visibility|float|clear|box-sizing|z-index|isolation|aspect-ratio|opacity|color|cursor|content|order|gap'
        .'|top|right|bottom|left|inset(?:-[a-z-]+)?|(?:min-|max-)?(?:width|height|inline-size|block-size)|(?:margin|padding|border|outline|background)(?:-[a-z-]+)?|box-(?:shadow|decoration-break)'
        .'|overflow(?:-x|-y|-wrap)?|clip-path|(?:-webkit-)?mask(?:-[a-z-]+)?|transform(?:-[a-z]+)?|translate|rotate|scale|perspective(?:-origin)?|backface-visibility'
        .'|filter|(?:-webkit-)?backdrop-filter|mix-blend-mode|object-(?:fit|position)|shape-(?:outside|margin|rendering)|offset(?:-(?:path|distance|rotate|anchor|position))?'
        .'|flex(?:-[a-z]+)?|grid(?:-[a-z-]+)?|(?:align|justify|place)-(?:items|content|self)|(?:row|column)-gap|columns|column-(?:count|width|fill|span|rule(?:-[a-z]+)?)|break-(?:before|after|inside)'
        .'|font(?:-[a-z-]+)?|line-height|letter-spacing|word-(?:spacing|break)|white-space|hyphens|text-[a-z-]+|vertical-align|writing-mode|tab-size|initial-letter|list-style(?:-type|-position)?'
        .'|table-layout|border-(?:collapse|spacing)|caption-side|empty-cells|pointer-events|user-select|-webkit-(?:text-fill-color|text-stroke(?:-width|-color)?|line-clamp|box-orient|background-clip)'
        .'|transition(?:-(?:property|duration|delay|timing-function))?|animation(?:-(?:name|duration|delay|timing-function|iteration-count|direction|fill-mode|play-state))?'
        .'|fill(?:-(?:opacity|rule))?|stroke(?:-[a-z]+)?|stop-(?:color|opacity)|paint-order|marker(?:-(?:start|mid|end))?|dominant-baseline|alignment-baseline|baseline-shift|vector-effect|clip-rule|cx|cy|r|rx|ry|x|y|d)$~D';

    /** None can read a file, an attribute or another element. "url(#name)" is read apart. */
    private const string FUNCTIONS = '~^(?:var|calc|min|max|clamp|round|mod|rem|abs|sign|sin|cos|tan|asin|acos|atan|atan2|pow|sqrt|hypot|log|exp'
        .'|rgba?|hsla?|hwb|lab|lch|oklab|oklch|color|color-mix|light-dark|(?:repeating-)?(?:linear|radial|conic)-gradient'
        .'|translate(?:x|y|z|3d)?|rotate(?:x|y|z|3d)?|scale(?:x|y|z|3d)?|skew(?:x|y)?|matrix(?:3d)?|perspective'
        .'|blur|brightness|contrast|drop-shadow|grayscale|hue-rotate|invert|opacity|saturate|sepia'
        .'|circle|ellipse|inset|polygon|path|rect|xywh|ray|cubic-bezier|steps|linear|minmax|repeat|fit-content)$~D';

    /** What a string with letters is for in these. In any other it could be a text that people read, and nobody could translate it. */
    private const array NAMES = ['font', 'font-family', 'font-feature-settings', 'font-variation-settings', 'grid', 'grid-template', 'grid-template-areas'];

    private const string PSEUDO = '~^(?:hover|active|focus|focus-visible|focus-within|first-child|last-child|only-child|first-of-type|last-of-type|only-of-type|empty|before|after|marker|first-letter|first-line|selection)$~D';

    /** What @scope does not stop at the slot, because it is drawn on the lines of the blocks in it and not inherited. */
    private const string PAST_THE_SLOT = '~^(?:first-letter|first-line|selection|text-(?:decoration|box)(?:-[a-z-]+)?)$~D';

    private const string PSEUDO_FUNCTIONS = '~^(?:not|is|where|has|nth-child|nth-last-child|nth-of-type|nth-last-of-type)$~D';

    private const string ANIMATION = '~^(?:none|initial|inherit|unset|revert|revert-layer|infinite|normal|reverse|alternate|alternate-reverse|forwards|backwards|both|running|paused|linear|ease|ease-in|ease-out|ease-in-out|step-start|step-end|start|end|jump-start|jump-end|jump-none|jump-both)$~D';

    private const string TOKEN = <<<'REGEX'
        ~\G(?:
            (?:\s++|/\*.*?\*/)++                                     (*MARK:space)
            | (?:"[^"\\\r\n\f<{}]*"|'[^'\\\r\n\f<{}]*')             (*MARK:string)
            | url\(\s*(["']?)\#([a-z][\w-]*)\1\s*\)                 (*MARK:reference)
            | [+-]?(?:\d*\.)?\d+(?:e[+-]?\d+)?(?:%|[a-z]+)?         (*MARK:number)
            | (?:-?[a-z_][\w-]*)\(                                  (*MARK:function)
            | @[a-z-]+                                              (*MARK:at)
            | \#[\w-]+                                              (*MARK:hash)
            | (?:--[\w-]+|-?[a-z_][\w-]*)                           (*MARK:name)
            | (?:[{}()\[\]:;,.>+\~*=<-]|/(?!\*))                    (*MARK:sign)
        )~xsi
        REGEX;

    /** @var list<Violation> */
    public array $violations = [];

    /** @var array<string, true> the ids of the block that the style names */
    public array $ids = [];

    /** @var list<array{string, string}> the kind and the text of each token */
    private array $tokens = [];

    private int $at = 0;

    /** @var array<string, true> */
    private array $variables = [];

    /** @var array<string, true> */
    private array $keyframes = [];

    /** @var string in front of every name that would hold in the whole page */
    private readonly string $prefix;

    /**
     * @param  bool  $holdsBlocks  whether a page puts blocks in the slot of this one
     */
    public function __construct(string $type, private readonly bool $holdsBlocks)
    {
        // Of a type only the "/" is not part of a name, and none has a "_", so no two types get the same.
        $this->prefix = str_replace('/', '_', $type).'_';
    }

    /**
     * The whole style, which reaches only what is inside one use of the block, and not the blocks that a page puts in it. '' when it says nothing.
     */
    public function sheet(string $css): string
    {
        try {
            $this->tokens = self::tokens($css);

            foreach ($this->tokens as $index => [$kind, $text]) {
                if ($kind === 'name' && str_starts_with($text, '--') && $this->next($index + 1) === ':') {
                    $this->variables[$text] = true;
                } elseif ($kind === 'at' && strtolower($text) === '@keyframes') {
                    $this->keyframes[$this->next($index + 1) ?? ''] = true;
                }
            }

            $moving = '';
            $rules = $this->rules($moving);
        } catch (InvalidBlock $exception) {
            array_push($this->violations, ...$exception->violations);

            return '';
        }

        // A selector in @scope is for what is inside the element that it names, and never for that one.
        return ($rules === '' ? '' : "@scope (#{{}}) to ([data-markup-slot]){{$rules}}").$moving;
    }

    /**
     * The value of an attribute that takes one of CSS, such as "fill".
     *
     * @throws InvalidBlock
     */
    public function attribute(string $name, string $value): string
    {
        $tokens = self::tokens($value);
        [$this->tokens, $this->at] = [$tokens, 0];

        return $this->value($name, $this->until([null]));
    }

    /**
     * Whether a text written in the block, and not in a prop, says nothing in any language.
     */
    public static function isWordless(string $text): bool
    {
        return preg_match('~[{}]|[^\s\p{Z}\p{Nd}\p{P}\p{Sm}\p{Sc}]~u', $text) === 0;
    }

    /**
     * @return list<array{string, string}>
     *
     * @throws InvalidBlock
     */
    private static function tokens(string $css): array
    {
        $tokens = [];

        for ($at = 0; $at < strlen($css); $at += strlen($match[0])) {
            if (preg_match(self::TOKEN, $css, $match, 0, $at) !== 1) {
                self::refuse('The style cannot be read from here. It has no "!important", no backslash, no address of a file, and no string with "<", "{" or "}".', mb_strcut($css, $at, 60));
            }

            $tokens[] = match ($match['MARK']) {
                // A comment is a space, as in CSS, and never comes back.
                'space' => ['space', ' '],
                'reference' => ['reference', $match[2]],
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
            } elseif ($token[0] !== 'at') {
                $selector = $this->attempt($this->selector(...), $this->until(['{']));
                $css .= "$selector{".$this->declarations().'}';
            } else {
                $this->at++;
                $name = strtolower($token[1]);
                $prelude = $this->until(['{', ';']);

                if ($name === '@keyframes' && ! $isInside) {
                    $moving .= $this->keyframes($prelude);
                } elseif (in_array($name, ['@media', '@container', '@supports'], true)) {
                    $condition = $this->attempt(fn (array $tokens): string => self::condition($name, $tokens), $prelude);
                    $css .= "$name $condition{".$this->rules($moving, isInside: true).'}';
                } else {
                    self::refuse('A style has only the rules @media, @container and @supports, and @keyframes outside of them.', $token[1]);
                }
            }
        }

        return $isInside ? self::refuse('A "}" is missing at the end of the style.', null) : $css;
    }

    /**
     * @param  list<array{string, string}>  $prelude
     */
    private function keyframes(array $prelude): string
    {
        $name = trim(self::text($prelude));

        if (preg_match('~^[a-z_][\w-]*$~Di', $name) !== 1 || preg_match(self::ANIMATION, strtolower($name)) === 1) {
            self::refuse('The name of @keyframes is one word that means nothing else in "animation".', $name);
        }

        $css = '';

        while (($token = $this->next($this->at)) !== '}') {
            $steps = str_replace(' ', '', self::text($this->until(['{'])));

            if ($token === null || preg_match('~^(?:(?:from|to|[\d.]+%)(?:,|$))+$~Di', $steps) !== 1) {
                self::refuse('In @keyframes each step is "from", "to" or a percentage.', $steps);
            }

            $css .= "$steps{".$this->declarations().'}';
        }

        $this->until(['}']);

        return "@keyframes $this->prefix$name{{$css}}";
    }

    /**
     * What is between "{" and "}", which it reads too.
     */
    private function declarations(): string
    {
        $css = '';

        while (true) {
            $tokens = $this->until([';', '}']);
            $css .= $this->attempt($this->declaration(...), $tokens);

            if ($this->tokens[$this->at - 1][1] === '}') {
                return $css;
            }
        }
    }

    /**
     * @param  list<array{string, string}>  $tokens
     */
    private function declaration(array $tokens): string
    {
        while (($tokens[0][0] ?? null) === 'space') {
            array_shift($tokens);
        }

        if ($tokens === []) {
            return '';
        }

        [$kind, $name] = array_shift($tokens);

        while (($tokens[0][0] ?? null) === 'space') {
            array_shift($tokens);
        }

        if ($kind !== 'name' || (array_shift($tokens)[1] ?? null) !== ':') {
            self::refuse('Here a style has "property: value".', $name);
        }

        if (str_starts_with($name, '--')) {
            if (in_array(substr($name, 2), self::THEME, true)) {
                self::refuse('A block does not change a variable of the theme. Choose another name.', $name);
            }
        } elseif (preg_match(self::PROPERTIES, $name = strtolower($name)) !== 1) {
            self::refuse('A markup block cannot set this property. Leave it out, and reach the look with others.', $name);
        }

        $this->checkReach($name, $name);
        $value = trim($this->value($name, $tokens));

        return $value === '' ? self::refuse('Here a style has "property: value".', $name) : (str_starts_with($name, '--') ? $this->variable($name) : $name).":$value;";
    }

    /**
     * @param  string  $name  of a property or a pseudo-element, in small letters
     */
    private function checkReach(string $name, string $found): void
    {
        if ($this->holdsBlocks && preg_match(self::PAST_THE_SLOT, $name) === 1) {
            self::refuse('In a block with a <slot></slot> this would also change the blocks in it. Leave it out.', $found);
        }
    }

    /**
     * @param  list<array{string, string}>  $tokens
     */
    private function value(string $name, array $tokens): string
    {
        $css = '';

        foreach ($tokens as [$kind, $text]) {
            $css .= match (true) {
                $kind === 'space', $kind === 'number' => $text,
                $kind === 'string' => self::isWordless(substr($text, 1, -1)) || in_array($name, self::NAMES, true)
                    ? $text
                    : self::refuse('A text that people read is a prop, and never part of the style.', $text),
                $kind === 'hash' => ctype_xdigit(substr($text, 1)) ? $text : self::refuse('This is not a colour.', $text),
                $kind === 'reference' => 'url('.$this->id($text).')',
                $kind === 'function' => preg_match(self::FUNCTIONS, strtolower($text)) === 1 ? "$text(" : self::refuse('A markup block cannot use this function of CSS. A value has colours, gradients, calculations, transforms, filters, shapes, var() of the theme and url(#id) of this block.', "$text()"),
                $kind === 'name' && str_starts_with($text, '--') => $this->variable($text),
                $kind === 'name' && in_array($name, ['animation', 'animation-name'], true) => $this->animation($text),
                $kind === 'name', $kind === 'sign' && str_contains(',/()[]+-*', $text) => $text,
                default => self::refuse('This cannot be in a value.', $text),
            };
        }

        // Also not from a variable, which could hold any other.
        if ($name === 'position' && ! in_array(strtolower(trim($css)), ['static', 'relative', 'absolute'], true)) {
            self::refuse('The position is "static", "relative" or "absolute": a block does not leave its place.', trim($css));
        }

        return $css;
    }

    private function variable(string $name): string
    {
        return match (true) {
            in_array(substr($name, 2), self::THEME, true) => $name,
            isset($this->variables[$name]) => "--$this->prefix".substr($name, 2),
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
                    default => self::refuse('A markup block cannot use this in a selector. It takes elements, classes, ids and states such as :hover, :first-child and ::before.', $colons.$name),
                };
            } elseif ($text === '.' && $after === 'name') {
                // As the browser writes the classes of a markup block, so that none is one of the site.
                $css .= "._$name";
                $at++;
            } else {
                $css .= match (true) {
                    $kind === 'hash' => $this->id(substr($text, 1)),
                    $kind === 'space', $kind === 'name', $kind === 'number', $kind === 'sign' && str_contains('*>+~,)', $text) => $text,
                    default => self::refuse('A markup block cannot use this in a selector. It takes elements, classes, ids and states such as :hover, :first-child and ::before.', $text),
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
     * @param  list<array{string, string}>  $tokens
     */
    private static function condition(string $rule, array $tokens): string
    {
        $css = '';

        foreach ($tokens as [$kind, $text]) {
            $css .= in_array($kind, ['space', 'number'], true) || ($kind === 'name' && ! str_starts_with($text, '--')) || ($kind === 'sign' && str_contains('():<>=/,', $text))
                ? $text
                : self::refuse('A condition holds only names, numbers and comparisons, such as (width >= 42rem).', $text);
        }

        $css = trim($css);

        // One with a name would ask an element of the site.
        if ($css === '' || ($rule === '@container' && preg_match('~^(?:not )?\(~i', $css) !== 1)) {
            self::refuse('A condition holds only names, numbers and comparisons, such as (width >= 42rem).', $css);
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
                self::refuse('The brackets of the style do not match here, or a rule is inside another one.', $text ?? self::text(array_slice($tokens, 0, 12)));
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
            array_push($this->violations, ...$exception->violations);

            return '';
        }
    }

    /**
     * @throws InvalidBlock
     */
    private static function refuse(string $message, ?string $found): never
    {
        throw new InvalidBlock('', [new Violation(BlockLoader::MANIFEST, '/style', 'style', $message, $found)]);
    }
}
