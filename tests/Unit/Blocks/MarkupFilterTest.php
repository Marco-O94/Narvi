<?php

namespace Tests\Unit\Blocks;

use Narvi\Core\Blocks\MarkupFilter;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Blocks\StyleFilter;
use Narvi\Core\Blocks\Violation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use stdClass;

class MarkupFilterTest extends TestCase
{
    private const array PROPS = [
        'words' => ['type' => 'string', 'default' => 'Hello'],
        'rich' => ['type' => 'string', 'format' => 'inline'],
        'count' => ['type' => 'integer'],
        'tone' => ['type' => 'string', 'enum' => ['calm', 'loud']],
        'link' => ['type' => 'string', 'pattern' => SchemaValidator::ADDRESS],
        'other' => ['type' => 'string', 'pattern' => '^.*$'],
        'photo' => ['type' => 'string', 'format' => 'image', 'pattern' => SchemaValidator::ADDRESS],
        'anywhere' => ['type' => 'string', 'format' => 'image'],
        'list' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 3],
    ];

    public function test_the_tree_holds_what_is_written(): void
    {
        [$drawing, $violations] = self::read(<<<'HTML'
            <article class="{{tone}}" id="top" aria-labelledby="name">
                <h2 id="name">{{words}}: {{ count }} &amp; 7 €</h2>
                <p>{{rich}}</p>
                <a href="{{link}}">{{words}}</a> <a href="#top">↑ 1</a>
                <img src="{{photo}}" alt="{{words}}" class="big round"><img src="{{photo}}" alt="" />
                <table><tbody><tr> <td colspan="2">1</td> </tr></tbody></table>
                <svg viewBox="0 0 10 10" role="img" aria-label="{{words}}">
                    <title>{{words}}</title>
                    <clipPath id="cut"><circle r="{{count}}"/></clipPath>
                    <path d="M0 0h10v-5.5L-1-2a1 1 0 0 1.5.5z" clip-path="url(#cut)" transform="rotate(45 5 5) skewX(3)" fill="rgb(1 2 3 / 50%)" stroke="#abc"/>
                </svg>
            </article>
            HTML);

        $this->assertSame([], $violations);
        [$article] = $drawing->nodes;
        $this->assertSame(['class' => ['prop' => 'tone'], 'id' => 'top', 'aria-labelledby' => 'name'], json_decode((string) json_encode($article->attributes), true));

        [, $title, , $rich, , $link, , $back, , $image, , , $table, , $svg] = [...$article->children, null];
        $this->assertEquals([(object) ['prop' => 'words', 'default' => 'Hello'], ': ', (object) ['prop' => 'count'], ' & 7 €'], $title->children);
        $this->assertEquals([(object) ['prop' => 'rich', 'format' => 'inline']], $rich->children);
        $this->assertEquals((object) ['prop' => 'link'], $link->attributes->href);
        $this->assertSame('#top', $back->attributes->href);
        $this->assertSame('big round', $image->attributes->class);
        // A browser drops the spaces between the cells.
        $this->assertCount(1, $table->children[0]->children[0]->children);
        $this->assertSame(['title', 'clipPath', 'path'], array_column($svg->children, 'tag'));
        $this->assertSame('url(#{{cut}})', $svg->children[2]->attributes->{'clip-path'});
        $this->assertSame('M0 0h10v-5.5L-1-2a1 1 0 0 1.5.5z', $svg->children[2]->attributes->d);
    }

    #[DataProvider('refusedMarkup')]
    public function test_markup_that_is_not_on_the_lists_is_refused(string $markup, string $rule, mixed $found = null): void
    {
        [, $violations] = self::read($markup);

        $this->assertSame([$rule], self::rules($violations), json_encode($violations, JSON_PRETTY_PRINT) ?: '');
        $this->assertSame('/markup', $violations[0]->path);

        if ($found !== null) {
            $this->assertSame($found, $violations[0]->found);
        }
    }

    /**
     * @return array<string, array{0: string, 1: string, 2?: mixed}>
     */
    public static function refusedMarkup(): array
    {
        $elements = [
            'script', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'select', 'textarea', 'option', 'label', 'fieldset', 'link', 'meta', 'base', 'style',
            'template', 'noscript', 'dialog', 'details', 'video', 'audio', 'source', 'picture', 'canvas', 'math', 'main', 'header', 'frameset', 'body', 'html', 'plaintext',
            'foreignObject', 'animate', 'set', 'animateTransform', 'animateMotion', 'mpath', 'use', 'symbol', 'image', 'feImage', 'filter', 'x-widget',
        ];
        $attributes = [
            'style="color: red"', 'onclick="alert(1)"', 'ONCLICK="1"', 'onload', 'data-movement="playing"', 'tabindex="1"', 'contenteditable', 'popover', 'is="x"', 'slot="a"', 'hidden', 'dir="rtl"',
            'lang="it"', 'title="1"', 'xmlns="http://www.w3.org/2000/svg"', 'key="1"', 'ref="1"', 'children="1"', 'dangerouslysetinnerhtml="1"',
        ];
        $ofLink = ['target="_blank"', 'download="1"', 'ping="/a"', 'rel="1"', 'xlink:href="#a"'];

        return [
            ...array_combine(array_map(fn (string $name): string => "the element $name", $elements), array_map(fn (string $name): array => ["<svg><$name></$name></svg>", 'element', '<'.strtolower($name).'>'], $elements)),
            ...array_combine(array_map(fn (string $one): string => "the attribute $one", $attributes), array_map(fn (string $one): array => ["<div $one></div>", 'attribute'], $attributes)),
            ...array_combine(array_map(fn (string $one): string => "the attribute $one of a link", $ofLink), array_map(fn (string $one): array => ["<a href=\"{{link}}\" $one>1</a>", 'attribute'], $ofLink)),
            'a srcset' => ['<img src="{{photo}}" alt="" srcset="/a.png 2x">', 'attribute', '<img srcset>'],
            'an attribute of a drawing outside it' => ['<div fill="red"></div>', 'attribute', '<div fill>'],
            'an element of a drawing outside it' => ['<path></path>', 'element'],
            'a link in a drawing' => ['<svg aria-hidden="true"><a></a></svg>', 'element'],
            'an address that is written' => ['<a href="https://example.com">1</a>', 'attribute'],
            'an address that runs code' => ['<a href="javascript:alert(1)">1</a>', 'attribute'],
            'an address hidden by an entity' => ['<a href="&#106;avascript:1">1</a>', 'attribute'],
            'a file in a gradient' => ['<svg aria-hidden="true"><linearGradient href="/a.svg#b"></linearGradient></svg>', 'attribute'],
            'an address of a prop in a gradient' => ['<svg aria-hidden="true"><linearGradient href="{{link}}"></linearGradient></svg>', 'prop'],
            'an address of an image that is written' => ['<img src="/a.png" alt="">', 'attribute'],
            'an image without a text' => ['<img src="{{photo}}">', 'attribute', '<img>'],
            'a file in an attribute' => ['<svg aria-hidden="true"><path fill="url(https://example.com/a.svg#b)"/></svg>', 'attribute'],
            'an address that no link has' => ['<a href="{{other}}">1</a>', 'prop', 'other'],
            'an id that nothing has' => ['<a href="#there">1</a>', 'id', 'there'],
            'an id that nothing has, in a drawing' => ['<svg aria-hidden="true"><path fill="url(#there)"/></svg>', 'id', 'there'],
            'a class beside a prop' => ['<p class="a {{tone}}"></p>', 'prop'],
            'an id twice' => ['<p id="a"></p><p id="a"></p>', 'id', 'a'],
            'a class of another form' => ['<p class="md:flex"></p>', 'attribute'],
            'a role that promises more' => ['<p role="button"></p>', 'attribute'],
            'a word' => ['<p>Hello</p>', 'text', 'Hello'],
            'a word beside a prop' => ['<p>{{words}} and</p>', 'text', 'and'],
            'a word in another alphabet' => ['<p>日本</p>', 'text'],
            'a letter as a sign' => ['<p>Ⓐ</p>', 'text'],
            'a letter as an entity' => ['<p>&#72;</p>', 'text', 'H'],
            'a sign that nobody sees' => ["<p>\u{200B}</p>", 'text'],
            'a word that is heard' => ['<p aria-label="Menu"></p>', 'text', 'Menu'],
            'a word for an image' => ['<img src="{{photo}}" alt="A dog">', 'text', 'A dog'],
            'a prop that is half written' => ['<p>{{words}</p>', 'text'],
            'a text straight in a drawing' => ['<svg>1</svg>', 'text', '1'],
            'a prop that is not there' => ['<p>{{missing}}</p>', 'prop', 'missing'],
            'a prop that is a list' => ['<p>{{list}}</p>', 'prop', 'list'],
            'a style choice as a text' => ['<p>{{tone}}</p>', 'prop', 'tone'],
            'a text as a class' => ['<p class="{{words}}"></p>', 'prop', 'words'],
            'a text as a number' => ['<svg aria-hidden="true"><circle r="{{words}}"/></svg>', 'prop', 'words'],
            'a text as an image' => ['<img src="{{words}}" alt="">', 'prop', 'words'],
            'links in a link' => ['<a href="{{link}}">{{rich}}</a>', 'prop', 'rich'],
            'links in a drawing' => ['<svg><text>{{rich}}</text></svg>', 'prop', 'rich'],
            'an image from any address' => ['<img src="{{anywhere}}" alt="">', 'prop', 'anywhere'],
            'links in something hidden' => ['<p aria-hidden="true">{{rich}}</p>', 'prop', 'rich'],
            'a <p> in a title' => ['<svg><title><p>{{words}}</p></title></svg>', 'element', '<p>'],
            'a <div> in a description' => ['<svg aria-label="{{words}}"><desc><div>1</div></desc></svg>', 'element', '<div>'],
            'a link in a title' => ['<svg><title><a href="{{link}}">1</a></title></svg>', 'element', '<a>'],
            'an image in a description' => ['<svg aria-label="{{words}}"><desc><img src="{{photo}}" alt=""></desc></svg>', 'element', '<img>'],
            'a drawing in a title' => ['<svg><title><svg aria-label="{{words}}"></svg></title></svg>', 'element'],
            'a drawing without a name' => ['<svg><circle r="1"/></svg>', 'a11y', '<svg>'],
            'a drawing with an empty title' => ['<svg><title> </title></svg>', 'a11y', '<svg>'],
            'a picture without a name' => ['<div role="img"><p>{{words}}</p></div>', 'a11y', '<div>'],
            'a drawing as a picture without a name' => ['<svg role="img"><text>{{words}}</text></svg>', 'a11y', '<svg>'],
            'a link without a text' => ['<a href="{{link}}"> </a>', 'a11y', '<a>'],
            'a link with a decoration' => ['<a href="{{link}}"><img src="{{photo}}" alt=""><svg aria-hidden="true"><title>1</title></svg></a>', 'a11y', '<a>'],
            'a link that nobody hears' => ['<div aria-hidden="true"><p><a href="{{link}}">1</a></p></div>', 'a11y', '<a>'],
            'a prop as an id' => ['<p id="{{words}}"></p>', 'prop', 'words'],
            'a comment' => ['<p></p><!-- a -->', 'markup', '<!-- a -->'],
            'a declaration' => ['<!DOCTYPE html>', 'markup'],
            'an instruction' => ['<?php ?>', 'markup'],
            'a text of XML' => ['<svg><![CDATA[1]]></svg>', 'markup'],
            'a value without quotes' => ['<p class=a></p>', 'markup'],
            'a tag inside a value' => ['<p class="<b>"></p>', 'markup'],
            'a sign that starts a tag' => ['<p>1 < 2</p>', 'markup'],
            'an attribute twice' => ['<p class="a" class="b"></p>', 'markup'],
            'an element that is not closed' => ['<div><p></div>', 'markup'],
            'an element closed twice' => ['<p></p></p>', 'markup'],
            'an element that looks closed' => ['<div/>', 'markup', '<div>'],
            'elements that cross' => ['<b><i></b></i>', 'markup'],
            'a <div> in a <p>' => ['<p><div></div></p>', 'markup'],
            'a <p> in a drawing' => ['<svg><p></p></svg>', 'markup'],
            'a row without its table' => ['<tr><td></td></tr>', 'markup'],
            'a table without <tbody>' => ['<table><tr><td></td></tr></table>', 'markup'],
            'an element that a table throws out' => ['<table><div></div></table>', 'markup'],
            'a link in a link' => ['<a href="{{link}}"><a href="{{link}}">1</a></a>', 'markup'],
            'a <slot> that the block does not declare' => ['<slot></slot>', 'slot'],
            'more than 1000 elements' => [str_repeat('<br>', 1001), 'markup'],
            'more than 32 levels' => [str_repeat('<div>', 34).str_repeat('</div>', 34), 'markup'],
        ];
    }

    public function test_the_children_go_where_the_slot_is(): void
    {
        [$drawing, $violations] = self::read('<div class="a"><slot></slot></div>', children: ['*']);
        $this->assertSame([], $violations);
        $this->assertEquals([(object) ['slot' => true]], $drawing->nodes[0]->children);

        foreach (['<div></div>', '<slot></slot><slot></slot>', '<p><slot></slot></p>', '<h2><slot></slot></h2>', '<slot class="a"></slot>', '<slot><b></b></slot>', '<svg><slot></slot></svg>', '<div aria-hidden="true"><section><slot></slot></section></div>'] as $markup) {
            $this->assertNotSame([], self::read($markup, children: ['*'])[1], $markup);
        }
    }

    public function test_what_has_a_name_in_any_way_is_taken(): void
    {
        foreach (['<svg><title>{{words}}</title></svg>', '<svg role="img" aria-label="{{words}}"><svg><path d="M0 0"/></svg></svg>', '<svg><text>{{words}}</text></svg>', '<a href="{{link}}"><img src="{{photo}}" alt="{{words}}"></a>',
            '<a href="{{link}}"><svg><title>{{words}}</title></svg></a>', '<a href="{{link}}" aria-label="{{words}}"><svg aria-hidden="true"></svg></a>', '<div aria-hidden="true"><svg></svg></div>'] as $markup) {
            $this->assertSame([], self::read($markup)[1], $markup);
        }
    }

    #[TestWith(['https://evil.example/pixel.gif'])]
    #[TestWith(['http://evil.example/p.gif'])]
    #[TestWith(['//evil.example/p.gif'])]
    #[TestWith(['data:image/svg+xml,<svg/>'])]
    #[TestWith(['/storage/media/a.png', true])]
    public function test_the_block_itself_loads_no_image_from_another_address(string $default, bool $isTaken = false): void
    {
        // Those that are not an address at all are for the pattern, which BlockLoader checks.
        $violations = MarkupFilter::read(self::manifest('<img src="{{photo}}" alt="">', '', [], ['photo' => [...self::PROPS['photo'], 'default' => $default]]))[1];
        $isAddress = new SchemaValidator()->check($default, (object) self::PROPS['photo'], 'block.json') === [];

        $this->assertSame($isTaken, $violations === [] && $isAddress);
    }

    public function test_a_prop_that_the_markup_does_not_show_is_refused(): void
    {
        $violations = MarkupFilter::read(self::manifest('<p>{{words}}</p>', '', [], ['words' => self::PROPS['words'], 'tone' => self::PROPS['tone']]))[1];

        $this->assertSame([['prop', 'tone']], array_map(fn (Violation $violation): array => [$violation->rule, $violation->found], $violations));
    }

    #[DataProvider('styles')]
    public function test_a_style_is_written_again_from_what_was_read(string $style, string $rules, string $moving = ''): void
    {
        [$drawing, $violations] = self::read('<p id="part"></p>', $style);

        $this->assertSame([], $violations);
        $this->assertSame(($rules === '' ? '' : "@scope (#{{}}) to ([data-markup-slot]){{$rules}}").$moving, $drawing->style);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2?: string}>
     */
    public static function styles(): array
    {
        return [
            'nothing' => ['', ''],
            'a rule' => [".a.b > p:first-child::before, #part ~ * {\n  Color: var(--primary);;\n  margin: -1px auto 0 calc(100% - 2 * 1rem) }", '._a._b > p:first-child::before, #{{part}} ~ *{color:var(--primary);margin:-1px auto 0 calc(100% - 2 * 1rem);}'],
            'selectors with functions' => ['li:nth-child(2n + 1 of .a):not(.b, :hover) {opacity:.5}', 'li:nth-child(2n + 1 of ._a):not(._b, :hover){opacity:.5;}'],
            'conditions' => ['@media (width >= 40rem) and (prefers-reduced-motion: reduce) { @supports (display: grid) { p { gap: 1px } } } @container (min-width: 30rem) { p { gap: 2px } }', '@media (width >= 40rem) and (prefers-reduced-motion: reduce){@supports (display: grid){p{gap:1px;}}}@container (min-width: 30rem){p{gap:2px;}}'],
            'names of its own' => ['p { --size: 2px; width: var(--size, 1px); animation: turn 2s infinite } @keyframes turn { 0%, 50% { rotate: 0deg } to { rotate: 1turn } }', 'p{--site_card_size:2px;width:var(--site_card_size, 1px);animation:site_card_turn 2s infinite;}', '@keyframes site_card_turn{0%,50%{rotate:0deg;}to{rotate:1turn;}}'],
            'a comment is a space' => ['p/* a */{color/**/:/* } */red}', 'p{color:red;}'],
            'an element of the block' => ['p { fill: url( "#part" ); clip-path: URL(#part) }', 'p{fill:url(#{{part}});clip-path:url(#{{part}});}'],
            'strings' => ['p::before { content: "1 →"; font-family: "Some Font", var(--font-sans); grid-template-areas: \'a b\' }', 'p::before{content:"1 →";font-family:"Some Font", var(--font-sans);grid-template-areas:\'a b\';}'],
            'colours that are written' => ['p { background: linear-gradient(90deg, #fff, oklch(70% .1 200 / 50%)) }', 'p{background:linear-gradient(90deg, #fff, oklch(70% .1 200 / 50%));}'],
        ];
    }

    #[DataProvider('refusedStyles')]
    public function test_a_style_that_is_not_understood_is_refused(string $style, ?string $found = null): void
    {
        [, $violations] = self::read('<p></p>', $style);

        $this->assertSame(['style'], self::rules($violations), json_encode($violations, JSON_PRETTY_PRINT) ?: '');
        $this->assertSame('/style', $violations[0]->path);

        if ($found !== null) {
            $this->assertSame($found, $violations[0]->found);
        }
    }

    /**
     * @return array<string, array{0: string, 1?: string}>
     */
    public static function refusedStyles(): array
    {
        $rules = ['@import "a.css";', '@import url(a.css);', '@font-face { font-family: a }', '@namespace a "b";', '@charset "a";', '@layer a { p { top: 0 } }', '@scope (p) { p { top: 0 } }', '@page { margin: 0 }', '@property --a { }', '@view-transition { }', '@counter-style a { }', '@starting-style { }', '@-webkit-keyframes a { }', '@position-try a { }', '@function --a() { }'];
        $values = [
            'position: fixed', 'position: FIXED', 'position: sticky', 'position: -webkit-sticky', 'position: var(--p); --p: fixed', 'position: fi/**/xed',
            'background: url(a.png)', 'background: url("https://example.com/a")', 'background: URL(a)', 'background: src("a")', 'background: image-set("1" 1x)', 'background: -webkit-image-set(1)', 'background: image("1")',
            'background: cross-fade(red, blue)', 'background: element(p)', 'background: paint(a)', 'width: expression(alert(1))', 'width: attr(class)', 'width: env(a)', 'behavior: a', '-moz-binding: none', 'content: "Hello"', '--a: "Hello"', 'content: counter(a)',
            'color: var(--unknown)', '--primary: red', 'color: red !important', 'color: \72 ed', 'co\6cor: red', 'color: r/* red', 'color: "a', 'content: "</style>"', 'color: #ggg', 'color: {red}', 'color: red)', 'color: (red', 'color', 'top:', '--a: ',
            'color: @red', 'animation: turn 1s', 'animation-name: spin', 'animation-timeline: scroll()', 'view-transition-name: a', 'anchor-name: --a', 'container-type: size', 'counter-reset: a', 'direction: rtl', 'all: unset', 'color-scheme: dark', 'zoom: 2', 'position-anchor: --a', 'src: none',
        ];
        $selectors = [':root', ':host', ':scope', '&', '[class]', 'p[title="1"]', '::part(a)', '::slotted(p)', '::backdrop', '::view-transition', 'a|p', '||', '.', 'p { p', ':is([id])', 'p,', ', p', 'p,, b', 'p >', 'p > ~ b', 'p:not()', 'p:is(b,)'];

        return [
            ...array_combine($rules, array_map(fn (string $rule): array => [$rule], $rules)),
            ...array_combine($values, array_map(fn (string $value): array => ["p { $value }"], $values)),
            ...array_combine($selectors, array_map(fn (string $selector): array => ["$selector { top: 0 }"], $selectors)),
            'a rule without a selector' => ['{ top: 0 }'],
            'a rule without a selector beside a movement' => ['{} @keyframes a { to { top: 0 } }'],
            'a rule in a rule' => ['p { b { top: 0 } }'],
            'a rule that is not closed' => ['p { top: 0'],
            'a rule closed twice' => ['p { top: 0 } }'],
            'a condition that is not closed' => ['@media (width > 1px) { p { top: 0 }'],
            'a sign of HTML' => ['<!-- p { top: 0 } -->', '!-- p { top: 0 } -->'],
            'an element of the site as a container' => ['@container page (width > 1px) { p { top: 0 } }'],
            'a style as a condition' => ['@container style(--a: 1) { p { top: 0 } }'],
            'a movement with the name of a word' => ['@keyframes infinite { to { top: 0 } }'],
            'a movement in a condition' => ['@media print { @keyframes a { to { top: 0 } } }'],
            'a step that is no step' => ['@keyframes a { p { top: 0 } }'],
            'a movement out of its place' => ['@keyframes a { to { position: fixed } }', 'fixed'],
        ];
    }

    public function test_a_long_block_is_read_as_a_short_one(): void
    {
        $space = str_repeat(' ', 30000);
        [$drawing, $violations] = self::read('<p>'.str_repeat('1 ', 30000)."</p>$space", "$space/*".str_repeat('*a', 1000)."*/p{top:0}$space");

        $this->assertSame([], $violations);
        $this->assertStringContainsString('p{top:0;}', $drawing->style);
        $this->assertCount(1, self::read(str_repeat('<p>Hello</p>', 400))[1]);
    }

    #[TestWith(['.a::first-line { color: red }', '::first-line'])]
    #[TestWith(['.a:first-letter { color: red }', ':first-letter'])]
    #[TestWith(['.a::SELECTION { color: red }', '::SELECTION'])]
    #[TestWith(['.a { text-decoration: line-through }', 'text-decoration'])]
    #[TestWith(['.a { text-decoration-line: underline }', 'text-decoration-line'])]
    #[TestWith(['.a { text-box-trim: trim-both }', 'text-box-trim'])]
    public function test_what_would_reach_the_blocks_in_the_slot_is_refused(string $style, string $found): void
    {
        $this->assertSame([], self::read('<div class="a"></div>', $style)[1]);
        $this->assertSame([['style', $found]], array_map(fn (Violation $violation): array => [$violation->rule, $violation->found], self::read('<div class="a"><slot></slot></div>', $style, children: ['*'])[1]));
    }

    public function test_every_mistake_of_a_style_is_reported_at_once(): void
    {
        [, $violations] = self::read('<p></p>', ':root { zoom: 2; color: red; position: fixed } p { behavior: a }');

        $this->assertSame([':root', 'zoom', 'fixed', 'behavior'], array_column($violations, 'found'));
    }

    public function test_the_variables_of_the_theme_are_there(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 3).'/resources/css/app.css');

        foreach (StyleFilter::THEME as $name) {
            $this->assertStringContainsString("\n    --$name:", $css);
        }
    }

    /**
     * No test runs a browser with this file, and docs/blocks.md promises what these rules do.
     */
    public function test_the_rules_that_keep_a_block_in_its_place_are_there(): void
    {
        $css = (string) preg_replace('/\s+/', ' ', (string) file_get_contents(dirname(__DIR__, 3).'/resources/css/app.css'));
        $stop = ['animation-duration: 0.01ms !important', 'animation-delay: 0s !important', 'animation-iteration-count: 1 !important', 'transition-duration: 0.01ms !important', 'transition-delay: 0s !important'];

        foreach ([
            '[data-markup] {' => ['position: relative', 'isolation: isolate', 'overflow: clip', 'contain: content', 'max-width: 100%'],
            "[data-markup='still'] *, [data-markup='still'] ::before, [data-markup='still'] ::after {" => $stop,
            ":root[data-movement='paused'] *, :root[data-movement='paused'] ::before, :root[data-movement='paused'] ::after {" => $stop,
            ":root:not([data-calm], [data-movement='playing']) *, :root:not([data-calm], [data-movement='playing']) ::before, :root:not([data-calm], [data-movement='playing']) ::after {" => $stop,
            '[data-markup-slot] {' => ['all: initial', 'display: contents'],
        ] as $selector => $declarations) {
            $this->assertStringContainsString($selector, $css);
            $rule = strstr(explode($selector, $css, 2)[1], '}', before_needle: true);

            foreach ($declarations as $declaration) {
                $this->assertStringContainsString("$declaration;", (string) $rule, $selector);
            }
        }
    }

    /**
     * @param  list<string>  $children
     * @return array{stdClass, list<Violation>}
     */
    private static function read(string $markup, string $style = '', array $children = []): array
    {
        // A prop that the markup leaves out is a mistake of its own.
        $props = array_filter(self::PROPS, fn (string $name): bool => preg_match("~\{\{\s*$name\s*}}~", $markup) === 1, ARRAY_FILTER_USE_KEY);

        return MarkupFilter::read(self::manifest($markup, $style, $children, $props));
    }

    /**
     * @param  list<string>  $children
     * @param  array<string, array<string, mixed>>  $props
     */
    private static function manifest(string $markup, string $style, array $children, array $props): stdClass
    {
        return json_decode((string) json_encode([
            'type' => 'site/card', 'markup' => $markup, 'style' => $style, 'children' => $children, 'props' => ['type' => 'object', 'properties' => (object) $props],
        ]));
    }

    /**
     * @param  list<Violation>  $violations
     * @return list<string>
     */
    private static function rules(array $violations): array
    {
        return array_values(array_unique(array_column($violations, 'rule')));
    }
}
