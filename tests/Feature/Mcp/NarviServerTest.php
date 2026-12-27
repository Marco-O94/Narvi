<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\DeletePage;
use App\Mcp\Tools\DescribeMedia;
use App\Mcp\Tools\GetBlock;
use App\Mcp\Tools\GetPage;
use App\Mcp\Tools\ListBlocks;
use App\Mcp\Tools\ListMedia;
use App\Mcp\Tools\ListPageRevisions;
use App\Mcp\Tools\ListPages;
use App\Mcp\Tools\PublishPage;
use App\Mcp\Tools\RestoreDeletedPage;
use App\Mcp\Tools\RestorePageRevision;
use App\Mcp\Tools\SavePage;
use App\Mcp\Tools\ValidatePage;
use App\Models\Media;
use App\Models\Page;
use App\Site;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use Laravel\Mcp\Server\Transport\StdioTransport;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Pages\PageValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use stdClass;
use Tests\TestCase;

class NarviServerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The tools of the core. Each module tests its own.
        $this->app->instance(Modules::class, new Modules);
    }

    public function test_it_lists_its_tools_with_their_annotations(): void
    {
        $readOnly = ['readOnlyHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
        $write = ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];

        $expected = [
            'list_blocks' => $readOnly,
            'get_block' => $readOnly,
            'install_block' => $write,
            'submit_block' => $write,
            'remove_block' => $write,
            'list_media' => $readOnly,
            'describe_media' => $write,
            'upload_media' => ['destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true] + $write,
            'validate_page' => $readOnly,
            'list_pages' => $readOnly,
            'get_page' => $readOnly,
            'save_page' => $write,
            'translate_page' => ['destructiveHint' => false, 'idempotentHint' => false] + $write,
            'publish_page' => ['destructiveHint' => false] + $write,
            'delete_page' => $write,
            'list_deleted_pages' => $readOnly,
            'restore_deleted_page' => ['destructiveHint' => false] + $write,
            'purge_deleted_page' => $write,
            'list_page_revisions' => $readOnly,
            'restore_page_revision' => $write,
            'get_site' => $readOnly,
            'save_site' => $write,
            'get_theme' => $readOnly,
            'save_theme' => $write,
            'list_site_revisions' => $readOnly,
            'restore_site_revision' => $write,
            'list_redirects' => $readOnly,
            'add_redirect' => ['destructiveHint' => false, 'idempotentHint' => false] + $write,
            'add_redirects' => ['destructiveHint' => false, 'idempotentHint' => false] + $write,
            'delete_redirect' => $write,
            'get_updates' => $readOnly,
            'list_modules' => $readOnly,
            'get_dashboard' => $readOnly,
            'save_dashboard' => $write,
        ];

        $tools = array_column($this->send('tools/list')['tools'], null, 'name');

        $this->assertSame(array_keys($expected), array_keys($tools));

        foreach ($expected as $name => $annotations) {
            $actual = $tools[$name]['annotations'];
            unset($actual['title']);
            $this->assertEquals($annotations, $actual, $name);
            $this->assertFalse($tools[$name]['inputSchema']['additionalProperties']);
        }
    }

    public function test_blocks_reach_the_validator_as_they_were_sent(): void
    {
        // Through the raw message, because the helpers of the package skip its decoding of {} into [].
        $call = fn (string $props): array => $this->send('tools/call', '{"name": "validate_page", "arguments": {"blocks": [
            {"id": "a", "type": "core/section", "version": 1, "props": '.$props.', "children": []}
        ]}}')['structuredContent'];

        $this->assertSame(['ok' => true, 'violations' => [], 'filled' => [], 'wrapped' => []], Arr::except($call('{}'), 'warnings'));
        $this->assertSame('/0/props', $call('[]')['violations'][0]['path']);
    }

    public function test_blocks_installed_while_the_server_runs_are_seen(): void
    {
        $this->app->instance(BlockRegistry::class, new BlockRegistry([]));

        $this->assertNotEmpty($this->send('tools/call', '{"name": "list_blocks"}')['structuredContent']['blocks']);
    }

    public function test_list_blocks_describes_every_installed_block(): void
    {
        NarviServer::tool(ListBlocks::class)
            ->assertOk()
            ->assertStructuredContentCount(count(app(BlockRegistry::class)->blocks), 'blocks')
            ->assertStructuredContentFragment(['type' => 'core/section', 'version' => 1, 'kind' => 'primitive', 'title' => 'Section', 'children' => ['*']]);
    }

    public function test_both_tools_say_what_a_press_can_make_a_block_do(): void
    {
        $listed = array_column($this->send('tools/call', '{"name": "list_blocks"}')['structuredContent']['blocks'], null, 'type');

        $this->assertSame(['open', 'close', 'toggle'], $listed['core/dialog']['actions']);
        $this->assertArrayNotHasKey('actions', $listed['core/text']);
        NarviServer::tool(GetBlock::class, ['type' => 'core/dialog'])->assertStructuredContentPaths(['actions' => ['open', 'close', 'toggle']]);
        NarviServer::tool(GetBlock::class, ['type' => 'core/text'])->assertStructuredContentMissingPath('actions');
    }

    public function test_get_block_returns_the_full_definition(): void
    {
        NarviServer::tool(GetBlock::class, ['type' => 'core/heading'])
            ->assertOk()
            ->assertStructuredContentPaths([
                'type' => 'core/heading',
                'props.required' => ['text', 'level'],
                'children' => [],
                'fixtures.0.props.level' => fn (mixed $level): bool => is_int($level),
            ])
            ->assertStructuredContentMissingPath('tree');
    }

    public function test_get_block_returns_the_tree_of_a_composite(): void
    {
        $tree = json_decode('{"type": "core/heading", "version": 1, "props": {"text": "Hi", "level": 1}, "children": []}');

        $this->app->instance(BlockRegistry::class, new BlockRegistry(['site/title' => new BlockDefinition(
            type: 'site/title',
            version: 1,
            kind: 'composite',
            title: 'Title',
            description: 'The title of a page.',
            props: json_decode('{"type": "object", "additionalProperties": false}'),
            children: [],
            fixtures: [],
            tree: $tree,
            directory: '',
        )]));

        NarviServer::tool(GetBlock::class, ['type' => 'site/title'])
            ->assertOk()
            ->assertStructuredContentPath('tree.type', 'core/heading');
    }

    public function test_get_block_returns_several_blocks_in_one_call(): void
    {
        $types = ['core/text', 'core/hero'];

        NarviServer::tool(GetBlock::class, ['types' => $types])
            ->assertOk()
            ->assertStructuredContentPaths(['blocks.0.type' => 'core/text', 'blocks.1.type' => 'core/hero', 'blocks.1.tree.type' => 'core/section']);

        foreach ([
            [['types' => ['core/text', 'core/none', 1]], '/types/1', 'reference', 2],
            [['types' => []], '/types', 'argument', 1],
            [['types' => $types, 'type' => 'core/text'], '/type', 'argument', 1],
            [[], '/type', 'argument', 1],
        ] as [$arguments, $path, $rule, $count]) {
            NarviServer::tool(GetBlock::class, $arguments)
                ->assertHasErrors()
                ->assertStructuredContentCount($count, 'violations')
                ->assertStructuredContentPaths(['violations.0.path' => $path, 'violations.0.rule' => $rule]);
        }
    }

    public function test_get_block_refuses_an_unknown_type(): void
    {
        NarviServer::tool(GetBlock::class, ['type' => 'core/missing'])
            ->assertHasErrors()
            ->assertStructuredContentPaths(['ok' => false, 'violations.0.rule' => 'reference', 'violations.0.found' => 'core/missing'])
            ->assertSee('core/heading');
    }

    public function test_validate_page_returns_violations(): void
    {
        NarviServer::tool(ValidatePage::class, ['blocks' => [self::heading(level: 9)]])
            ->assertOk()
            ->assertStructuredContentCount(1, 'violations')
            ->assertStructuredContentPaths([
                'ok' => false,
                'violations.0.file' => 'page',
                'violations.0.path' => '/0/props/level',
                'violations.0.rule' => 'enum',
                'violations.0.found' => 9,
            ]);
    }

    public function test_list_media_gives_the_address_a_block_stores(): void
    {
        $file = ['name' => 'a.jpg', 'mime_type' => 'image/jpeg', 'size' => 9, 'width' => 40, 'height' => 30];
        $old = Media::query()->create(['path' => 'media/old.jpg', 'alt' => 'A chair', 'creator' => 'Anna Rossi', ...$file]);
        $old->forceFill(['share' => ['path' => 'media/old-share.jpg', 'width' => 40, 'height' => 30, 'bytes' => 9]])->save();
        $new = Media::query()->create(['path' => 'media/new.jpg', ...$file]);

        NarviServer::tool(ListMedia::class)->assertOk()->assertStructuredContent(['media' => [
            ['id' => $new->id, 'src' => '/storage/media/new.jpg', 'url' => Site::url('/storage/media/new.jpg'), 'alt' => null, 'creator' => null, 'credit' => null, 'digital_source_type' => null, 'width' => 40, 'height' => 30, 'mime_type' => 'image/jpeg'],
            ['id' => $old->id, 'src' => '/storage/media/old.jpg', 'url' => Site::url('/storage/media/old-share.jpg'), 'alt' => 'A chair', 'creator' => 'Anna Rossi', 'credit' => null, 'digital_source_type' => null, 'width' => 40, 'height' => 30, 'mime_type' => 'image/jpeg'],
        ], 'total' => 2, 'page' => 1, 'next_page' => null]);
    }

    public function test_list_media_takes_the_views_and_the_orders_of_the_panel(): void
    {
        $file = ['mime_type' => 'image/jpeg', 'width' => 40, 'height' => 30];
        $small = Media::query()->create(['path' => 'media/small.jpg', 'name' => 'b.jpg', 'size' => 1, 'alt' => 'A chair', ...$file]);
        $large = Media::query()->create(['path' => 'media/large.jpg', 'name' => 'a.jpg', 'size' => 9, ...$file]);
        Page::factory()->draft()->create(['share_image' => $small->src()]);
        $ids = fn (array $arguments): array => array_column($this->send('tools/call', (string) json_encode(['name' => 'list_media', 'arguments' => $arguments]))['structuredContent']['media'], 'id');

        foreach ([[['sort' => 'oldest'], [$small, $large]], [['sort' => 'name'], [$large, $small]], [['sort' => 'size'], [$large, $small]], [['view' => 'unused'], [$large]], [['view' => 'without-alt', 'search' => 'a.jpg'], [$large]], [['view' => 'ai'], []]] as [$arguments, $expected]) {
            $this->assertSame(array_column($expected, 'id'), $ids($arguments), (string) json_encode($arguments));
        }

        NarviServer::tool(ListMedia::class, ['view' => 'mine'])->assertHasErrors()->assertStructuredContentPath('violations.0.path', '/view');
        NarviServer::tool(ListMedia::class, ['sort' => 'width'])->assertHasErrors()->assertStructuredContentPaths(['violations.0.path' => '/sort', 'violations.0.message' => 'The sort must be one of: newest, oldest, name, size.']);
    }

    public function test_describe_media_writes_the_alternative_text_and_nothing_else(): void
    {
        $media = Media::query()->create(['path' => 'media/chair.jpg', 'name' => 'chair.jpg', 'alt' => 'Old', 'creator' => 'Anna Rossi', 'mime_type' => 'image/jpeg', 'size' => 9, 'width' => 40, 'height' => 30]);
        $before = $media->refresh()->getAttributes();
        $answer = ['ok' => true, 'dry_run' => true, 'media' => ['id' => $media->id, 'src' => '/storage/media/chair.jpg', 'alt' => 'An oak chair'], 'previous_alt' => 'Old'];
        $this->travel(1)->hours();

        // A person may have written the text that is there.
        NarviServer::tool(DescribeMedia::class, ['id' => $media->id, 'alt' => 'An oak chair'])->assertHasErrors()->assertStructuredContentPaths([
            'violations.0.path' => '/alt',
            'violations.0.message' => 'This image has an alternative text already: "Old". Leave it when it says what the picture shows. To write another one in its place, send "replace": true.',
            'violations.0.found' => 'Old',
        ]);
        NarviServer::tool(DescribeMedia::class, ['id' => $media->id, 'alt' => 'An oak chair', 'replace' => true, 'dry_run' => true])->assertOk()->assertStructuredContent($answer);
        $this->assertSame($before, $media->refresh()->getAttributes());

        NarviServer::tool(DescribeMedia::class, ['id' => $media->id, 'alt' => ' An oak chair ', 'replace' => true])->assertOk()->assertStructuredContent([...$answer, 'dry_run' => false]);
        $after = $media->refresh()->getAttributes();
        $this->assertSame(['alt' => 'An oak chair', 'updated_at' => now()->toDateTimeString()], array_diff_assoc($after, $before));

        foreach ([[['alt' => 'x'], '/id'], [['id' => $media->id], '/alt'], [['id' => $media->id, 'alt' => ' '], '/alt'], [['id' => $media->id, 'alt' => str_repeat('é', 1001)], '/alt'], [['id' => $media->id, 'alt' => "a\0b"], '/alt'], [['id' => $media->id, 'alt' => 'x', 'creator' => 'Me'], '/creator'], [['id' => $media->id, 'alt' => 'x', 'replace' => 'yes'], '/replace'], [['id' => $media->id + 1, 'alt' => 'x'], '/id']] as [$arguments, $path]) {
            NarviServer::tool(DescribeMedia::class, $arguments)->assertHasErrors()->assertStructuredContentPath('violations.0.path', $path);
        }

        // The same call again changes nothing, and is no reason to ask.
        NarviServer::tool(DescribeMedia::class, ['id' => $media->id, 'alt' => 'An oak chair'])->assertOk()->assertStructuredContentPath('previous_alt', 'An oak chair');
        $this->assertSame($after, $media->refresh()->getAttributes());

        foreach ([null, ''] as $none) {
            $media->update(['alt' => $none]);
            NarviServer::tool(DescribeMedia::class, ['id' => $media->id, 'alt' => 'An oak chair'])->assertOk()->assertStructuredContentPath('previous_alt', $none);
            $this->assertSame('An oak chair', $media->refresh()->alt);
        }
    }

    public function test_list_pages_includes_drafts(): void
    {
        Page::factory()->draft()->create(['path' => '/b']);
        Page::factory()->published()->create(['path' => '/a']);

        NarviServer::tool(ListPages::class)
            ->assertOk()
            ->assertStructuredContentCount(2, 'pages')
            ->assertStructuredContentPaths([
                'pages.0.path' => '/a',
                'pages.0.status' => 'published',
                'pages.1.path' => '/b',
                'pages.1.status' => 'draft',
            ]);
    }

    public function test_get_page_reads_a_page_by_id_or_path(): void
    {
        $page = Page::factory()->create(['path' => '/about', 'blocks' => [self::heading()]]);

        foreach ([['id' => $page->id], ['path' => '/about']] as $arguments) {
            NarviServer::tool(GetPage::class, $arguments)
                ->assertOk()
                ->assertStructuredContentPaths([
                    'id' => $page->id,
                    'description' => $page->description,
                    'blocks.0.type' => 'core/heading',
                ]);
        }
    }

    /**
     * @param  class-string<Tool>  $tool
     * @param  array<string, mixed>  $arguments
     */
    #[DataProvider('refusedLookups')]
    public function test_a_page_that_cannot_be_found_is_refused(string $tool, array $arguments, string $rule): void
    {
        NarviServer::tool($tool, $arguments)
            ->assertHasErrors()
            ->assertStructuredContentPaths(['ok' => false, 'violations.0.file' => 'arguments', 'violations.0.rule' => $rule]);
    }

    /**
     * @return list<array{class-string<Tool>, array<string, mixed>, string}>
     */
    public static function refusedLookups(): array
    {
        return [
            [GetPage::class, ['id' => 999], 'exists'],
            [GetPage::class, ['path' => '/nope'], 'exists'],
            [GetPage::class, ['path' => "/\0"], 'argument'],
            [GetPage::class, [], 'argument'],
            [GetPage::class, ['id' => 1, 'path' => '/'], 'argument'],
            [SavePage::class, ['id' => 999, 'revision' => 1, 'path' => '/a', 'title' => 'A', 'blocks' => []], 'exists'],
            [PublishPage::class, ['id' => 999, 'revision' => 1, 'published' => true], 'exists'],
            [PublishPage::class, ['id' => 'abc', 'published' => true], 'argument'],
            [DeletePage::class, ['id' => 999, 'revision' => 1], 'exists'],
            [DeletePage::class, [], 'argument'],
            [ListPageRevisions::class, ['id' => 999], 'exists'],
            [ListPageRevisions::class, [], 'argument'],
            [RestorePageRevision::class, ['id' => 999, 'restore' => 1, 'revision' => 1], 'exists'],
        ];
    }

    public function test_save_page_creates_a_draft(): void
    {
        NarviServer::tool(SavePage::class, ['path' => '/about', 'title' => 'About', 'blocks' => [self::heading()]])
            ->assertOk()
            ->assertStructuredContentPaths(['ok' => true, 'dry_run' => false, 'action' => 'create', 'page.status' => 'draft', 'page.layout' => 'template', 'wrapped' => ['section-title'], 'publishable' => true, 'violations' => []]);

        $page = Page::sole();
        $this->assertSame('/about', $page->path);
        $this->assertNull($page->published_at);
        $this->assertEquals([(object) ['id' => 'section-title', 'type' => 'core/section', 'version' => 1, 'props' => (object) [], 'children' => [self::heading()]]], $page->blocks);
    }

    public function test_a_block_gets_the_id_the_version_and_the_children_it_misses_and_the_answer_says_so(): void
    {
        $blocks = fn (): array => [(object) ['id' => 'top', 'type' => 'core/section', 'props' => (object) [], 'children' => [
            self::heading(),
            (object) ['type' => 'core/heading', 'props' => (object) ['text' => 'Two', 'level' => 2]],
        ]]];
        $filled = [];
        $isFilled = function ($answer) use (&$filled): bool {
            $filled = json_decode((string) json_encode($answer), true);

            return true;
        };

        NarviServer::tool(ValidatePage::class, ['blocks' => $blocks()])->assertOk()->assertStructuredContentPaths(['ok' => true, 'violations' => [], 'filled.0' => ['path' => '/blocks/0', 'added' => ['version' => 1]]]);
        NarviServer::tool(SavePage::class, ['path' => '/about', 'title' => 'About', 'blocks' => $blocks()])->assertOk()->assertStructuredContentPath('filled', $isFilled);

        $page = Page::sole();
        [$first, $second] = $page->blocks[0]->children;
        $this->assertSame([], app(PageValidator::class)->check($page->blocks));
        $this->assertEquals(self::heading(), $first);
        $this->assertTrue(Str::isUuid($second->id));
        $this->assertSame([
            ['path' => '/blocks/0', 'added' => ['version' => 1]],
            ['path' => '/blocks/0/children/1', 'added' => ['id' => $second->id, 'version' => 1, 'children' => []]],
        ], $filled);

        // Only what is missing: a wrong one is for the caller to fix.
        NarviServer::tool(ValidatePage::class, ['blocks' => [(object) ['id' => null, 'type' => 'core/section', 'props' => (object) []]]])
            ->assertStructuredContentPaths(['ok' => false, 'violations.0.path' => '/0/id']);
    }

    public function test_a_tool_that_writes_a_page_gives_its_revision_at_the_top_too(): void
    {
        $page = Page::factory()->draft()->create(['path' => '/about']);
        $calls = [
            [SavePage::class, ['path' => '/about', 'title' => 'New', 'blocks' => []]],
            [PublishPage::class, ['published' => true]],
            [RestorePageRevision::class, ['restore' => 1]],
            [DeletePage::class, []],
            [RestoreDeletedPage::class, []],
        ];

        foreach ($calls as $index => [$tool, $arguments]) {
            NarviServer::tool($tool, ['id' => $page->id, 'revision' => $index + 1, ...$arguments])->assertOk()->assertStructuredContentPaths(['revision' => $index + 2, 'page.revision' => $index + 2]);
        }
    }

    public function test_the_layout_is_kept_when_it_is_left_out(): void
    {
        $arguments = ['path' => '/offer', 'title' => 'Offer', 'blocks' => []];

        NarviServer::tool(SavePage::class, [...$arguments, 'layout' => 'blank'])->assertOk()->assertStructuredContentPath('page.layout', 'blank');
        $page = Page::sole();
        NarviServer::tool(SavePage::class, [...$arguments, 'id' => $page->id, 'revision' => 1])->assertOk()->assertStructuredContentPath('page.layout', 'blank');
        NarviServer::tool(SavePage::class, [...$arguments, 'id' => $page->id, 'revision' => 1, 'layout' => null])->assertHasErrors()->assertStructuredContentPath('violations.0.path', '/layout');
        NarviServer::tool(SavePage::class, [...$arguments, 'id' => $page->id, 'revision' => 1, 'layout' => 'wide'])->assertHasErrors()->assertStructuredContentPath('violations.0.path', '/layout');
    }

    public function test_a_blank_page_takes_a_theme_of_its_own(): void
    {
        $arguments = ['path' => '/haru', 'title' => 'Haru', 'blocks' => [], 'layout' => 'blank'];
        $paper = ['background' => ['light' => '#fcf1e2', 'dark' => null]];
        $refuse = fn (array $sent, string $path, string $rule) => NarviServer::tool(SavePage::class, [...$arguments, ...$sent])->assertHasErrors()->assertStructuredContentPaths(['violations.0.path' => $path, 'violations.0.rule' => $rule]);

        $refuse(['theme' => $paper, 'layout' => 'template'], '', 'layout');
        $refuse(['theme' => ['colour' => 'red']], '', 'additionalProperties');
        $refuse(['theme' => ['text' => ['light' => '#eeeeee', 'dark' => null]]], '/text/light', 'contrast');

        NarviServer::tool(SavePage::class, [...$arguments, 'theme' => $paper])->assertOk();
        $change = [...$arguments, 'id' => Page::sole()->id];
        NarviServer::tool(SavePage::class, [...$change, 'revision' => 1])->assertOk();
        NarviServer::tool(GetPage::class, ['path' => '/haru'])->assertStructuredContentPath('theme.background.light', '#fcf1e2');
        NarviServer::tool(SavePage::class, [...$change, 'revision' => 1, 'theme' => null])->assertOk();
        $this->assertNull(Page::sole()->theme);
        $this->assertEquals('#fcf1e2', Page::sole()->at(1)['theme']->background->light ?? null);
    }

    public function test_an_empty_theme_is_none(): void
    {
        $page = Page::factory()->create(['path' => '/haru', 'layout' => 'blank', 'theme' => (object) ['radius' => 'lg']]);

        NarviServer::tool(SavePage::class, ['id' => $page->id, 'revision' => 1, 'path' => '/haru', 'title' => 'Haru', 'blocks' => [], 'theme' => []])->assertOk();
        $this->assertNull($page->refresh()->theme);

        // One that an earlier version stored.
        DB::table('pages')->update(['theme' => '[]']);
        $this->withoutVite()->get('/haru')->assertOk();
    }

    public function test_the_appearance_is_kept_when_it_is_left_out(): void
    {
        $arguments = ['path' => '/offer', 'title' => 'Offer', 'blocks' => []];

        NarviServer::tool(SavePage::class, $arguments)->assertOk()->assertStructuredContentPath('page.appearance', 'auto');
        $change = [...$arguments, 'id' => Page::sole()->id];
        NarviServer::tool(SavePage::class, [...$change, 'revision' => 1, 'appearance' => 'dark'])->assertOk()->assertStructuredContentPath('page.appearance', 'dark');
        NarviServer::tool(SavePage::class, [...$change, 'revision' => 2])->assertOk()->assertStructuredContentPath('page.appearance', 'dark');
        NarviServer::tool(SavePage::class, [...$change, 'revision' => 2, 'appearance' => 'sepia'])->assertHasErrors()->assertStructuredContentPaths(['violations.0.path' => '/appearance', 'violations.0.message' => 'The appearance must be one of auto, light, dark.']);
        NarviServer::tool(ListPages::class)->assertOk()->assertStructuredContentPath('pages.0.appearance', 'dark');
    }

    public function test_save_page_updates_a_published_page_and_keeps_it_published(): void
    {
        $page = Page::factory()->published()->create(['path' => '/about', 'description' => 'Old.']);
        $arguments = ['id' => $page->id, 'revision' => 1, 'path' => '/about', 'title' => 'New', 'blocks' => []];

        NarviServer::tool(SavePage::class, $arguments)
            ->assertOk()
            ->assertStructuredContentPaths(['action' => 'update', 'page.id' => $page->id, 'page.status' => 'published']);

        $page->refresh();
        $this->assertSame(['New', 'Old.', []], [$page->title, $page->description, $page->blocks]);
        $this->assertNotNull($page->published_at);

        NarviServer::tool(SavePage::class, [...$arguments, 'revision' => 2, 'description' => null])->assertOk();
        $this->assertNull($page->refresh()->description);
    }

    public function test_save_page_returns_every_violation_and_writes_nothing(): void
    {
        NarviServer::tool(SavePage::class, ['path' => '/login', 'title' => '', 'blocks' => [self::heading(), self::heading()]])
            ->assertHasErrors()
            ->assertStructuredContentCount(3, 'violations')
            ->assertStructuredContentPaths([
                'ok' => false,
                'violations.0.path' => '/path',
                'violations.1.path' => '/title',
                'violations.2.file' => 'page',
                'violations.2.path' => '/1/id',
            ]);

        $this->assertDatabaseEmpty('pages');
    }

    public function test_save_page_refuses_the_path_of_another_page(): void
    {
        Page::factory()->create(['path' => '/about']);

        NarviServer::tool(SavePage::class, ['path' => '/about', 'title' => 'About', 'blocks' => []])
            ->assertHasErrors()
            ->assertStructuredContentPath('violations.0.path', '/path');

        $this->assertDatabaseCount('pages', 1);
    }

    /**
     * @param  class-string<Tool>  $tool
     * @param  array<string, mixed>  $arguments
     */
    #[DataProvider('refusedArguments')]
    public function test_a_bad_argument_is_refused_and_never_ignored(string $tool, array $arguments, string $path): void
    {
        $page = Page::factory()->draft()->create(['path' => '/about']);
        $before = $page->refresh()->getRawOriginal();
        $valid = match ($tool) {
            SavePage::class => ['path' => '/a', 'title' => 'A', 'blocks' => []],
            PublishPage::class => ['id' => $page->id, 'revision' => 1, 'published' => true],
            DeletePage::class => ['id' => $page->id, 'revision' => 1],
            default => [],
        };

        NarviServer::tool($tool, [...$valid, ...$arguments])
            ->assertHasErrors()
            ->assertStructuredContentPaths(['ok' => false, 'violations.0.path' => $path, 'violations.0.found' => null]);

        $this->assertSame($before, Page::sole()->getRawOriginal());
    }

    /**
     * @return iterable<array{class-string<Tool>, array<string, mixed>, string}>
     */
    public static function refusedArguments(): iterable
    {
        yield [SavePage::class, ['dryRun' => true], '/dryRun'];
        yield [SavePage::class, ['title' => "A\0"], '/title'];
        yield [SavePage::class, ['title' => ' '], '/title'];
        yield [SavePage::class, ['title' => str_repeat('a', 256)], '/title'];
        yield [SavePage::class, ['description' => "A\0"], '/description'];
        yield [SavePage::class, ['description' => "\0"], '/description'];
        yield [SavePage::class, ['path' => "/a\0"], '/path'];
        yield [SavePage::class, ['path' => ' '], '/path'];
        yield [SavePage::class, ['blocks' => null], ''];
        yield [SavePage::class, ['blocks' => ''], '/blocks'];
        yield [ValidatePage::class, ['blocks' => ' '], '/blocks'];
        yield [GetBlock::class, ['type' => ' '], '/type'];
        yield [GetPage::class, ['path' => ''], '/id'];
        yield [GetPage::class, ['id' => '', 'path' => '/about'], '/id'];
        yield [GetPage::class, ['id' => ' ', 'path' => '/about'], '/id'];
        yield [ListPages::class, ['dry_run' => true], '/dry_run'];
        yield [ListBlocks::class, ['dry_run' => true], '/dry_run'];
        yield [ListMedia::class, ['dry_run' => true], '/dry_run'];

        yield [SavePage::class, ['revision' => 1], '/revision'];
        yield [PublishPage::class, ['revision' => '1'], '/revision'];
        yield [DeletePage::class, ['revision' => null], '/revision'];

        foreach ([SavePage::class, PublishPage::class, DeletePage::class] as $tool) {
            foreach (['', ' ', 'true', 'false', 0, 1, null, []] as $value) {
                yield [$tool, ['dry_run' => $value], '/dry_run'];
            }

            foreach (['', ' ', '1', 1.5, []] as $value) {
                yield [$tool, ['id' => $value], '/id'];
            }
        }

        foreach (['', ' ', 'true', 1, null] as $value) {
            yield [PublishPage::class, ['published' => $value], '/published'];
        }
    }

    public function test_a_numeric_string_is_not_the_id_of_the_page_it_names(): void
    {
        $page = Page::factory()->draft()->create();

        NarviServer::tool(PublishPage::class, ['id' => (string) $page->id, 'revision' => 1, 'published' => true])->assertHasErrors();
        NarviServer::tool(DeletePage::class, ['id' => (string) $page->id, 'revision' => 1])->assertHasErrors();

        $this->assertNull(Page::sole()->published_at);
    }

    public function test_a_revision_without_the_page_it_is_of_says_what_is_missing(): void
    {
        NarviServer::tool(SavePage::class, ['revision' => 1, 'path' => '/a', 'title' => 'A', 'blocks' => []])
            ->assertHasErrors()
            ->assertStructuredContentPaths(['violations.0.path' => '/revision', 'violations.0.message' => 'Send the "id" of the page with its revision. A new page has neither.']);

        $this->assertDatabaseEmpty('pages');
    }

    public function test_a_wrong_address_is_explained_in_words(): void
    {
        $image = (object) ['id' => 'a', 'type' => 'core/image', 'version' => 1, 'props' => (object) ['src' => '', 'alt' => ''], 'children' => []];

        NarviServer::tool(ValidatePage::class, ['blocks' => [$image]])
            ->assertStructuredContentPaths(['ok' => false, 'violations.0.path' => '/0/props/src', 'violations.0.message' => 'The string must not be empty']);

        $image->props->src = '#chairs';
        NarviServer::tool(ValidatePage::class, ['blocks' => [$image]])
            ->assertStructuredContentPath('violations.0.message', fn (string $message): bool => str_ends_with($message, ' such as "/about#team".'));

        $image->props->src = 'chair.jpg';
        NarviServer::tool(ValidatePage::class, ['blocks' => [$image]])
            ->assertStructuredContentPath('violations.0.message', fn (string $message): bool => str_starts_with($message, 'The text does not have the expected form. '));

        $button = (object) ['id' => 'a', 'type' => 'core/button', 'version' => 1, 'props' => (object) ['label' => 'Write', 'href' => 'mailto:a@b.example'], 'children' => []];
        NarviServer::tool(ValidatePage::class, ['blocks' => [$button]])
            ->assertStructuredContentPath('violations.0.message', fn (string $message): bool => str_contains($message, '"https://"') && str_ends_with($message, 'core/styled-text.'));
    }

    public function test_a_tool_without_arguments_says_so(): void
    {
        NarviServer::tool(ListBlocks::class, ['page' => 2])
            ->assertHasErrors()
            ->assertStructuredContentPath('violations.0.message', 'Unknown argument. This tool takes none.');
    }

    public function test_the_required_arguments_are_advertised(): void
    {
        $tools = array_column($this->send('tools/list')['tools'], 'inputSchema', 'name');

        $this->assertEqualsCanonicalizing(['path', 'title', 'blocks'], $tools['save_page']['required']);
        $this->assertEqualsCanonicalizing(['id', 'revision', 'published'], $tools['publish_page']['required']);
        $this->assertSame(['id', 'revision'], $tools['delete_page']['required']);
        $this->assertArrayNotHasKey('required', $tools['get_block']);
        $this->assertEqualsCanonicalizing(['block', 'fixtures'], $tools['install_block']['required']);
        $this->assertSame(['type'], $tools['remove_block']['required']);
        $this->assertSame(['blocks'], $tools['validate_page']['required']);
    }

    public function test_save_page_cleans_the_title_and_description_as_the_admin_panel_does(): void
    {
        $arguments = ['path' => '/a', 'title' => '  A  ', 'blocks' => []];

        NarviServer::tool(SavePage::class, [...$arguments, 'description' => " Who we are.\n"])->assertOk();
        $page = Page::sole();
        $this->assertSame(['A', 'Who we are.'], [$page->title, $page->description]);

        NarviServer::tool(SavePage::class, ['id' => $page->id, 'revision' => 1, ...$arguments, 'description' => '  '])->assertOk();
        $this->assertNull($page->refresh()->description);
    }

    /**
     * @param  class-string<Tool>  $tool
     * @param  array<string, mixed>  $arguments
     */
    #[DataProvider('validCalls')]
    public function test_an_unexpected_failure_is_a_refusal_without_its_details(string $tool, array $arguments): void
    {
        config(['app.debug' => true]);
        Exceptions::fake();
        $fail = fn () => throw new RuntimeException('SQLSTATE[08006] Host: 127.0.0.1');
        DB::beforeExecuting($fail);
        $this->app->bind(BlockRegistry::class, $fail);

        NarviServer::tool($tool, $arguments)
            ->assertHasErrors()
            ->assertStructuredContentPaths(['ok' => false, 'violations.0.file' => 'server', 'violations.0.path' => '', 'violations.0.rule' => 'internal'])
            ->assertDontSee('SQLSTATE')
            ->assertDontSee('127.0.0.1');

        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_a_failure_that_cannot_be_logged_is_a_refusal_too(): void
    {
        config(['logging.default' => 'single', 'logging.channels.single.path' => '/dev/null/laravel.log']);
        $this->app->bind(BlockRegistry::class, fn () => throw new RuntimeException('Broken.'));
        $log = ini_set('error_log', '/dev/null');

        try {
            NarviServer::tool(ListBlocks::class)->assertStructuredContentPaths(['violations.0.rule' => 'internal']);
        } finally {
            ini_set('error_log', (string) $log);
        }
    }

    /**
     * @return list<array{class-string<Tool>, array<string, mixed>}>
     */
    public static function validCalls(): array
    {
        return [
            [ListBlocks::class, []],
            [GetBlock::class, ['type' => 'core/heading']],
            [ListMedia::class, []],
            [ValidatePage::class, ['blocks' => []]],
            [ListPages::class, []],
            [GetPage::class, ['id' => 1]],
            [SavePage::class, ['path' => '/a', 'title' => 'A', 'blocks' => []]],
            [PublishPage::class, ['id' => 1, 'revision' => 1, 'published' => true]],
            [DeletePage::class, ['id' => 1, 'revision' => 1]],
        ];
    }

    public function test_a_path_taken_between_the_check_and_the_write_is_refused(): void
    {
        Page::saving(fn () => throw new UniqueConstraintViolationException('pgsql', 'insert into "pages"', [], new RuntimeException('SQLSTATE[23505]')));

        NarviServer::tool(SavePage::class, ['path' => '/a', 'title' => 'A', 'blocks' => []])
            ->assertHasErrors()
            ->assertStructuredContentPaths([
                'violations.0.path' => '/path',
                'violations.0.rule' => 'argument',
                'violations.0.message' => 'The path has already been taken.',
            ]);
    }

    public function test_a_message_read_in_parts_is_handled_once_and_whole(): void
    {
        $transport = new class extends StdioTransport
        {
            /** @var list<string> */
            public array $sent = [];

            public function send(string $message): void
            {
                $this->sent[] = $message;
            }

            public function receive(string $part): void
            {
                ($this->handler)($part);
            }
        };
        (new NarviServer($transport))->start();
        request()->attributes->set('of the message before', true);

        foreach (['{"jsonrpc": "2.0", "id": 1, ', "\"method\": \"ping\"}\n", "{\"jsonrpc\": \"2.0\", \"id\": 2, \"method\": \"ping\"}\n"] as $part) {
            $transport->receive($part);
        }

        $this->assertSame([1, 2], array_map(fn (string $sent): mixed => json_decode($sent)->id, $transport->sent));
        $this->assertStringNotContainsString('error', implode($transport->sent));
        $this->assertFalse(request()->attributes->has('of the message before'));
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $page = Page::factory()->draft()->create(['path' => '/about', 'title' => 'About']);
        $before = $page->refresh()->getRawOriginal();
        $dry = ['dry_run' => true];

        NarviServer::tool(SavePage::class, ['path' => '/new', 'title' => 'New', 'blocks' => [], ...$dry])
            ->assertOk()
            ->assertStructuredContentPaths(['dry_run' => true, 'action' => 'create', 'page.id' => null, 'page.path' => '/new']);
        NarviServer::tool(SavePage::class, ['id' => $page->id, 'revision' => 1, 'path' => '/moved', 'title' => 'New', 'blocks' => [], ...$dry])
            ->assertOk()
            ->assertStructuredContentPaths(['action' => 'update', 'page.path' => '/moved']);
        NarviServer::tool(SavePage::class, ['path' => '/new', 'title' => 'New', 'blocks' => [self::heading(level: 9)], ...$dry])
            ->assertOk()
            ->assertStructuredContentPaths(['publishable' => false, 'violations.0.path' => '/0/props/level']);
        NarviServer::tool(PublishPage::class, ['id' => $page->id, 'revision' => 1, 'published' => true, ...$dry])
            ->assertOk()
            ->assertStructuredContentPath('page.status', 'published');
        NarviServer::tool(DeletePage::class, ['id' => $page->id, 'revision' => 1, ...$dry])
            ->assertOk()
            ->assertStructuredContentPaths(['dry_run' => true, 'action' => 'delete', 'page.path' => '/about']);

        $this->assertSame($before, Page::sole()->getRawOriginal());
    }

    public function test_publish_page_publishes_and_unpublishes(): void
    {
        $page = Page::factory()->draft()->create();
        $publish = fn (bool $published) => NarviServer::tool(PublishPage::class, ['id' => $page->id, 'revision' => $page->refresh()->revision, 'published' => $published])->assertOk();

        $publish(true)->assertStructuredContentPaths(['action' => 'publish', 'page.status' => 'published']);
        $since = $page->refresh()->published_at;
        $this->assertNotNull($since);

        $this->travel(1)->hour();
        $publish(true);
        $this->assertEquals($since, $page->refresh()->published_at);

        $publish(false)->assertStructuredContentPaths(['action' => 'unpublish', 'page.status' => 'draft']);
        $this->assertNull($page->refresh()->published_at);
    }

    public function test_a_page_whose_blocks_are_no_longer_valid_is_not_published(): void
    {
        $page = Page::factory()->draft()->create(['blocks' => [self::heading(level: 9)]]);

        NarviServer::tool(PublishPage::class, ['id' => $page->id, 'revision' => 1, 'published' => true])
            ->assertHasErrors()
            ->assertStructuredContentPath('violations.0.path', '/0/props/level');

        $this->assertNull($page->refresh()->published_at);
    }

    public function test_a_page_whose_path_the_application_now_uses_is_not_published(): void
    {
        $page = Page::factory()->draft()->create(['path' => '/login']);

        foreach ([true, false] as $dryRun) {
            NarviServer::tool(PublishPage::class, ['id' => $page->id, 'revision' => 1, 'published' => true, 'dry_run' => $dryRun])
                ->assertHasErrors()
                ->assertStructuredContentPaths(['violations.0.rule' => 'path', 'violations.0.found' => '/login']);
        }

        $this->assertNull($page->refresh()->published_at);
    }

    public function test_delete_page_deletes_the_page(): void
    {
        $page = Page::factory()->create();
        $other = Page::factory()->create();

        NarviServer::tool(DeletePage::class, ['id' => $page->id, 'revision' => 1])
            ->assertOk()
            ->assertStructuredContentPaths(['ok' => true, 'action' => 'delete', 'page.id' => $page->id]);

        $this->assertTrue(Page::sole()->is($other));
    }

    /**
     * @return array<string, mixed> the result of a JSON-RPC request sent as text, as a client does
     */
    private function send(string $method, string $params = '{}'): array
    {
        $transport = new class extends FakeTransporter
        {
            public string $sent = '';

            public function send(string $message): void
            {
                $this->sent = $message;
            }
        };

        (new NarviServer($transport))->handle('{"jsonrpc": "2.0", "id": 1, "method": "'.$method.'", "params": '.$params.'}');

        return json_decode($transport->sent, true)['result'];
    }

    private static function heading(int $level = 1): stdClass
    {
        return (object) [
            'id' => 'title',
            'type' => 'core/heading',
            'version' => 1,
            'props' => (object) ['text' => 'About', 'level' => $level],
            'children' => [],
        ];
    }
}
