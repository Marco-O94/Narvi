<?php

namespace Tests\Feature\Blocks;

use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Verifier;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CoreBlocksTest extends TestCase
{
    public function test_the_blocks_of_this_repository_pass_every_check(): void
    {
        $report = (new Verifier(base_path()))->verify(base_path('blocks'));

        $this->assertSame(
            [
                'button', 'call-to-action', 'card', 'columns', 'divider', 'faq', 'feature-grid', 'heading', 'hero', 'hero-with-image',
                'image', 'list', 'nav', 'quote', 'section', 'text', 'video',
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
