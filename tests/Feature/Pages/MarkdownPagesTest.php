<?php

namespace Tests\Feature\Pages;

use App\Models\Page;
use App\Models\Redirect;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarkdownPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://oak.example/']);

        Page::factory()->create(['path' => '/', 'title' => 'Home']);
        Page::factory()->create(['path' => '/about/team', 'title' => 'The *team*', 'description' => "Who\nwe are", 'blocks' => [
            ['id' => 'a', 'type' => 'core/text', 'version' => 1, 'props' => (object) ['text' => 'We are **three**.'], 'children' => []],
            ['id' => 'b', 'type' => 'shop/gone', 'version' => 1, 'props' => (object) [], 'children' => []],
        ]]);
    }

    public function test_a_public_page_is_there_as_markdown(): void
    {
        $response = $this->get('/about/team.md')->assertOk()
            ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertHeader('Link', '<https://oak.example/about/team>; rel="canonical"');

        $this->assertSame("# The \\*team\\*\n\nWe are **three**.\n", $response->getContent());
        $this->get('/index.md')->assertOk()->assertHeader('Link', '<https://oak.example/>; rel="canonical"');
        $this->get('/about/team')->assertOk()->assertHeaderMissing('X-Robots-Tag');
    }

    public function test_what_nobody_should_find_has_none(): void
    {
        Page::factory()->draft()->create(['path' => '/draft']);
        Page::factory()->create(['path' => '/thanks', 'noindex' => true]);

        foreach (['/draft.md', '/thanks.md', '/nowhere.md', '/.md', '/robots.txt.md', '/index', '/about/team.md/'] as $path) {
            $this->get($path)->assertStatus($path === '/about/team.md/' ? 200 : 404);
        }

        // An address of an old site that somebody led elsewhere.
        Redirect::add('/about/team.md', '/');
        $this->get('/about/team.md')->assertRedirect('/');
    }

    public function test_the_list_of_the_pages_names_the_public_ones(): void
    {
        Page::factory()->draft()->create(['path' => '/draft']);
        Page::factory()->create(['path' => '/thanks', 'noindex' => true]);
        Site::current()->save(['name' => 'Oak', 'description' => 'Tables [and] chairs']);
        Page::query()->where('path', '/')->sole()->update(['description' => null]);

        $response = $this->get('/llms.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->assertHeader('X-Robots-Tag', 'noindex')->assertHeaderMissing('Set-Cookie');

        $this->assertSame(<<<'TXT'
        # Oak

        > Tables \[and\] chairs

        ## Pages

        - [Home](https://oak.example/index.md)
        - [The \*team\*](https://oak.example/about/team.md): Who we are

        TXT, $response->getContent());
    }

    public function test_a_site_that_hides_from_search_or_from_ai_answers_offers_neither(): void
    {
        foreach (['discourage_search' => true, 'allow_ai_search' => false] as $setting => $value) {
            Site::current()->save([$setting => $value]);
            $this->get('/llms.txt')->assertNotFound();
            $this->get('/about/team.md')->assertNotFound();
            $this->get('/about/team')->assertOk();
            Site::current()->save([$setting => ! $value]);
        }

        // Its crawlers are asked to stay out of the whole site by /robots.txt.
        Site::current()->save(['allow_ai_training' => false]);
        $this->get('/llms.txt')->assertOk();
        $this->get('/about/team.md')->assertOk();
    }
}
