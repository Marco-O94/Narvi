<?php

namespace Tests\Feature\Blocks;

use App\BlockTexts;
use App\Models\BlockReview;
use App\Models\Media;
use App\Models\Page;
use App\PageWarnings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Narvi\Core\Blocks\Actions;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Blocks\MarkupFilter;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Blocks\Verifier;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\Markdown;
use stdClass;
use Tests\InstallsBlocks;
use Tests\TestCase;

class MarkupBlockTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    /**
     * It renders them too, so what the filter takes is what the browser draws.
     */
    public function test_the_examples_pass_every_check_and_hold_every_element(): void
    {
        $report = (new Verifier(base_path()))->verify(base_path('tests/fixtures/markup'));

        $this->assertSame([], $report->violations);
        $this->assertSame([], $report->skipped);
        $this->assertCount(3, $report->blocks);

        $markup = json_decode((string) file_get_contents(base_path('tests/fixtures/markup/site/every-element/block.json')))->markup;

        foreach ([...MarkupFilter::lists()->html, ...MarkupFilter::lists()->svg] as $element) {
            $this->assertMatchesRegularExpression("~<$element\b~", $markup);
        }
    }

    public function test_a_page_gets_the_block_as_a_tree_and_its_text_as_a_prop(): void
    {
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/growth-ring' => self::markup()]));

        BlockReview::answer($this->app->make(BlockRegistry::class)->blocks['site/growth-ring'], 'approved');

        $block = self::pageBlock('site/growth-ring', ['label' => 'Forty years <b>']);
        Page::factory()->published()->create(['path' => '/ring', 'blocks' => [$block]]);

        $this->withoutVite()->get('/ring')->assertOk()
            ->assertDontSee('<figure', escape: false)
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->where('blocks.0.type', 'site/growth-ring')
                ->where('blocks.0.props.label', 'Forty years <b>')
                ->where('blocks.0.drawing.nodes.0.tag', 'figure')
                ->where('blocks.0.drawing.style', fn (string $style): bool => str_starts_with($style, '@scope ('))
                ->missing('blocks.0.markup'));

        $registry = $this->app->make(BlockRegistry::class);
        $this->assertStringContainsString("\n\nForty years \\<b>\n", (new Markdown($registry))->of('Ring', [$registry->expand($block)]));
        $this->assertSame(['Forty years <b>'], array_keys($this->app->make(BlockTexts::class)->in([$block])));
    }

    public function test_a_link_is_known_by_the_role_of_its_prop(): void
    {
        $ring = self::markup(['markup' => '<a href="{{more}}">{{label}}</a>', 'style' => '']);
        $manifest = json_decode($ring['block.json']);
        $manifest->props->properties->more = ['type' => 'string', 'role' => 'link', 'pattern' => SchemaValidator::ADDRESS, 'description' => 'Where it leads.'];
        $manifest->props->properties->label->role = 'label';
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/growth-ring' => ['block.json' => (string) json_encode($manifest)] + $ring]));

        BlockReview::answer($this->app->make(BlockRegistry::class)->blocks['site/growth-ring'], 'approved');

        $links = PageWarnings::read([self::pageBlock('site/growth-ring', ['label' => 'More', 'more' => '/about'])], $this->app->make(BlockRegistry::class))['links'];

        $this->assertSame([['/about', '/0/props/more']], $links);
    }

    public function test_a_block_goes_in_the_place_that_it_names(): void
    {
        $registry = $this->withCover();
        $ring = self::pageBlock('site/growth-ring', ['label' => 'A']);
        $cover = self::coverBlock([(object) [...(array) $ring, 'slot' => 'menu'], $ring]);

        $this->assertSame([], $registry->check($cover, 'page', ''));
        $this->assertSame(['menu', ''], $registry->expand($cover)->drawing->slots);
        $this->assertSame(['menu', null], array_map(fn (stdClass $child): ?string => $child->slot ?? null, $registry->expand($cover)->children));

        $cover->children[0]->slot = 'side';
        $cover->children[1] = self::pageBlock('core/box', [], [(object) [...(array) $ring, 'slot' => 'menu']]);
        $this->assertSame([['/children/0/slot', 'side'], ['/children/1/children/0/slot', 'menu']], array_map(fn (Violation $violation): array => [$violation->path, $violation->found], $registry->check($cover, 'page', '')));

        $fixtures = str_replace('"slot": "menu"', '"slot": "side"', self::cover()['fixtures.json']);
        $this->assertSame(['slot'], array_column($this->app->make(Installer::class)->install(['site/photo-cover' => ['fixtures.json' => $fixtures] + self::cover()]), 'rule'));
    }

    public function test_a_composite_stays_in_its_place(): void
    {
        $registry = $this->withCover();
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/note' => [
            'block.json' => (string) json_encode([
                'contract' => 1, 'type' => 'site/note', 'version' => 1, 'kind' => 'composite', 'title' => 'Note', 'description' => 'A box with nothing in it.',
                'props' => ['type' => 'object', 'additionalProperties' => false, 'properties' => new stdClass], 'children' => [],
                'tree' => ['type' => 'core/box', 'version' => 1, 'props' => new stdClass, 'children' => []],
            ]),
            'fixtures.json' => '[{"name": "default", "props": {}}]',
        ]]));

        $child = $this->app->make(BlockRegistry::class)->expand(self::coverBlock([(object) [...(array) self::pageBlock('site/note'), 'slot' => 'menu']]))->children[0];

        $this->assertSame(['core/box', 'menu'], [$child->type, $child->slot]);
    }

    public function test_a_part_that_is_pressed_acts_on_a_block_of_the_page(): void
    {
        $registry = $this->withCover();
        $cover = self::coverBlock();
        $window = self::window();
        $actions = new Actions($registry);

        $this->assertSame([], $actions->check([$cover, $window], 'page'));
        $this->assertSame(['/0/props/open/target'], array_column($actions->check([$cover], 'page'), 'path'));
    }

    public function test_a_link_and_a_button_of_one_block_are_two_presses(): void
    {
        $manifest = json_decode(self::cover()['block.json']);
        $manifest->markup .= '<a href="{{to}}">{{title}}</a>';
        $manifest->props->properties->to = ['type' => 'string', 'role' => 'link', 'pattern' => SchemaValidator::ADDRESS, 'default' => '/', 'description' => 'Where it leads.'];
        $this->withCover(['block.json' => (string) json_encode($manifest)] + self::cover());

        $cover = self::coverBlock();
        $cover->props->to = '/about';

        $this->assertSame([], $this->app->make(BlockRegistry::class)->check($cover, 'page', ''));
    }

    public function test_a_link_leads_to_a_part_of_a_block(): void
    {
        $registry = $this->withCover();
        $link = self::pageBlock('core/button', ['label' => 'Go', 'href' => '/haru#cover']);
        $rules = fn (stdClass ...$blocks): array => array_column(array_filter(PageWarnings::for(array_values($blocks), $registry, '/haru'), fn (Violation $warning): bool => $warning->rule === 'anchor'), 'path');

        $this->assertSame([], $rules($link, self::coverBlock()));
        $this->assertSame(['/2/props/place'], $rules($link, self::coverBlock(), self::coverBlock()));
        $this->assertSame(['/0/props/href'], $rules($link));
    }

    public function test_the_first_image_of_a_page_is_not_a_pattern(): void
    {
        $paper = self::image(4000, 4000);
        $photo = self::image(1600, 900);
        $mark = self::image(200, 200);
        $this->withCover();

        $cover = self::coverBlock();
        $cover->props->paper = $paper->src();
        $cover->props->photo = $photo->src();
        Page::factory()->published()->create(['path' => '/haru', 'blocks' => [$cover, self::window()]]);
        $this->withoutVite()->get('/haru')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('lead', $photo->src())->has('images', 2));

        $cover->props->photo = $mark->src();
        Page::factory()->published()->create(['path' => '/mark', 'blocks' => [$cover, self::window()]]);
        $this->get('/mark')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('lead', null));
    }

    public function test_the_first_image_is_preloaded_in_the_size_that_its_frame_asks(): void
    {
        $manifest = json_decode(self::cover()['block.json']);
        $manifest->style .= '.tile { height: 100svh } @media (max-width: 540px) { .tile { height: 90vh } }';
        $photo = self::image(1600, 900);
        $photo->forceFill(['variants' => [['width' => 480, 'path' => 'media/a-480.webp', 'bytes' => 1]]])->save();
        $this->withCover(['block.json' => (string) json_encode($manifest)] + self::cover());

        $cover = self::coverBlock();
        $cover->props->photo = $photo->src();
        Page::factory()->published()->create(['path' => '/haru', 'blocks' => [$cover, self::window()]]);

        $sizes = '(max-width: 540px) max(100vw, calc(1.7778 * ((1 * 90vh)))), max(100vw, calc(1.7778 * ((1 * 100svh))))';
        $this->withoutVite()->get('/haru')
            ->assertSeeHtml('<link rel="preload" as="image" imagesrcset="/storage/media/a-480.webp 480w" imagesizes="'.$sizes.'" fetchpriority="high">')
            // BlockImage writes the same.
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('images', fn (mixed $images): bool => data_get(json_decode((string) json_encode($images), true), [$photo->src(), 'sizes']) === $sizes));
    }

    private static function window(): stdClass
    {
        return (object) [...(array) self::pageBlock('core/dialog', ['title' => 'Kyoto', 'label' => 'Open']), 'id' => 'kyoto'];
    }

    private static function image(int $width, int $height): Media
    {
        return Media::query()->create(['path' => "media/$width.jpg", 'name' => 'a.jpg', 'mime_type' => 'image/jpeg', 'size' => 1, 'width' => $width, 'height' => $height]);
    }

    /**
     * @param  array<string, string>|null  $files
     */
    private function withCover(?array $files = null): BlockRegistry
    {
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/growth-ring' => self::markup(), 'site/photo-cover' => $files ?? self::cover()]));

        foreach (['site/growth-ring', 'site/photo-cover'] as $type) {
            BlockReview::answer($this->app->make(BlockRegistry::class)->blocks[$type], 'approved');
        }

        return $this->app->make(BlockRegistry::class);
    }

    /**
     * @param  list<stdClass>  $children
     */
    private static function coverBlock(array $children = []): stdClass
    {
        return self::pageBlock('site/photo-cover', ['title' => 'Kyoto', 'photo' => '/images/example.svg', 'open' => (object) ['do' => 'open', 'target' => 'kyoto'], 'place' => 'cover'], $children);
    }

    public function test_the_drawings_count_in_the_size_of_a_page(): void
    {
        $this->app->make(Installer::class)->install(['site/growth-ring' => self::markup()]);
        $registry = $this->app->make(BlockRegistry::class);
        $block = self::pageBlock('site/growth-ring', ['label' => 'A']);
        [$budget, $bytes] = [2, 2000];

        $this->assertSame([], $registry->check($block, 'page', '', $budget, $bytes));
        $this->assertSame('size', $registry->check($block, 'page', '', $budget, $bytes)[0]->rule);
    }

    public function test_a_block_that_the_filter_refuses_is_not_installed(): void
    {
        $violations = $this->app->make(Installer::class)->install(['site/growth-ring' => self::markup(['markup' => '<p onclick="x()">{{label}}</p>', 'style' => 'p { position: fixed }'])]);

        $this->assertSame(['site/growth-ring/block.json /markup attribute', 'site/growth-ring/block.json /style style'], array_map(fn ($violation): string => "$violation->file $violation->path $violation->rule", $violations));
        $this->assertSame([], $this->installedFiles());
    }
}
