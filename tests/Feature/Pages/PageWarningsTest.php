<?php

namespace Tests\Feature\Pages;

use App\Models\Media;
use App\Models\Page;
use App\PageWarnings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Pages\PageValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Tests\TestCase;

class PageWarningsTest extends TestCase
{
    use RefreshDatabase;

    private static int $id = 0;

    /**
     * @param  list<stdClass>  $blocks
     * @param  list<string>  $expected
     */
    #[DataProvider('pages')]
    public function test_what_is_allowed_and_likely_a_mistake_is_said(array $blocks, array $expected): void
    {
        Page::factory()->create(['path' => '/about', 'blocks' => [self::block('core/box', ['anchor' => 'team'])]]);
        $registry = $this->app->make(BlockRegistry::class);
        $this->assertSame([], (new PageValidator($registry))->check($blocks));

        $this->assertSame($expected, array_map(
            fn ($warning): string => "$warning->path [$warning->rule]",
            PageWarnings::for($blocks, $registry, '/services'),
        ));
    }

    public function test_an_empty_block_is_named_as_the_author_sees_it(): void
    {
        $blocks = [self::block('core/section'), self::block('core/section', [], [self::block('core/grid', [], [self::block('core/box')]), self::block('core/box')])];

        $this->assertSame(['This section is empty', 'This column is empty', 'This box is empty'], array_map(
            fn ($warning): string => strstr($warning->message, ',', true) ?: '',
            PageWarnings::for($blocks, $this->app->make(BlockRegistry::class)),
        ));
    }

    public function test_an_image_that_the_library_does_not_have_is_said(): void
    {
        Media::query()->create([
            'path' => 'media/oak.png', 'name' => 'oak.png', 'mime_type' => 'image/png', 'size' => 1, 'width' => 900, 'height' => 900,
        ])->forceFill(['variants' => [['width' => 480, 'path' => 'media/oak-480.webp', 'bytes' => 1]], 'share' => ['path' => 'media/oak-share.jpg', 'width' => 900, 'height' => 900, 'bytes' => 1]])->save();
        $image = fn (string $src): stdClass => self::block('core/image', ['src' => $src, 'alt' => 'x']);
        $blocks = [
            ...array_map($image, ['/storage/media/oak.png', '/storage/media/oak-480.webp', '/storage/media/oak-share.jpg', '/storage/media/%6Fak%2Epng', '/images/oak.png', 'https://example.com/storage/media/none.png']),
            ...array_map($image, ['/storage/media/none.png', '/storage/media/oak-960.webp', '/storage/media/%00%FF.png']),
            self::block('core/section', [], [self::block('core/gallery', ['images' => [['src' => '/storage/media/oak.png', 'alt' => 'x'], ['src' => '/storage/media/none.png', 'alt' => 'x']]])]),
        ];
        $registry = $this->app->make(BlockRegistry::class);
        $this->assertSame([], (new PageValidator($registry))->check($blocks));

        $warnings = PageWarnings::for($blocks, $registry);

        $this->assertSame(['/6/props/src', '/7/props/src', '/8/props/src', '/9/children/0/props/images/1/src'], array_column($warnings, 'path'));
        $this->assertSame([['image'], '/storage/media/none.png'], [array_values(array_unique(array_column($warnings, 'rule'))), $warnings[0]->found]);
    }

    public function test_the_links_and_headings_are_read_as_visitors_see_them(): void
    {
        $blocks = [
            self::block('core/hero', ['title' => 'Hello', 'text' => 'See [this](/a).', 'buttonLabel' => 'Go', 'buttonHref' => '/b']),
            self::block('core/section', [], [self::block('core/card', ['title' => 'Card']), self::block('core/styled-text', ['text' => 'x', 'level' => 4])]),
            self::block('core/dialog', ['label' => 'Open', 'title' => 'Window']),
            self::block('core/image', ['src' => '/a.png', 'alt' => ' ']),
            self::block('nowhere/block', ['href' => '/c']),
        ];

        $read = PageWarnings::read($blocks, $this->app->make(BlockRegistry::class));

        $this->assertEqualsCanonicalizing([['/a', '/0'], ['/b', '/0']], $read['links']);
        $this->assertSame([[1, '/0'], [3, '/1/children/0/props/title'], [4, '/1/children/1/props/level'], [2, '/2/props/title']], $read['headings']);
        $this->assertSame(['/3/props/alt'], $read['emptyAlts']);
        $this->assertContains('core/card', $read['types']);
    }

