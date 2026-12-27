<?php

namespace Tests\Feature\Blocks;

use App\BlockTexts;
use App\Models\BlockReview;
use App\Models\Page;
use App\Models\Proposal;
use App\Models\User;
use App\PageWarnings;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Blocks\Actions;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\Markdown;
use PHPUnit\Framework\Attributes\TestWith;
use stdClass;
use Tests\InstallsBlocks;
use Tests\TestCase;

/**
 * A primitive that came in at runtime: what the server gives of it, and to whom.
 */
class SentBlockTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    private const string TYPE = 'site/counter';

    /** Of the blocks that a page puts inside the block. */
    private const array INSIDE = ['$bind' => 'children'];

    private const string FILE = '/storage/blocks/built.js';

    public function test_it_is_held_and_tied_to_its_three_files(): void
    {
        $this->assertSame([], $this->install());
        $block = $this->block();

        $this->assertSame('waiting', $block->review);
        $this->assertTrue($block->isHeld());
        $this->assertStringContainsString('useState', $block->written->code ?? '');
        $this->assertSame($block->hash, BlockReview::sole()->hash);

        $this->install(code: self::code()['index.tsx']."\n");
        $this->assertNotSame($block->hash, $this->block()->hash);

        // An approval alone runs nothing: there has to be a file.
        BlockReview::answer($this->block(), 'approved');
        $this->assertSame('approved', $this->block()->review);
        $this->assertTrue($this->block()->isHeld());
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_visitors_have_its_fallback_and_nothing_of_it_while_it_is_held(bool $hasFallback): void
    {
        $this->install($hasFallback ? [] : ['fallback' => null]);
        $this->pages();

        foreach (['/count', '/count.md'] as $path) {
            $this->withoutVite()->get($path)->assertOk()
                ->assertDontSee('site/counter')->assertDontSee('useState')->assertDontSee('Inside')
                ->{$hasFallback ? 'assertSee' : 'assertDontSee'}('In its place')
                ->{$hasFallback ? 'assertSee' : 'assertDontSee'}('Press here');
        }
    }

    public function test_a_public_page_and_the_builder_name_its_file_and_no_preview_does(): void
    {
        $this->install();
        $page = $this->pages();
        $this->build();

        $this->withoutVite()->get('/count')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->where('blocks.0.children.0.type', self::TYPE)
            ->where('blocks.0.children.0.file', self::FILE)
            ->where('blocks.0.children.0.children.0.props.text', 'Inside')
            ->where('blocks.0.children.0.fallback.children.0.props.text', 'Press here')
            ->where('header.0.file', self::FILE))
            // Once, although the header has it too.
            ->assertSeeHtmlInOrder(['<link rel="modulepreload" href="'.self::FILE.'">', '</head>']);
        $this->get('/nothing-here')->assertNotFound()->assertSeeHtml('<link rel="modulepreload" href="'.self::FILE.'">')->assertInertia(fn (Assert $inertia) => $inertia->where('header.0.file', self::FILE));

        $this->actingAs(User::factory()->admin()->create());
        Proposal::query()->create(['page_id' => $page->id, 'revision' => $page->revision, 'content' => (object) ['path' => '/count', 'title' => 'New', 'blocks' => $page->blocks], 'keep_redirect' => false]);
        // The page as visitors would see it, but for the code.
        $this->get(route('admin.pages.proposal.preview', $page))->assertOk()->assertDontSee('built.js')->assertSee('In its place');

        foreach ([route('admin.blocks.index'), route('admin.blocks.show', ['site', 'counter']), route('admin.blocks.example', ['site', 'counter'])] as $address) {
            $this->get($address)->assertOk()->assertDontSee('built.js');
        }

        // The last of them asked for the blocks again.
        $this->build();
        $this->get(route('admin.site.part.edit', 'footer'))->assertInertia(fn (Assert $inertia) => $inertia->where('frame.header.0.file', self::FILE));
        $this->get(route('admin.pages.edit', $page))->assertInertia(fn (Assert $inertia) => $inertia
            ->where('catalogue', fn ($catalogue): bool => $catalogue->firstWhere('type', self::TYPE)['file'] === self::FILE)
            ->where('frame.header.0.file', self::FILE)
            ->where('frame.header.0.fallback.type', 'core/stack'));
    }

    public function test_a_reader_without_a_browser_gets_its_texts_by_their_roles(): void
    {
        $this->install(['fallback' => null]);
        $registry = $this->app->make(BlockRegistry::class)->reviewed(fn (): string => 'approved', [self::TYPE => self::FILE]);

        $this->assertSame("# Count\n\nPress here\n\nInside\n", (new Markdown($registry))->of('Count', [$registry->expand($this->node())]));
    }

    public function test_its_fallback_is_checked_as_the_tree_of_a_composite(): void
    {
        $tree = fn (array $changes): array => ['type' => 'core/text', 'version' => 1, 'props' => ['text' => ['$bind' => 'title']], 'children' => [], ...$changes];

        foreach ([
            '/fallback/props/text [bind]' => $tree(['props' => ['text' => ['$bind' => 'other']]]),
            '/fallback/type [reference]' => $tree(['type' => 'site/none']),
            '/fallback/props/text [type]' => $tree(['props' => ['text' => 4]]),
            '/fallback/type [section]' => ['type' => 'core/section', 'version' => 1, 'props' => (object) [], 'children' => []],
            '/fallback/children/0 [bind]' => $tree(['type' => 'core/stack', 'props' => (object) [], 'children' => [['$bind' => 'title']]]),
            '/fallback/children/1 [unique]' => $tree(['type' => 'core/stack', 'props' => (object) [], 'children' => [self::INSIDE, self::INSIDE]]),
            '/fallback/children/0 [children]' => $tree(['children' => [self::INSIDE]]),
            '/fallback/children/0/slot [slot]' => $tree(['type' => 'core/stack', 'props' => (object) [], 'children' => [[...self::INSIDE, 'slot' => 'body']]]),
            '/fallback [cycle]' => $tree(['type' => self::TYPE, 'props' => ['title' => 'A']]),
        ] as $expected => $fallback) {
            $this->assertContains("site/counter/block.json $expected", array_map(fn (Violation $violation): string => "$violation->file $violation->path [$violation->rule]", $this->install(['fallback' => $fallback])));
        }

        $this->assertContains('/fallback/children/0/children/1 [bind]', array_map(fn (Violation $violation): string => "$violation->path [$violation->rule]", $this->install(['children' => [], 'fallback' => self::around(self::INSIDE)])));
        $this->assertContains('bind', array_column($this->app->make(Installer::class)->install(['site/pair' => self::composite('site/pair', ['tree' => self::around(self::INSIDE)])]), 'rule'));
        $this->assertSame([], $this->installedFiles());
    }

    public function test_its_fallback_says_where_the_blocks_inside_it_go(): void
    {
        $this->assertSame([], $this->install(['fallback' => self::around(self::INSIDE)]));
        $this->pages();
        $shown = 'blocks.0.children.0.children.0.children';

        // They are of the page: they keep what they are, and stand beside those of the fallback.
        $this->withoutVite()->get('/count')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->where('blocks.0.children.0.type', 'core/stack')->has($shown, 2)
            ->where("$shown.0.props.text", 'Press here')->where("$shown.1.props.text", 'Inside')
            ->where('header.0.children.0.children.1.props.text', 'Inside'));
        $this->get('/count.md')->assertOk()->assertSeeInOrder(['Press here', 'Inside']);
    }

    public function test_a_page_has_the_blocks_inside_once_and_the_browser_puts_them_in_the_fallback_until_the_file_is_there(): void
    {
        $this->install(['fallback' => self::around(self::INSIDE)]);
        $page = $this->pages();
        $this->build();
        $this->withoutVite()->get('/count')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->where('blocks.0.children.0.children.0.props.text', 'Inside')
            ->where('blocks.0.children.0.fallback.children.0.children.1', ['$bind' => 'children', 'type' => '', 'props' => [], 'children' => [], 'data' => null])
            // Expanded, translated, and expanded again.
            ->where('header.0.fallback.children.0.children.1.$bind', 'children'));

        $texts = $this->app->make(BlockTexts::class);
        $this->assertArrayHasKey('Inside', $texts->in($page->blocks));
        $this->assertSame('Dentro', $texts->translate($page->blocks, (object) ['Inside' => 'Dentro'], 'it')[0]->children[0]->children[0]->props->text);
    }

    public function test_the_blocks_inside_go_in_a_place_with_a_name(): void
    {
        $framed = fn (string $slot): array => ['type' => 'site/frame', 'version' => 1, 'props' => (object) [], 'children' => [[...self::INSIDE, 'slot' => $slot]]];
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/frame' => ['fixtures.json' => '[{"name": "default", "props": {"text": "Text"}}]'] + self::markup(['type' => 'site/frame', 'markup' => '<div><slot name="top"></slot><p>{{text}}</p><slot name="body"></slot></div>', 'style' => '', 'children' => ['*'], 'props' => ['type' => 'object', 'additionalProperties' => false, 'properties' => (object) ['text' => ['type' => 'string', 'role' => 'text', 'description' => 'Text.']]]])]));
        $this->assertSame([], $this->install(['fallback' => $framed('body')]));
        $registry = $this->app->make(BlockRegistry::class)->reviewed(fn (BlockDefinition $block): string => $block->type === self::TYPE ? 'waiting' : 'approved');
        $this->assertSame('body', $registry->expand($this->node())->children[0]->slot);

        $wrong = $this->install(['fallback' => $framed('foot')]);
        $this->assertSame(['/fallback/children/0/slot', 'slot'], [$wrong[0]->path, $wrong[0]->rule]);
        $this->assertStringContainsString('It has: top, body.', $wrong[0]->message);
    }

    public function test_a_warning_about_a_block_inside_a_fallback_names_its_place_in_the_page(): void
    {
        $node = $this->node();
        $node->children[0]->props->text = '<b>Inside</b>';
        $rules = fn (): array => array_map(fn (Violation $warning): string => "$warning->path [$warning->rule]", PageWarnings::for([$node], $this->app->make(BlockRegistry::class)));
        $why = fn (): string => PageWarnings::held([$node], $this->app->make(BlockRegistry::class))[0]->message;

        $this->install(['fallback' => self::around(self::INSIDE)]);
        $this->assertSame(['/0/children/0/props/text [html]', '/0 [approval]'], $rules());
        $this->assertStringNotContainsString('do not see', $why());

        $this->install();
        $this->assertSame(['/0 [approval]'], $rules());
        $this->assertStringContainsString('its fallback has no place for them', $why());

        $this->install(['fallback' => null]);
        $this->assertStringContainsString('{"$bind": "children"}', $why());
        $this->assertStringNotContainsString('decoration', $why());
    }

    public function test_the_blocks_inside_nest_as_deep_as_the_fallback_puts_them(): void
    {
        $deep = array_reduce(range(1, 10), fn (array $inner): array => self::around($inner), self::INSIDE);
        $this->assertSame([], $this->install(['fallback' => $deep]));
        $nested = fn (int $times): stdClass => array_reduce(range(1, $times), fn (?stdClass $inner): stdClass => (object) [...(array) $this->node(), 'children' => $inner === null ? [] : [$inner]]);

        $registry = $this->app->make(BlockRegistry::class);
        $this->assertSame([], $registry->check($nested(3), 'page', ''));
        $this->assertSame(['size'], array_column($registry->check($nested(5), 'page', ''), 'rule'));
    }

    public function test_where_node_is_the_source_rules_answer_when_it_comes_in(): void
    {
        $violations = $this->install(code: "export default function Counter({ title }: { title: string }) {\n    fetch(title);\n    return <p>{title}</p>;\n}\n");

        $this->assertContains('site/counter/index.tsx 2:5 [global]', array_map(fn (Violation $violation): string => "$violation->file $violation->path [$violation->rule]", $violations));
        $this->assertSame([], $this->installedFiles());
        $this->assertDatabaseEmpty('block_reviews');

        $this->assertSame(['kind'], array_column($this->app->make(Installer::class)->install([self::TYPE => array_diff_key(self::code(), ['index.tsx' => null])]), 'rule'));
        $this->assertSame(['file'], array_column($this->install(code: "// \xff"), 'rule'));
    }

    public function test_a_page_is_as_valid_before_the_approval_as_after(): void
    {
        $this->install();
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/pair' => self::composite('site/pair', ['tree' => [
            'type' => 'core/stack', 'version' => 1, 'props' => (object) [], 'children' => [
                ['type' => 'core/button', 'version' => 1, 'props' => ['label' => ['$bind' => 'text'], 'action' => ['do' => 'open', 'target' => 'count']], 'children' => []],
                ['id' => 'count', 'type' => self::TYPE, 'version' => 1, 'props' => ['title' => 'A'], 'children' => []],
            ],
        ]])]));

        $this->assertSame([], (new Actions($this->app->make(BlockRegistry::class)))->check([self::pageBlock('site/pair')], 'page'));
    }

    /**
     * A tree two blocks deep with this at its end.
     *
     * @param  array<string, mixed>  $inner
     * @return array<string, mixed>
     */
    private static function around(array $inner): array
    {
        $stack = fn (array $children): array => ['type' => 'core/stack', 'version' => 1, 'props' => (object) [], 'children' => $children];

        return $stack([$stack([['type' => 'core/text', 'version' => 1, 'props' => ['text' => ['$bind' => 'title']], 'children' => []], $inner])]);
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @return list<Violation>
     */
    private function install(array $manifest = [], ?string $code = null): array
    {
        $files = self::code($manifest, $code);

        if (array_key_exists('fallback', $manifest) && $manifest['fallback'] === null) {
            $files['block.json'] = (string) json_encode(array_diff_key((array) json_decode($files['block.json']), ['fallback' => null]));
        }

        return $this->app->make(Installer::class)->install([self::TYPE => $files]);
    }

    private function block(): BlockDefinition
    {
        return $this->app->make(BlockRegistry::class)->blocks[self::TYPE];
    }

    /**
     * As if an administrator approved it and there was a file to run.
     */
    private function build(): void
    {
        $registry = $this->app->make(BlockRegistry::class);
        $this->app->instance(BlockRegistry::class, $registry->reviewed(fn (): string => 'approved', [self::TYPE => self::FILE]));
    }

    private function node(): object
    {
        $node = self::pageBlock(self::TYPE, ['title' => 'Press here']);
        $node->children = [(object) ['id' => 'b', 'type' => 'core/text', 'version' => 1, 'props' => (object) ['text' => 'Inside'], 'children' => []]];

        return $node;
    }

    private function pages(): Page
    {
        Site::current()->save(['header' => [$this->node()]]);

        return Page::factory()->published()->create(['path' => '/count', 'title' => 'Count', 'blocks' => [(object) ['id' => 's', 'type' => 'core/section', 'version' => 1, 'props' => (object) [], 'children' => [$this->node()]]]]);
    }
}
