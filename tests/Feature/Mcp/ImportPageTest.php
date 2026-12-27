<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\InstallBlock;
use App\Mcp\Tools\PublishPage;
use App\Mcp\Tools\SavePage;
use App\Mcp\Tools\SubmitBlock;
use App\Mcp\Tools\UploadMedia;
use App\MediaUses;
use App\Models\BlockReview;
use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use App\PageWarnings;
use App\Site;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Verifier;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;
use stdClass;
use Tests\InstallsBlocks;
use Tests\TestCase;

/**
 * The worked example of the skill narvi-import-page: a page with a design of its own, sent as an agent sends it.
 */
class ImportPageTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    /** The first is in the examples of the next two, and the second in the fallback of the third, so they are there before. */
    private const array FIRST = ['site/city-card', 'site/still-row', 'site/turning-row', 'site/drifting-petals'];

    public function test_its_blocks_pass_every_check(): void
    {
        $report = (new Verifier(base_path()))->verify(self::path('blocks'));

        $this->assertSame([], $report->violations);
        $this->assertSame([], $report->skipped);
        $this->assertCount(11, $report->blocks);
    }

    public function test_an_agent_saves_it_and_visitors_get_it_after_the_approvals(): void
    {
        $saved = $this->send();
        $this->assertSame('blank', $saved->layout);
        $this->assertSame('#fcf1e2', $saved->theme->background->light);
        // The parts of the design go from edge to edge.
        $this->assertSame('bleed', $saved->blocks[0]->props->width);
        $this->assertCount(5, $saved->blocks[0]->children);

        NarviServer::tool(PublishPage::class, ['id' => $saved->id, 'revision' => $saved->revision, 'published' => true])->assertOk();
        $this->assertSame(['waiting' => 11], BlockReview::query()->pluck('state')->countBy()->all());

        $this->approve();
        $this->withoutVite()->get('/haru')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->where('blocks.0.children.0.type', 'site/blossom-hero')
            ->where('blocks.0.children.2.props.title', 'Dove vedere i ciliegi')
            ->where('blocks.1.children.0.children.0.children.0.props.press.next.0.target', 'itinerary'));
    }

    public function test_visitors_get_the_cards_before_the_block_that_turns_them_is_approved(): void
    {
        $page = $this->send();
        NarviServer::tool(PublishPage::class, ['id' => $page->id, 'revision' => $page->revision, 'published' => true])->assertOk();
        $this->approve(except: ['site/turning-row']);

        $this->withoutVite()->get('/haru')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->where('blocks.0.children.2.children.0.type', 'site/still-row')
            ->where('blocks.0.children.2.children.0.children', fn (mixed $cards): bool => collect($cards)->pluck('props.name')->all() === ['Tokyo', 'Kyoto', 'Nara'])
            ->where('blocks.0.children.2.children.0.children.0.props.open.target', 'tokyo'));
        $this->get('/haru.md')->assertOk()->assertSeeInOrder(['Dove vedere i ciliegi', 'Tokyo', 'Kyoto', 'Nara', 'Il rito del tè']);

        // Its two buttons are all that waits with it.
        $warnings = PageWarnings::for($page->blocks, $this->app->make(BlockRegistry::class), '/haru');
        $this->assertSame([['action', 'cities'], ['action', 'cities'], ['approval', 'site/turning-row']], array_map(fn (Violation $warning): array => [$warning->rule, $warning->found], $warnings));
        $this->assertStringNotContainsString('do not see', $warnings[2]->message);
    }

    public function test_an_agent_is_not_told_that_nothing_opens_its_windows_while_the_buttons_wait(): void
    {
        $page = $this->send();
        $registry = $this->app->make(BlockRegistry::class);
        $rules = fn (array $blocks, BlockRegistry $registry): array => array_values(array_unique(array_column(PageWarnings::for($blocks, $registry, '/haru'), 'rule')));

        $this->assertSame(['approval'], $rules($page->blocks, $registry));

        // Without the block that opens it a window has none, and an image of another site is not shown.
        [$sections, $windows] = $page->blocks;
        [$hero, $hanami, , $tea, $close] = $sections->children;
        $close->props->image = 'https://example.com/night.webp';
        $sections->children = [$hero, $hanami, $tea, $close];
        $this->assertSame(['action', 'approval', 'image'], $rules([$sections, $windows], $registry));
    }

    public function test_an_administrator_looks_at_each_block_as_it_will_be_on_the_page(): void
    {
        $this->send();
        $this->actingAs(User::factory()->admin()->create());
        $example = fn (string $name): TestResponse => $this->withoutVite()->get(route('admin.blocks.example', ['site', $name]))->assertOk();

        // What its button opens is on the page and not in the example.
        $example('arrow-button')->assertViewHas('theme', fn (string $css): bool => str_contains($css, '#fcf1e2'))
            ->assertInertia(fn (Assert $inertia) => $inertia->where('blocks.0.props.width', 'bleed')->where('blocks.0.children.0.type', 'site/arrow-button'));
        $example('city-card')->assertInertia(fn (Assert $inertia) => $inertia->where('blocks.0.children.0.props.name', 'Tokyo'));

        $this->get(route('admin.blocks.show', ['site', 'blossom-hero']))->assertInertia(fn (Assert $inertia) => $inertia->where('block.slots', ['motion', 'air']));
        $this->get(route('admin.blocks.show', ['site', 'turning-row']))->assertInertia(fn (Assert $inertia) => $inertia->where('block.code.theme', fn (string $css): bool => str_contains($css, '#fcf1e2')));
    }

    public function test_the_page_of_a_block_is_found_without_reading_the_blocks_of_every_page_twice(): void
    {
        $this->send();
        $this->actingAs(User::factory()->admin()->create());
        $read = [];
        DB::listen(function (QueryExecuted $query) use (&$read): void {
            if (preg_match('/^select (?!count)(.*) from "pages"/', $query->sql, $match) === 1) {
                $read[] = $match[1];
            }
        });

        $this->get(route('admin.blocks.show', ['site', 'turning-row']))->assertOk();
        $this->assertSame(['"path", "blocks"', '"id", "path", "layout", "theme"', '"id", "title", "path"'], $read);

        // With two there is no page to look like, and none is read.
        Page::sole()->replicate()->fill(['path' => '/natsu'])->save();
        $read = [];
        $this->withoutVite()->get(route('admin.blocks.example', ['site', 'arrow-button']))->assertOk()->assertViewHas('theme', '');
        $this->assertSame(['"path", "blocks"'], $read);
    }

    public function test_what_it_has_of_its_own_stays_with_it(): void
    {
        $page = $this->send();
        Site::current()->save(['languages' => (object) ['en' => (object) []]]);
        $paper = Media::findBySrc($page->theme->texture_image->light);
        $this->assertNotNull($paper);
        $this->assertNotContains($paper->id, $this->app->make(MediaUses::class)->unused());
        $this->assertNotSame([], $this->app->make(MediaUses::class)->of($paper));

        $copy = $page->translation('en');
        $this->assertEquals($page->theme, $copy->theme);
        $this->assertSame('air', $copy->blocks[0]->children[0]->children[0]->slot);

        // Its colours are checked again before visitors get it.
        $page->theme = (object) [...(array) $page->theme, 'text' => (object) ['light' => '#fcf1e2', 'dark' => null]];
        $this->assertContains('theme', array_column($page->publicationViolations($this->app->make(PageValidator::class)), 'file'));
    }

    /**
     * The whole page as the skill sends it.
     */
    private function send(): Page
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

        return Page::query()->sole();
    }

    /**
     * As after an administrator approved each of them.
     *
     * @param  list<string>  $except  types that still wait
     */
    private function approve(array $except = []): void
    {
        $built = array_map(fn (): string => '/storage/blocks/built.js', self::blocks());
        $this->app->instance(BlockRegistry::class, $this->app->make(BlockRegistry::class)->reviewed(fn (BlockDefinition $block): string => in_array($block->type, $except, true) ? 'waiting' : 'approved', $built));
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