    /**
     * @return array<string, array{list<stdClass>, list<string>}>
     */
    public static function pages(): array
    {
        $link = fn (string $href): stdClass => self::block('core/button', ['label' => 'Go', 'href' => $href]);
        $hero = fn (): stdClass => self::block('core/hero', ['title' => 'Hello', 'text' => 'Welcome.', 'buttonLabel' => 'Go', 'buttonHref' => '/services#nowhere']);
        $title = fn (): stdClass => self::block('core/styled-text', ['text' => 'Hello', 'level' => 1]);
        $wide = fn (string $columns, string $span): stdClass => self::block('core/grid', ['columns' => $columns], [self::block('core/box', [], [self::block('core/divider')]), self::block('core/box', ['columnSpan' => $span], [self::block('core/divider')])]);

        return [
            'nothing' => [[$title(), self::block('core/box', ['anchor' => 'prices']), $link('/services#prices'), $link('/services?a=1#prices'), $link('/about#team'), $link('/about'), $link('/later#x'), $link('https://example.com/#x')], []],
            'a link to an anchor that is not there' => [[$link('/services#prices'), $link('/about#prices'), self::block('core/box', ['anchor' => 'team']), $link('/about#teams')], ['/0/props/href [anchor]', '/1/props/href [anchor]', '/3/props/href [anchor]']],
            'a link in a list' => [[self::block('core/nav', ['label' => 'Main', 'links' => [['label' => 'A', 'href' => '/'], ['label' => 'B', 'href' => '/services#b']]])], ['/0/props/links/1/href [anchor]']],
            'a link inside a text' => [[self::block('core/text', ['text' => 'See [the prices](/services#prices).']), self::block('core/styled-text', ['text' => '[not a link](/services#prices)'])], ['/0/props/text [anchor]']],
            'HTML in a text' => [[self::block('core/list', ['items' => ['a < b > c', 'a <br/> b']]), self::block('core/hero', ['title' => '<b>Hello</b>', 'text' => '<strong class="x">Hi</strong>', 'buttonLabel' => 'Go', 'buttonHref' => '/'])], ['/0/props/items/1 [html]', '/1 [html]']],
            'two boxes with one anchor' => [[self::block('core/box', ['anchor' => 'a']), self::block('core/section', [], [self::block('core/box', ['anchor' => 'a'])])], ['/1/children/0/props/anchor [anchor]']],
            'two titles of level 1, one in a composite' => [[$title(), $hero()], ['/1 [heading]', '/1 [anchor]']],
            'a box wider than its grid' => [[$wide('halves', 'three'), $wide('one-two', 'three'), $wide('thirds', 'three'), $wide('halves', 'two'), $wide('halves', 'all')], ['/0/children/1/props/columnSpan [columns]', '/1/children/1/props/columnSpan [columns]']],
            'what holds blocks and has none' => [
                [
                    self::block('core/section'),
                    self::block('core/section', [], [self::block('core/grid', [], [self::block('core/box', [], [self::block('core/divider')]), self::block('core/box')]), self::block('core/stack'), $hero()]),
                    self::block('core/section', [], [self::block('core/box', ['anchor' => 'here']), self::block('core/spacer')]),
                ],
                ['/0 [empty]', '/1/children/0/children/1 [empty]', '/1/children/1 [empty]', '/1/children/2 [anchor]'],
            ],
            'a box in a dialog, which no link opens' => [
                [$link('/services#sizes'), self::block('core/dialog', ['label' => 'A', 'title' => 'A'], [self::block('core/stack', [], [self::block('core/box', ['anchor' => 'sizes'])])])],
                ['/0/props/href [anchor]'],
            ],
            'a long text from top to bottom' => [
                array_map(fn (int $length, string $direction): stdClass => self::block('core/styled-text', ['text' => str_repeat('春', $length), 'direction' => $direction]), [20, 21, 21], ['vertical', 'vertical', 'horizontal']),
                ['/1/props/direction [direction]'],
            ],
            'a dialog with nothing in it' => [
                [self::block('core/dialog', ['label' => 'A', 'title' => 'A'])],
                ['/0 [empty]'],
            ],
            'a window without a button that nothing opens' => [
                [
                    self::block('core/dialog', ['title' => 'A'], [self::block('core/divider')]),
                    self::block('core/dialog', ['title' => 'B'], [self::block('core/divider')], 'opened'),
                    self::block('core/dialog', ['title' => 'C'], [self::block('core/button', ['label' => 'Close', 'action' => ['do' => 'close', 'target' => 'closed']])], 'closed'),
                    self::block('core/styled-text', ['text' => 'More', 'action' => ['do' => 'open', 'target' => 'opened']]),
                ],
                ['/0 [action]', '/2 [action]'],
            ],
            'a navigation without a menu' => [
                [
                    self::block('core/nav', ['label' => 'A', 'links' => [['label' => 'A', 'href' => '/']]], id: 'plain'),
                    self::block('core/nav', ['label' => 'B', 'links' => [['label' => 'A', 'href' => '/']], 'fold' => 'phone'], id: 'folds'),
                    ...array_map(fn (string $id): stdClass => self::block('core/button', ['label' => 'Menu', 'action' => ['do' => 'toggle', 'target' => $id]]), ['plain', 'folds']),
                ],
                ['/2/props/action [action]'],
            ],
            'a press that acts where nobody sees it' => [
                [
                    self::block('core/carousel', ['label' => 'A'], [self::block('core/divider')], 'page'),
                    self::block('core/dialog', ['label' => 'A', 'title' => 'A'], [
                        self::block('core/carousel', ['label' => 'A'], [self::block('core/divider')], 'inside'),
                        ...array_map(fn (string $id): stdClass => self::block('core/button', ['label' => 'Next', 'action' => ['do' => 'next', 'target' => $id]]), ['page', 'inside']),
                        self::block('core/button', ['label' => 'Other', 'action' => ['do' => 'open', 'target' => 'other']]),
                    ]),
                    self::block('core/dialog', ['label' => 'B', 'title' => 'B'], [self::block('core/divider')], 'other'),
                    self::block('core/button', ['label' => 'Next', 'action' => ['do' => 'next', 'target' => 'inside']]),
                ],
                ['/1/children/1/props/action [action]', '/3/props/action [action]'],
            ],
            'a press that acts on the page after it closed its window' => [
                [
                    self::block('core/carousel', ['label' => 'A'], [self::block('core/divider')], 'page'),
                    self::block('core/dialog', ['label' => 'A', 'title' => 'A'], [
                        self::block('core/button', ['label' => 'Next', 'action' => ['do' => 'close', 'target' => 'window', 'next' => [['do' => 'next', 'target' => 'page']]]]),
                    ], 'window'),
                ],
                [],
            ],
            'tabs with more or fewer children than labels' => [
                [self::block('core/tabs', ['label' => 'A', 'labels' => ['a', 'b']], [$wide('halves', 'one'), $wide('halves', 'one')]), self::block('core/tabs', ['label' => 'A', 'labels' => ['a', 'b']], [$wide('halves', 'one')]), self::block('core/tabs', ['label' => 'A', 'labels' => ['a', 'b']])],
                ['/1/props/labels [tabs]', '/2/props/labels [tabs]'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  list<stdClass>  $children
     */
    private static function block(string $type, array $props = [], array $children = [], ?string $id = null): stdClass
    {
        return (object) ['id' => $id ?? 'b'.self::$id++, 'type' => $type, 'version' => 1, 'props' => json_decode((string) json_encode((object) $props)), 'children' => $children];
    }
}
