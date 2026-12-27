<?php

namespace Tests\Feature\Blocks;

use App\BlockTexts;
use App\Models\Page;
use App\PageWarnings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Blocks\Verifier;
use Narvi\Core\Pages\Markdown;
use Tests\InstallsBlocks;
use Tests\TestCase;

class MarkupBlockTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    public function test_the_example_passes_every_check(): void
    {
        $report = (new Verifier(base_path()))->verify(base_path('tests/fixtures/markup'));

        $this->assertSame([], $report->violations);
        $this->assertSame([], $report->skipped);
        $this->assertCount(1, $report->blocks);
    }

    public function test_a_page_gets_the_block_as_a_tree_and_its_text_as_a_prop(): void
    {
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/growth-ring' => self::ring()]));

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
        $ring = self::ring(['markup' => '<a href="{{more}}">{{label}}</a>', 'style' => '']);
        $manifest = json_decode($ring['block.json']);
        $manifest->props->properties->more = ['type' => 'string', 'role' => 'link', 'pattern' => SchemaValidator::ADDRESS, 'description' => 'Where it leads.'];
        $manifest->props->properties->label->role = 'label';
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/growth-ring' => ['block.json' => (string) json_encode($manifest)] + $ring]));

        $links = PageWarnings::read([self::pageBlock('site/growth-ring', ['label' => 'More', 'more' => '/about'])], $this->app->make(BlockRegistry::class))['links'];

        $this->assertSame([['/about', '/0/props/more']], $links);
    }

    public function test_the_drawings_count_in_the_size_of_a_page(): void
    {
        $this->app->make(Installer::class)->install(['site/growth-ring' => self::ring()]);
        $registry = $this->app->make(BlockRegistry::class);
        $block = self::pageBlock('site/growth-ring', ['label' => 'A']);
        [$budget, $bytes] = [2, 2000];

        $this->assertSame([], $registry->check($block, 'page', '', $budget, $bytes));
        $this->assertSame('size', $registry->check($block, 'page', '', $budget, $bytes)[0]->rule);
    }

    public function test_a_block_that_the_filter_refuses_is_not_installed(): void
    {
        $violations = $this->app->make(Installer::class)->install(['site/growth-ring' => self::ring(['markup' => '<p onclick="x()">{{label}}</p>', 'style' => 'p { position: fixed }'])]);

        $this->assertSame(['site/growth-ring/block.json /markup attribute', 'site/growth-ring/block.json /style style'], array_map(fn ($violation): string => "$violation->file $violation->path $violation->rule", $violations));
        $this->assertSame([], $this->installedFiles());
    }

    /**
     * @param  array<string, string>  $manifest
     * @return array<string, string>
     */
    private static function ring(array $manifest = []): array
    {
        $directory = base_path('tests/fixtures/markup/site/growth-ring');

        return [
            'block.json' => (string) json_encode([...(array) json_decode((string) file_get_contents("$directory/block.json")), ...$manifest]),
            'fixtures.json' => (string) file_get_contents("$directory/fixtures.json"),
        ];
    }
}
