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
    private const array ACTION = [
        'type' => 'object', 'role' => 'action', 'required' => ['do', 'target'],
        'properties' => ['do' => ['type' => 'string', 'enum' => ['open']], 'target' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_-]{1,64}$']],
    ];

    private const array PROPS = [
        'words' => ['type' => 'string', 'default' => 'Hello'],
        'rich' => ['type' => 'string', 'format' => 'inline'],
        'count' => ['type' => 'integer'],
        'tone' => ['type' => 'string', 'enum' => ['calm', 'loud']],
        'link' => ['type' => 'string', 'pattern' => SchemaValidator::ADDRESS],
        'other' => ['type' => 'string', 'pattern' => '^.*$'],
        'photo' => ['type' => 'string', 'format' => 'image', 'pattern' => SchemaValidator::ADDRESS],
        'anywhere' => ['type' => 'string', 'format' => 'image'],
        'place' => ['type' => 'string', 'pattern' => MarkupFilter::ANCHOR],
        'open' => self::ACTION,
        'other_action' => ['type' => 'object', 'properties' => []],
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
            'script', 'iframe', 'object', 'embed', 'form', 'input', 'select', 'textarea', 'option', 'label', 'fieldset', 'link', 'meta', 'base', 'style',
            'template', 'noscript', 'dialog', 'video', 'audio', 'source', 'picture', 'canvas', 'math', 'frameset', 'body', 'html', 'plaintext',
            'foreignObject', 'animate', 'set', 'animateTransform', 'animateMotion', 'mpath', 'feImage', 'filter', 'x-widget',
        ];
        $attributes = [
            'style="color: red"', 'onclick="alert(1)"', 'ONCLICK="1"', 'onload', 'data-movement="playing"', 'tabindex="1"', 'contenteditable', 'popover', 'is="x"', 'slot="a"', 'hidden', 'dir="rtl"',
            'lang="Italian"', 'title="1"', 'xmlns="http://www.w3.org/2000/svg"', 'key="1"', 'ref="1"', 'children="1"', 'dangerouslysetinnerhtml="1"',
        ];
        $ofLink = ['target="_blank"', 'download="1"', 'ping="/a"', 'rel="1"', 'xlink:href="#a"'];

        return [
            ...array_combine(array_map(fn (string $name): string => "the element $name", $elements), array_map(fn (string $name): array => ["<svg aria-hidden=\"true\"><$name></$name></svg>", 'element', '<'.strtolower($name).'>'], $elements)),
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
            'a language that is a prop' => ['<p lang="{{words}}"></p>', 'prop', 'words'],
            'a button without an action' => ['<button>1</button>', 'attribute', '<button>'],
            'a button whose action is written' => ['<button action="open">1</button>', 'attribute', 'action="open"'],
            'a button whose action is an address' => ['<button action="{{link}}">1</button>', 'prop', 'link'],
            'a button whose action is any object' => ['<button action="{{other_action}}">1</button>', 'prop', 'other_action'],
            'a button without a name' => ['<button action="{{open}}"><svg aria-hidden="true"></svg></button>', 'a11y', '<button>'],
            'a button that nobody hears' => ['<div aria-hidden="true"><button action="{{open}}">1</button></div>', 'a11y', '<button>'],
            'a button in a link' => ['<a href="{{link}}">1 <button action="{{open}}">1</button></a>', 'a11y', '<a> <button>'],
            'a link in a button' => ['<button action="{{open}}">1 <a href="{{link}}">1</a></button>', 'a11y', '<button> <a>'],
            'a link in a summary' => ['<details><summary>1 <a href="{{link}}">1</a></summary></details>', 'a11y', '<summary> <a>'],
            'links in a button' => ['<button action="{{open}}">{{rich}}</button>', 'prop', 'rich'],
            'an action that is a link' => ['<a href="{{open}}">1</a>', 'prop', 'open'],
            'a <details> without a <summary>' => ['<details><p>1</p></details>', 'attribute', '<details>'],
            'a <summary> alone' => ['<summary>1</summary>', 'attribute', '<summary>'],
            'a <summary> in the middle' => ['<details><summary>1</summary><p>1</p><summary>2</summary></details>', 'attribute', '<summary>'],
            'a <main> in a <header>' => ['<header><div><main></main></div></header>', 'attribute', '<main>'],
            'an <image> of a file' => ['<svg aria-hidden="true"><image href="/a.png"/></svg>', 'attribute', 'href="/a.png"'],
            'an <image> without one' => ['<svg aria-hidden="true"><image/></svg>', 'attribute', '<image>'],
            'an <image> from any address' => ['<svg aria-hidden="true"><image href="{{anywhere}}"/></svg>', 'prop', 'anywhere'],
            'a shape of a file' => ['<svg aria-hidden="true"><use href="/a.svg#b"/></svg>', 'attribute', 'href="/a.svg#b"'],
            'a shape of a prop' => ['<svg aria-hidden="true"><use href="{{link}}"/></svg>', 'prop', 'link'],
            'a shape that repeats others' => ['<svg aria-hidden="true"><path id="a" d="M0 0"/><g id="b"><use href="#a"/></g><use href="#b"/></svg>', 'element', '#b'],
            'a shape that is another one' => ['<svg aria-hidden="true"><path id="a" d="M0 0"/><use id="b" href="#a"/><use href="#b"/></svg>', 'element', '#b'],
            'a shape that is itself' => ['<svg aria-hidden="true"><use id="b" href="#b"/></svg>', 'element', '#b'],
            'shapes that are each other' => ['<svg aria-hidden="true"><use id="a" href="#b"/><use id="b" href="#a"/></svg>', 'element', '#b'],
            'a shape in itself' => ['<svg aria-hidden="true"><g id="b"><use href="#b"/></g></svg>', 'element', '#b'],
            'shapes that are more than 1000 elements' => ['<svg aria-hidden="true"><g id="b">'.str_repeat('<path d="M0 0"/>', 100).'</g>'.str_repeat('<use href="#b"/>', 10).'</svg>', 'markup'],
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

        [$drawing, $violations] = self::read('<header><slot name="menu"></slot></header><details open><summary>1</summary><slot></slot></details>', children: ['*']);
        $this->assertSame([], $violations);
        $this->assertSame(['menu', ''], $drawing->slots);
        $this->assertEquals([(object) ['slot' => 'menu']], $drawing->nodes[0]->children);

        foreach (['<div></div>', '<slot></slot><slot></slot>', '<slot name="a"></slot><slot name="a"></slot>', '<slot name="A b"></slot>', '<slot name=""></slot>', '<slot name="{{words}}"></slot>', '<button action="{{open}}">1<slot></slot></button>', '<p><slot></slot></p>', '<h2><slot></slot></h2>', '<slot class="a"></slot>', '<slot><b></b></slot>', '<svg><slot></slot></svg>', '<div aria-hidden="true"><section><slot></slot></section></div>'] as $markup) {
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
            'the image of a prop' => ['p { background: url( "{{ photo }}" ) 0 0 / 480px repeat, linear-gradient(#fff, #000); mask-image: url({{photo}}) }', 'p{background:url({{$photo}}) 0 0 / 480px repeat, linear-gradient(#fff, #000);mask-image:url({{$photo}});}'],
            'more weight than another rule' => ['p { color: red ! important; --a: 1 !important }', 'p{color:red!important;--site_card_a:1!important;}'],
            'a container of its own' => ['p { container: card / inline-size } b { container-name: a b; container-type: inline-size } @container card (width > 1px) { b { top: 0 } }', 'p{container:site_card_card / inline-size;}b{container-name:site_card_a site_card_b;container-type:inline-size;}@container site_card_card (width > 1px){b{top:0;}}'],
            'what follows the scroll' => ['p { animation: a linear; animation-timeline: view() } @keyframes a { to { top: 0 } }', 'p{animation:site_card_a linear;animation-timeline:view();animation-fill-mode:var(--markup-fill, both);}', '@keyframes site_card_a{to{top:0;}}'],
            'states' => ['details[open] summary, button[aria-expanded="true"], :lang(ja), a:target, details:open::details-content { top: 0 }', 'details[open] summary, button[aria-expanded="true"], :lang(ja), a:target, details:open::details-content{top:0;}'],
            'more conditions' => ['@supports (mask-image: linear-gradient(red, red)) { p { top: 0 } } @starting-style { p { opacity: 0 } }', '@supports (mask-image: linear-gradient(red, red)){p{top:0;}}@starting-style{p{opacity:0;}}'],
            'a variable that may miss' => ['p { top: var(--a, 1px) }', 'p{top:var(--site_card_a, 1px);}'],
            'a shape' => ['p { clip-path: path("M0 0L9 9z") }', 'p{clip-path:path("M0 0L9 9z");}'],
            'what a real design sets' => self::same('p{-webkit-font-smoothing:auto;-moz-osx-font-smoothing:auto;scroll-margin-top:4rem;scroll-behavior:smooth;scroll-snap-type:x mandatory;scroll-snap-align:start;scrollbar-width:none;overscroll-behavior:contain auto;overscroll-behavior-x:none;'
                .'touch-action:pan-y pinch-zoom;position:sticky;will-change:transform;contain:paint;mix-blend-mode:multiply;z-index:-1;backdrop-filter:blur(4px);aspect-ratio:3 / 2;object-position:50% 20%;width:clamp(1rem, 2cqw, min(3rem, 5vw));'
                .'padding:env(safe-area-inset-top, 0px);appearance:none;-webkit-user-select:none;line-clamp:2;image-rendering:pixelated;counter-increment:a;content:counter(a) ". ";quotes:"«" "»";color-scheme:dark;all:unset;interpolate-size:allow-keywords;transition-behavior:allow-discrete;}'),
            'signs without a language' => self::same('p{content:"★ ↗ ✓ © ° № ™ ²";touch-action:pan-up pan-down;}'),
            'colours that are written' => ['p { background: linear-gradient(90deg, #fff, oklch(70% .1 200 / 50%)) }', 'p{background:linear-gradient(90deg, #fff, oklch(70% .1 200 / 50%));}'],
        ];
    }

    /**
     * @return array{string, string}
     */
    private static function same(string $style): array
    {
        return [$style, $style];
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
        $rules = ['@import "a.css";', '@import url(a.css);', '@font-face { font-family: a }', '@namespace a "b";', '@charset "a";', '@layer a { p { top: 0 } }', '@scope (p) { p { top: 0 } }', '@page { margin: 0 }', '@property --a { }', '@view-transition { }', '@counter-style a { }', '@starting-style (a) { }', '@-webkit-keyframes a { }', '@position-try a { }', '@function --a() { }'];
        $values = [
            'position: fixed', 'position: FIXED', 'position: -webkit-sticky', 'position: var(--p); --p: fixed', 'position: fi/**/xed',
            'background: url(a.png)', 'background: url("https://example.com/a")', 'background: URL(a)', 'background: src("a")', 'background: image-set("1" 1x)', 'background: -webkit-image-set(1)', 'background: image("1")',
            'background: cross-fade(red, blue)', 'background: element(p)', 'background: paint(a)', 'width: expression(alert(1))', 'width: attr(class)', 'behavior: a', '-moz-binding: none', 'content: "Hello"', '--a: "Hello"',
            'color: var(--unknown)', '--primary: red', 'color: red !important 1', 'animation-duration: 1s !important', 'transition: none !important', 'scroll-behavior: smooth !important', 'all: unset !important', 'touch-action: none', 'touch-action: var(--a, none)', 'touch-action: pan-x', 'touch-action: pinch-zoom', 'touch-action: pan-up', 'overscroll-behavior: contain', 'overscroll-behavior: auto none', 'overscroll-behavior-y: contain', 'overscroll-behavior-block: none', 'overscroll-behavior: var(--a, none)', 'content: "Ⓗⓘ"', 'filter: url({{photo}})', '--a: url({{photo}})', 'offset-path: path("Hello")', 'color: \72 ed', 'co\6cor: red', 'color: r/* red', 'color: "a', 'content: "</style>"', 'color: #ggg', 'color: {red}', 'color: red)', 'color: (red', 'color', 'top:', '--a: ',
            'color: @red', 'animation: turn 1s', 'animation-name: spin', 'view-transition-name: a', 'anchor-name: --a', 'direction: rtl', 'zoom: 2', 'position-anchor: --a', 'field-sizing: content', 'view-timeline-name: --a', 'src: none',
        ];
        $selectors = [':root', ':host', ':scope', '&', '[class]', 'p[title="1"]', '::part(a)', '::slotted(p)', '::backdrop', '::view-transition', 'html', 'body p', 'p:is(html)', 'p[open="a b"]', '[open', '[lang|=ja]', '::placeholder', 'a|p', '||', '.', 'p { p', ':is([id])', 'p,', ', p', 'p,, b', 'p >', 'p > ~ b', 'p:not()', 'p:is(b,)'];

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
            'the end of an element in a condition' => ['@media (width > 1px) </style> { p { top: 0 } }', '</'],
            'a sign of HTML' => ['<!-- p { top: 0 } -->', '!-- p { top: 0 } -->'],
            'an element of the site as a container' => ['@container page (width > 1px) { p { top: 0 } }'],
            'a style as a condition' => ['@container style(--a: 1) { p { top: 0 } }'],
            'a movement with the name of a word' => ['@keyframes infinite { to { top: 0 } }'],
            'a movement in a condition' => ['@media print { @keyframes a { to { top: 0 } } }'],
            'a step that is no step' => ['@keyframes a { p { top: 0 } }'],
            'a step with more weight' => ['@keyframes a { to { top: 0 !important } }', 'top: ... !important'],
            'a layer over the page' => ['p { mix-blend-mode: multiply } b { z-index: 10 }', '10'],
            'a layer over the page from a variable' => ['p { mix-blend-mode: multiply; z-index: var(--a); --a: 99 }', 'var(--site_card_a)'],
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
        $refused = fn (string $markup): array => array_map(fn (Violation $violation): array => [$violation->rule, $violation->found], self::read($markup, $style, children: ['*'])[1]);

        $this->assertSame([], self::read('<div class="a"></div>', $style)[1]);
        $this->assertSame([['style', $found]], $refused('<div class="a"><slot></slot></div>'));
        $this->assertSame([['style', $found]], $refused('<div class="a"><div><slot></slot></div></div>'));
        // Beside the slot it reaches nothing in it.
        $this->assertSame([], $refused('<p class="a"></p><slot></slot>'));
    }

    #[TestWith(['a:hover { text-decoration: underline }', false])]
    #[TestWith(['.b, a { text-decoration: underline }', false])]
    #[TestWith(['.a { text-decoration: none }', false])]
    #[TestWith(['section p { text-decoration: underline }', false])]
    #[TestWith(['section.b { text-decoration: underline }', false])]
    #[TestWith(['.b , section { text-decoration: underline }', true])]
    #[TestWith(['p > * { text-decoration: underline }', true])]
    #[TestWith([':is(.a) { text-decoration: underline }', true])]
    #[TestWith(['#part.a { text-decoration: underline }', true])]
    #[TestWith(['.loud { text-decoration: underline }', true])]
    #[TestWith(['@keyframes a { to { text-decoration: underline } }', true])]
    public function test_what_does_not_hold_the_slot_can_have_a_line(string $style, bool $isRefused): void
    {
        $violations = self::read('<section class="a" id="part"><div class="{{tone}}"><slot></slot></div></section>', $style, children: ['*'])[1];

        $this->assertSame($isRefused ? ['text-decoration'] : [], array_column($violations, 'found'), json_encode($violations) ?: '');
    }

    public function test_an_image_of_the_style_is_a_prop_of_an_image(): void
    {
        [$drawing, $violations] = self::read('<p></p>', 'p { background-image: url({{photo}}), url({{photo}}) }');
        $this->assertSame([], $violations);
        $this->assertEquals([(object) ['prop' => 'photo', 'format' => 'image']], $drawing->images);

        foreach (['words' => 'words', 'anywhere' => 'anywhere', 'link' => 'link', 'missing' => 'missing'] as $name) {
            $this->assertSame([['prop', $name]], array_map(fn (Violation $violation): array => [$violation->rule, $violation->found], self::read('<p></p>', "p { background: url({{{$name}}}) }")[1]));
        }
    }

    public function test_a_block_that_mixes_its_colours_with_the_page_says_so(): void
    {
        $this->assertTrue(self::read('<p></p>', 'p { mix-blend-mode: multiply; z-index: 9 }')[0]->blends);
        $this->assertObjectNotHasProperty('blends', self::read('<p></p>', 'p { mix-blend-mode: normal; z-index: 99 }')[0]);
    }

    public function test_a_place_has_the_name_that_the_page_gives(): void
    {
        [$drawing, $violations] = self::read('<section id="{{place}}"></section>');

        $this->assertSame([], $violations);
        $this->assertEquals((object) ['prop' => 'place'], $drawing->nodes[0]->attributes->id);
    }

    public function test_an_action_that_can_miss_is_refused(): void
    {
        $manifest = self::manifest('<button action="{{open}}">1</button>', '', [], ['open' => self::ACTION]);
        $this->assertSame([], MarkupFilter::read($manifest)[1]);

        $manifest->props->required = [];
        $this->assertSame(['open'], array_column(MarkupFilter::read($manifest)[1], 'found'));
    }

    public function test_every_mistake_of_a_style_is_reported_at_once(): void
    {
        [, $violations] = self::read('<p></p>', ':root { zoom: 2; color: red; position: fixed } p { behavior: a }');

        $this->assertSame([':root', 'zoom', 'fixed', 'behavior'], array_column($violations, 'found'));

        // Also after what cannot be read.
        [, $violations] = self::read('<p></p>', '@import "a.css"; @font-face { font-family: a; src: url(a) } p { color: \\72 ed; zoom: 2 } p { b { top: 0 } zoom: 3; behavior: a } '
            .'@media print { @layer a { p { top: 0 } } p { direction: rtl } } b } i { position: fixed; color: (red } u { field-sizing: content }');

        $this->assertSame(['\\72 ed; zoom: 2 } p { b { top: 0 } zoom: 3; behavior: a } @m', '@import', '@font-face', 'zoom', 'b {', 'behavior', '@layer', 'direction', 'b }', 'fixed', 'color: (red }', 'field-sizing'], array_column($violations, 'found'));
    }

    public function test_every_mistake_of_a_markup_is_reported_at_once(): void
    {
        [, $violations] = self::read('<video src="{{photo}}"><p onclick="a" class="{{words}}">Hello</p></video><!-- a --><form></form><p class=a>1</p><a href="/a">1</a><img src="{{photo}}">');

        $this->assertSame(['<!-- a --><form></form><p class=a>1</p><a href="/a">1</a><im', '<p class=a>1</p><a href="/a">1</a><img src="{{photo}}">', '<video>', '<form>'], array_slice(array_column($violations, 'found'), 0, 4));

        [, $violations] = self::read('<video src="{{photo}}"><p onclick="a" class="{{words}}">Hello</p></video><form><a href="/a">1</a></form><img src="{{photo}}">');

        $this->assertSame(['<video>', '<form>', '<p onclick>', 'words', 'Hello', 'href="/a"', '<img>'], array_column($violations, 'found'));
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
        $stop = ['animation-duration: 0.01ms !important', 'animation-delay: 0s !important', 'animation-iteration-count: 1 !important', 'transition-duration: 0s !important', 'transition-delay: 0s !important', 'animation-timeline: auto !important', 'scroll-behavior: auto !important'];

        foreach ([
            '[data-markup] {' => ['position: relative', 'isolation: isolate', 'overflow: clip', 'contain: content', 'max-width: 100%'],
            "[data-markup='still'], :root[data-movement='paused'] [data-markup] {" => ['--markup-fill: none'],
            ":root:not([data-calm], [data-movement='playing']) [data-markup] {" => ['--markup-fill: none'],
            '@supports not (animation-timeline: scroll()) { [data-markup] {' => ['--markup-fill: none'],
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
     * @param  list<array{string, string|null}>|null  $expected
     */
    #[DataProvider('frames')]
    public function test_the_height_of_an_image_is_read_from_the_style(string $style, ?array $expected): void
    {
        [$drawing, $violations] = self::read('<div class="hero"><div class="scene"><img class="photo" src="{{photo}}" alt="" /></div></div>', $style);

        $this->assertSame([], $violations);
        $this->assertSame($expected, $drawing->nodes[0]->children[0]->children[0]->frame ?? null);
    }

    /**
     * @return array<string, array{string, list<array{string, string|null}>|null}>
     */
    public static function frames(): array
    {
        $fills = '.photo { position: absolute; height: 100%; object-fit: cover }';

        return [
            'its own' => ['.photo { height: 70svh; object-fit: cover }', [['', '70svh']]],
            'of the element that it is placed in' => [".hero { position: relative; min-height: 100svh } $fills", [['', '(1 * 100svh)']]],
            'through one that is stretched' => [".hero { position: relative; height: max(20rem, 60vw) } .scene { position: absolute; inset: 0 } $fills", [['', '(1 * max(20rem, 60vw))']]],
            'with a least and a most' => ['.photo { height: 90vh; min-height: 400px; max-height: 900px !important }', [['', 'min(max(90vh, 400px), 900px)']]],
            'by the width of the window, with a variable' => [
                ".hero { --tall: 60vw; position: relative; height: var(--tall) } $fills @media (max-width: 760px) { .hero { --tall: 500px } } @media (max-width: 540px) { .photo { height: 89% } }",
                [['(max-width: 540px)', '(0.89 * (500px))'], ['(max-width: 760px)', '(1 * (500px))'], ['', '(1 * (60vw))']],
            ],
            'only on a phone' => ['.photo { width: 100% } @media (max-width: 540px) { .photo { height: 80vh } }', [['(max-width: 540px)', '80vh'], ['', null]]],
            'a part that is no image' => ['.photo::before, .photo:hover { height: 100vh }', null],
            'all of it is shown' => ['.photo { height: 100vh; object-fit: contain }', null],
            'a ratio' => ['.photo { width: 100%; aspect-ratio: 2; object-fit: cover }', null],
            'a percentage of what has no height, or only a least one' => ['.scene { min-height: 100vh } .photo { height: 100% }', null],
            'a size of the font' => ['.photo { height: 20em }', null],
            'a condition that is not one of the window alone' => ['@media screen and (max-width: 540px) { .photo { height: 80vh } } @container (width > 1px) { .photo { height: 80vh } }', null],
            'another height under a condition that "sizes" cannot have' => ['.hero { height: 100svh } .scene, .photo { height: 100% } @media screen and (max-width: 600px) { .hero { height: 260px } }', null],
            'another height under two conditions' => ['.photo { height: 100svh } @media (max-width: 600px), (max-height: 400px) { .photo { max-height: 260px } }', null],
            'another height in a container' => ['.photo { height: 100svh } @container (width < 600px) { .photo { height: 260px } }', null],
            'a variable of the height where something is supported' => ['.hero { --tall: 100svh } .photo { height: var(--tall) } @supports (display: grid) { .hero { --tall: 260px } }', null],
            'another place under a condition that "sizes" cannot have' => [".hero { position: relative; height: 100svh } .scene { height: 50svh } $fills @media screen and (max-width: 600px) { .scene { position: relative } }", null],
            'the height known again after one that is not' => [
                '.photo { height: 100svh } @media screen and (max-width: 900px) { .photo { height: 60svh } } @media (max-width: 600px) { .photo { height: 260px } }',
                [['(max-width: 600px)', '260px'], ['', null]],
            ],
            'nothing of the height under such a condition' => [
                '.photo { height: 100svh } @media screen and (max-width: 600px) { .hero { --gap: 1rem } .photo { width: 50% } .other { height: 1px } }', [['', '100svh']],
            ],
            'on paper' => ['.photo { height: 100svh } @media print { .photo { height: 10rem } }', [['', '100svh']]],
            'the same height under two conditions apart' => [
                '.photo { height: 100svh } @media (max-width: 900px) { .photo { height: 60svh } } @media (min-width: 1600px) { .photo { height: 60svh } }',
                [['(min-width: 1600px)', '60svh'], ['(max-width: 900px)', '60svh'], ['', '100svh']],
            ],
            'conditions that never hold together' => [
                '.photo { height: 60svh } @media (max-width: 600px) { .photo { height: 320px } } @media (min-width: 40em) and (max-width: 1100px) { .photo { max-height: 500px } } @media (min-width: 1200px) { .photo { min-height: 700px } }',
                [['(min-width: 1200px)', 'max(60svh, 700px)'], ['(min-width: 40em) and (max-width: 1100px)', 'min(60svh, 500px)'], ['(max-width: 600px)', '320px'], ['', '60svh']],
            ],
            'a condition for something else' => ['.photo { height: 60svh } @media (max-width: 600px) { .other { height: 320px } }', [['', '60svh']]],
            'more conditions than are read' => [
                '.photo { height: 60svh }'.implode('', array_map(fn (int $width): string => " @media (max-width: {$width}px) { .photo { height: {$width}px } }", range(1000, 400, -50))), null,
            ],
            'a variable of itself' => ['.photo { --a: calc(var(--a) + var(--a)); height: var(--a) }', null],
        ];
    }

    /**
     * @param  list<string>  $children
     * @return array{stdClass, list<Violation>}
     */
    private static function read(string $markup, string $style = '', array $children = []): array
    {
        // A prop that the markup leaves out is a mistake of its own.
        $props = array_filter(self::PROPS, fn (string $name): bool => preg_match("~\{\{\s*$name\s*}}~", $markup.$style) === 1, ARRAY_FILTER_USE_KEY);

        return MarkupFilter::read(self::manifest($markup, $style, $children, $props));
    }

    /**
     * @param  list<string>  $children
     * @param  array<string, array<string, mixed>>  $props
     */
    private static function manifest(string $markup, string $style, array $children, array $props): stdClass
    {
        return json_decode((string) json_encode([
            'type' => 'site/card', 'markup' => $markup, 'style' => $style, 'children' => $children, 'props' => ['type' => 'object', 'required' => array_keys($props), 'properties' => (object) $props],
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
