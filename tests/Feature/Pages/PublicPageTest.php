<?php

namespace Tests\Feature\Pages;

use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;
use stdClass;
use Tests\TestCase;

class PublicPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_published_page_is_rendered_with_its_composites_expanded(): void
    {
        $installed = $this->app->make(BlockRegistry::class)->blocks;
        $this->app->instance(BlockRegistry::class, new BlockRegistry([...$installed, 'site/title' => new BlockDefinition(
            type: 'site/title',
            version: 1,
            kind: 'composite',
            title: 'Title',
            description: 'The title of a page.',
            props: json_decode('{"type": "object", "additionalProperties": false, "properties": {"text": {"type": "string"}}}'),
            children: [],
            fixtures: [],
            tree: json_decode('{"type": "core/heading", "version": 1, "props": {"text": {"$bind": "text"}, "level": 1}, "children": []}'),
            directory: '',
        )]));

        Page::factory()->create([
            'path' => '/about/team',
            'title' => 'Our team',
            'description' => 'Who we are.',
            'blocks' => [self::node('a', 'core/section', children: [self::node('b', 'site/title', ['text' => 'Team'])])],
        ]);

        $response = $this->get('/about/team')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('site/page')
            ->where('title', 'Our team')
            ->where('description', 'Who we are.')
            ->where('blocks', [[
                'type' => 'core/section',
                'props' => [],
                'children' => [['type' => 'core/heading', 'props' => ['text' => 'Team', 'level' => 1], 'children' => []]],
            ]]));

        // The browser must receive an object, not a list.
        $this->assertStringContainsString('"props":{}', (string) $response->getContent());
    }

    public function test_the_html_head_holds_the_escaped_title_and_description(): void
    {
        Page::factory()->create(['path' => '/about', 'title' => '</title><script>x', 'description' => '"><script>y']);

        $this->get('/about')
            ->assertSee('<title>&lt;/title&gt;&lt;script&gt;x - '.config('app.name').'</title>', false)
            ->assertSee('<meta name="description" content="&quot;&gt;&lt;script&gt;y"', false)
            ->assertDontSee('<script>x', false)
            ->assertDontSee('<script>y', false);
    }

    public function test_a_page_without_a_description_has_no_meta_tag(): void
    {
        Page::factory()->create(['path' => '/about', 'description' => null]);

        $this->get('/about')->assertOk()->assertDontSee('<meta name="description"', false);

        Page::query()->update(['description' => '']);

        $this->get('/about')->assertOk()->assertDontSee('<meta name="description"', false);
    }

    public function test_draft_and_unknown_pages_are_not_found(): void
    {
        Page::factory()->draft()->create(['path' => '/draft']);

        $this->get('/draft')->assertNotFound();
        $this->get('/unknown')->assertNotFound();
    }

    public function test_existing_routes_win_over_a_page(): void
    {
        Page::factory()->create(['path' => '/login']);

        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/login'));
    }

    public function test_the_home_page_falls_back_to_the_welcome_page(): void
    {
        $page = Page::factory()->draft()->create(['path' => '/']);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('welcome'));

        $page->update(['published_at' => now()]);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('site/page'));
    }

    public function test_a_stored_block_that_is_no_longer_valid_is_logged_and_left_out(): void
    {
        Log::spy();
        Page::factory()->create(['path' => '/about', 'blocks' => [
            self::node('a', 'core/section', children: [self::node('b', 'core/removed')]),
            self::node('c', 'core/heading', ['text' => 'Still here', 'level' => 1]),
        ]]);

        $this->get('/about')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('blocks', 1)
            ->where('blocks.0.props.text', 'Still here'));

        Log::shouldHaveReceived('error')->once();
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
