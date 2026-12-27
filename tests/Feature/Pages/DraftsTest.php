<?php

namespace Tests\Feature\Pages;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\PublishPage;
use App\Mcp\Tools\RestorePageRevision;
use App\Mcp\Tools\SavePage;
use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use stdClass;
use Tests\TestCase;

class DraftsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_panel_and_an_agent_save_and_publish_an_unfinished_draft_alike(): void
    {
        $this->actingAs(User::factory()->create());
        $page = fn (string $path): array => ['path' => $path, 'title' => 'Unfinished', 'blocks' => [
            self::node('title', 'core/heading', ['level' => 9]),
            self::node('more', 'core/section', children: [self::node('text', 'core/text', ['text' => '[Click](javascript:alert)'])]),
            self::node('gone', 'site/removed'),
        ]];

        $this->postJson(route('admin.pages.store'), $page('/panel'))->assertRedirect();
        NarviServer::tool(SavePage::class, $page('/agent'))
            ->assertOk()
            ->assertStructuredContentPaths([
                'publishable' => false,
                'wrapped' => ['section-title'],
                'warnings' => [],
                'violations.0.path' => '/0/props',
                'violations.0.rule' => 'required',
            ]);

        [$panel, $agent] = Page::query()->orderByDesc('path')->get();
        $this->assertSame('section-title', $panel->blocks[0]->id);
        $this->assertEquals($panel->blocks, $agent->blocks);

        $refused = json_decode((string) $this->putJson(route('admin.pages.publish', $panel), ['revision' => 1])->assertUnprocessable()->getContent(), true)['errors'];
        $this->assertSame(['blocks/0/children/0/props', 'blocks/1/children/0/props/text', 'blocks/2/type'], array_keys($refused));

        NarviServer::tool(PublishPage::class, ['id' => $agent->id, 'revision' => 1, 'published' => true])
            ->assertHasErrors()
            ->assertStructuredContentCount(count($refused), 'violations')
            ->assertStructuredContentPaths([
                'violations.0.path' => '/0/children/0/props',
                'violations.1.path' => '/1/children/0/props/text',
                'violations.1.rule' => 'format',
                'violations.1.message' => $refused['blocks/1/children/0/props/text'][0],
            ]);
        $this->assertSame(0, Page::query()->whereNotNull('published_at')->count());
    }

    public function test_a_public_page_is_not_saved_unfinished_and_the_refusal_says_the_way_out(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->published()->create(['path' => '/about', 'blocks' => []]);
        $change = ['path' => '/about', 'title' => 'New', 'revision' => 1, 'blocks' => [self::node('a', 'core/heading', ['text' => 'Hello'])]];

        $this->putJson(route('admin.pages.update', $page), $change)->assertUnprocessable()->assertOnlyJsonValidationErrors(['blocks/0/props', 'blocks']);
        NarviServer::tool(SavePage::class, [...$change, 'id' => $page->id])
            ->assertHasErrors()
            ->assertStructuredContentPaths(['violations.0.rule' => 'required', 'violations.1.rule' => 'published', 'violations.1.path' => '']);
        $this->assertSame(1, $page->refresh()->revision);

        NarviServer::tool(PublishPage::class, ['id' => $page->id, 'revision' => 1, 'published' => false])->assertOk();
        NarviServer::tool(SavePage::class, [...$change, 'id' => $page->id, 'revision' => 2])->assertOk()->assertStructuredContentPath('publishable', false);
    }

    public function test_a_state_of_a_draft_comes_back_unfinished_and_with_its_layout_and_appearance(): void
    {
        $page = Page::factory()->draft()->create(['path' => '/about', 'layout' => 'blank', 'appearance' => 'dark', 'blocks' => [self::node('a', 'core/heading')]]);
        $page->update(['layout' => 'template', 'appearance' => 'light', 'blocks' => []]);

        NarviServer::tool(RestorePageRevision::class, ['id' => $page->id, 'restore' => 1, 'revision' => 2])->assertOk()->assertStructuredContentPaths(['page.layout' => 'blank', 'page.appearance' => 'dark']);
        $this->assertEquals([self::node('a', 'core/heading')], $page->refresh()->blocks);

        // As the history was before a page had them.
        DB::table('revisions')->where('page_id', $page->id)->where('revision', 1)->update(['content' => DB::raw("content::jsonb - 'layout' - 'appearance'")]);
        NarviServer::tool(RestorePageRevision::class, ['id' => $page->id, 'restore' => 1, 'revision' => 3])->assertOk()->assertStructuredContentPaths(['page.layout' => 'template', 'page.appearance' => 'auto']);
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  list<stdClass>  $children
     */
    private static function node(string $id, string $type, array $props = [], array $children = []): stdClass
    {
        return (object) ['id' => $id, 'type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => $children];
    }
}
