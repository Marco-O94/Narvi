<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\InstallBlock;
use App\Mcp\Tools\PublishPage;
use App\Mcp\Tools\SavePage;
use App\Mcp\Tools\SubmitBlock;
use App\Mcp\Tools\UploadMedia;
use App\Models\BlockReview;
use App\Models\Media;
use App\Models\Page;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Verifier;
use stdClass;
use Tests\InstallsBlocks;
use Tests\TestCase;

/**
 * The worked example of the skill narvi-import-page: a page with a design of its own, sent as an agent sends it.
 */
class ImportPageTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    /** The first is in the example of the second, so it is there before. */
    private const array FIRST = ['site/city-card', 'site/turning-row', 'site/drifting-petals'];

    public function test_its_blocks_pass_every_check(): void
    {
        $report = (new Verifier(base_path()))->verify(self::path('blocks'));

        $this->assertSame([], $report->violations);
        $this->assertSame([], $report->skipped);
        $this->assertCount(10, $report->blocks);
    }

    public function test_an_agent_saves_it_and_visitors_get_it_after_the_approvals(): void
    {
        Storage::fake('public');
        Site::current()->save(['agents_send_markup' => true, 'agents_send_code' => true]);
        $written = (string) file_get_contents(self::path('page.json'));

        foreach ((array) glob(self::path('images/*.webp')) as $image) {
            $name = basename((string) $image);
            NarviServer::tool(UploadMedia::class, ['data' => base64_encode((string) file_get_contents((string) $image)), 'filename' => $name])->assertOk();
            $written = str_replace("/storage/media/$name", Media::query()->latest('id')->firstOrFail()->src(), $written);
        }

        $blocks = self::blocks();

        foreach (self::FIRST as $type) {
            NarviServer::tool(isset($blocks[$type]['code']) ? SubmitBlock::class : InstallBlock::class, $blocks[$type])->assertOk();
        }

        $page = (array) json_decode($written);
        $page['theme'] = (array) $page['theme'];
        $page['composites'] = array_values(array_map(fn (array $block): stdClass => (object) $block, array_filter($blocks, fn (array $block): bool => ! isset($block['code']))));

        NarviServer::tool(SavePage::class, $page)->assertOk()->assertStructuredContentPaths(['violations' => [], 'publishable' => true]);
        $saved = Page::query()->sole();
        $this->assertSame('blank', $saved->layout);
        $this->assertSame('#fcf1e2', $saved->theme->background->light);
        // The parts of the design go from edge to edge.
        $this->assertSame('bleed', $saved->blocks[0]->props->width);
        $this->assertCount(5, $saved->blocks[0]->children);

        NarviServer::tool(PublishPage::class, ['id' => $saved->id, 'revision' => $saved->revision, 'published' => true])->assertOk();
        $this->assertSame(['waiting' => 10], BlockReview::query()->pluck('state')->countBy()->all());

        // As after an administrator approved each of them.
        $built = array_map(fn (): string => '/storage/blocks/built.js', $blocks);
        $this->app->instance(BlockRegistry::class, $this->app->make(BlockRegistry::class)->reviewed(fn (): string => 'approved', $built));
        $this->withoutVite()->get('/haru')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->where('blocks.0.children.0.type', 'site/blossom-hero')
            ->where('blocks.0.children.2.props.title', 'Dove vedere i ciliegi')
            ->where('blocks.1.children.0.children.0.children.0.props.press.next.0.target', 'itinerary'));
    }

    /**
     * @return array<string, array<string, mixed>> the arguments of install_block, or with "code" of submit_block, by type
     */
    private static function blocks(): array
    {
        $blocks = [];

        foreach ((array) glob(self::path('blocks/site/*')) as $directory) {
            $code = "$directory/index.tsx";
            $blocks['site/'.basename((string) $directory)] = [
                'block' => json_decode((string) file_get_contents("$directory/block.json")),
                'fixtures' => json_decode((string) file_get_contents("$directory/fixtures.json")),
                ...(is_file($code) ? ['code' => file_get_contents($code)] : []),
            ];
        }

        return $blocks;
    }

    private static function path(string $file): string
    {
        return base_path("tests/fixtures/import/$file");
    }
}
