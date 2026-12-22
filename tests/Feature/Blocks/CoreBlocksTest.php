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
                'badge', 'box', 'button', 'call-to-action', 'card', 'columns', 'divider', 'faq', 'feature-grid', 'grid', 'heading', 'hero',
                'hero-with-image', 'image', 'list', 'nav', 'quote', 'section', 'stack', 'styled-text', 'text', 'video',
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
}
