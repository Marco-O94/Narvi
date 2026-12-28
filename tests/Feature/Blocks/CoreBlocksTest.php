<?php

namespace Tests\Feature\Blocks;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Blocks\Verifier;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\InstallsBlocks;
use Tests\TestCase;

class CoreBlocksTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    public function test_the_blocks_of_this_repository_pass_every_check(): void
    {
        $report = (new Verifier(base_path()))->verify(base_path('blocks'));

        $this->assertSame(
            [
                'badge', 'box', 'button', 'call-to-action', 'card', 'carousel', 'columns', 'countdown', 'dialog', 'divider', 'faq', 'feature-grid', 'gallery',
                'grid', 'heading', 'hero', 'hero-with-image', 'icon', 'image', 'language-switch', 'list', 'map', 'motion-toggle', 'nav', 'page-content', 'quote', 'section', 'spacer',
                'stack', 'styled-text', 'tabs', 'text', 'video',
            ],
            // The others are copies of the blocks of modules.
            array_map(basename(...), array_values(array_filter($report->blocks, fn (string $block): bool => str_starts_with($block, 'blocks/core/')))),
        );
        $this->assertSame([], $report->violations);
        $this->assertSame([], $report->skipped);
    }

    public function test_the_example_images_exist(): void
    {
        preg_match_all('~"([^"?]+\.(?:jpe?g|png|svg|webp))[?"]~', implode(array_map(file_get_contents(...), (array) glob(base_path('blocks/core/*/fixtures.json')))), $images);

        $this->assertNotSame([], $images[1]);

        foreach ($images[1] as $image) {
            $this->assertFileExists(public_path($image));
        }
    }

    /** Designs that no shipped block has, made of the layout blocks: an agent can add them to a running site. */
    public function test_a_link_with_a_space_of_unicode_is_refused_because_the_page_would_not_show_it(): void
    {
        $registry = app(BlockRegistry::class);
        $isAccepted = fn (string $type, string $href): bool => $registry->check(
            (object) ['type' => $type, 'version' => 1, 'props' => (object) ['href' => $href, ...$type === 'core/button' ? ['label' => 'Go'] : ['text' => 'Go']], 'children' => []],
            'page',
            '',
        ) === [];

        foreach (['core/button', 'core/styled-text'] as $type) {
            $this->assertTrue($isAccepted($type, '/listino-2027'), $type);

            foreach (["\u{00A0}", "\u{2028}", "\u{3000}", "\u{FEFF}"] as $space) {
                $this->assertFalse($isAccepted($type, "/listino{$space}2027"), $type.' '.bin2hex($space));
                $this->assertFalse($isAccepted($type, "https://example.com/{$space}y"), $type.' '.bin2hex($space));
            }
        }
    }

    public function test_designs_made_of_the_layout_blocks_can_be_installed(): void
    {
        $designs = [];

        foreach (['logo-row', 'pricing', 'split-hero'] as $name) {
            foreach (['block.json', 'fixtures.json'] as $file) {
                $designs["site/$name"][$file] = (string) file_get_contents(base_path("tests/fixtures/composites/site/$name/$file"));
            }
        }

        $this->assertSame([], app(Installer::class)->install($designs, dryRun: true));
        $this->assertSame([], $this->installedFiles());
    }

    /** The component writes the id into the address of the player as it is. */
    #[TestWith(['aqz-KE-bpKQ', true])]
    #[TestWith(['76979871', true])]
    #[TestWith(['https://youtu.be/aqz-KE-bpKQ', false])]
    #[TestWith(['../aqz-KE-b', false])]
    #[TestWith(['1?autoplay=', false])]
    #[TestWith(['76979871#a', false])]
    #[TestWith(["76979871\n", false])]
    public function test_a_video_takes_only_an_id(string $id, bool $accepted): void
    {
        $video = (object) ['id' => 'a', 'type' => 'core/video', 'version' => 1, 'props' => (object) ['provider' => 'youtube', 'videoId' => $id, 'title' => 'x'], 'children' => []];

        $this->assertSame($accepted, app(BlockRegistry::class)->check($video, 'page', '') === []);
    }

    /** Without the offset each visitor would count to a different moment. */
    #[TestWith(['2027-06-12T18:00:00+02:00', true])]
    #[TestWith(['2027-06-12T18:00:00Z', true])]
    #[TestWith(['2027-06-12T18:00:00', false])]
    #[TestWith(['2027-06-31T18:00:00Z', false])]
    #[TestWith(['2027-06-12T18:00:60Z', false])]
    #[TestWith(['2027-06-12', false])]
    public function test_a_countdown_takes_only_a_moment_with_its_offset(string $date, bool $accepted): void
    {
        $countdown = (object) ['id' => 'a', 'type' => 'core/countdown', 'version' => 1, 'props' => (object) ['date' => $date, 'endedText' => 'x'], 'children' => []];

        $this->assertSame($accepted, app(BlockRegistry::class)->check($countdown, 'page', '') === []);
    }

    /** The component writes the coordinates into the address of the map. */
    #[TestWith([44.49381, 11.34325, true])]
    #[TestWith([-85, 180, true])]
    #[TestWith([90, 0, false])]
    #[TestWith([0, 181, false])]
    #[TestWith(['44.5', 0, false])]
    public function test_a_map_takes_only_coordinates(mixed $latitude, mixed $longitude, bool $accepted): void
    {
        $map = (object) ['id' => 'a', 'type' => 'core/map', 'version' => 1, 'props' => (object) ['title' => 'x', 'address' => 'x', 'latitude' => $latitude, 'longitude' => $longitude], 'children' => []];

        $this->assertSame($accepted, app(BlockRegistry::class)->check($map, 'page', '') === []);
    }
}
