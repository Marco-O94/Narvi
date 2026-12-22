<?php

namespace Tests\Feature\Pages;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\GetPage;
use App\Mcp\Tools\GetSite;
use App\Mcp\Tools\SavePage;
use App\Mcp\Tools\SaveSite;
use App\Models\Media;
use App\Models\Page;
use App\Models\Revision;
use App\Models\User;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SearchEnginesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Not the host of the requests, which can be an alias.
        config(['app.url' => 'https://oak.example/']);
    }

    public function test_the_sitemap_lists_the_public_pages_only(): void
    {
        $this->travelTo('2026-12-22 10:00:00');
        Page::factory()->create(['path' => '/']);
        Page::factory()->create(['path' => '/about/team']);
        Page::factory()->draft()->create(['path' => '/draft']);
        Page::factory()->create(['path' => '/thank-you', 'noindex' => true]);
        Page::factory()->create(['path' => '/withdrawn'])->update(['published_at' => null]);

        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->assertHeaderMissing('Set-Cookie');
        $sitemap = simplexml_load_string((string) $response->getContent());

        $this->assertNotFalse($sitemap);
        $this->assertSame(
            [['https://oak.example/about/team', '2026-12-22T10:00:00+00:00'], ['https://oak.example/', '2026-12-22T10:00:00+00:00']],
            array_map(fn ($url): array => [(string) $url->loc, (string) $url->lastmod], iterator_to_array($sitemap->url, false)),
        );
    }

    public function test_robots_txt_points_at_the_sitemap_and_keeps_engines_out_of_the_panel(): void
    {
        // A file would be served by the web server in place of the route.
        $this->assertFileDoesNotExist(public_path('robots.txt'));

        $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->assertHeaderMissing('Set-Cookie')
            ->assertSee("\nSitemap: https://oak.example/sitemap.xml\n", false)
            ->assertSee(["Disallow: /admin$\n", "Disallow: /admin/\n", "Disallow: /login$\n", "Disallow: /settings/\n"], false)
            ->assertDontSee(["Disallow: /\n", "Disallow: /login\n"], false);
    }

    public function test_discouraging_search_engines_covers_every_public_page(): void
    {
        Page::factory()->create(['path' => '/about']);

        $this->get('/about')->assertHeaderMissing('X-Robots-Tag')->assertDontSee('name="robots"', false);

        Site::current()->save(['discourage_search' => true]);

        // The placeholder at "/" too.
        foreach (['/', '/about'] as $path) {
            $this->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->assertSee('<meta name="robots" content="noindex">', false);
        }

        $this->get('/sitemap.xml')->assertOk()->assertDontSee('<url>', false);
        // An engine that may not open the pages would never read their "noindex".
        $this->get('/robots.txt')->assertOk()->assertDontSee('Sitemap')->assertDontSee("Disallow: /\n", false);
    }

    public function test_a_page_can_ask_to_be_left_out(): void
    {
        Page::factory()->create(['path' => '/thank-you', 'noindex' => true]);

        $this->get('/thank-you')->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->assertSee('<meta name="robots" content="noindex">', false);
    }

    public function test_the_head_describes_the_page_to_those_who_share_it(): void
    {
        $image = self::image('page');
        Site::current()->save(['name' => 'Oak', 'share_image' => self::image('site')->src()]);
        Page::factory()->create(['path' => '/about', 'title' => 'Tables & "chairs"', 'description' => 'Who <we> are.', 'share_image' => $image->src()]);
        Page::factory()->create(['path' => '/plain']);

        $this->get('/about?utm_source=mail')
            ->assertSeeInOrder([
                '<link rel="canonical" href="https://oak.example/about">',
                '<meta property="og:site_name" content="Oak">',
                '<meta property="og:url" content="https://oak.example/about">',
                '<meta property="og:title" content="Tables &amp; &quot;chairs&quot;">',
                '<meta name="twitter:card" content="summary_large_image">',
                '<meta property="og:description" content="Who &lt;we&gt; are.">',
                '<meta property="og:image" content="https://oak.example/storage/media/page.jpg">',
                '<meta property="og:image:width" content="1200">',
                '<meta name="twitter:image" content="https://oak.example/storage/media/page.jpg">',
                '<meta property="og:image:alt" content="A &quot;table&quot;">',
            ], false);

        $this->get('/plain')->assertSee('content="https://oak.example/storage/media/site.jpg"', false);

        // An old state can name an image that was deleted since.
        $image->delete();
        $this->get('/about')->assertSee('content="https://oak.example/storage/media/site.jpg"', false);

        Media::query()->delete();
        $this->get('/about')->assertSee('<meta name="twitter:card" content="summary">', false)->assertDontSee('og:image', false);
    }

    public function test_the_panel_saves_the_new_fields_and_the_history_brings_them_back(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $src = self::image('page')->src();
        $page = Page::factory()->create(['path' => '/about']);
        $body = ['title' => 'About', 'path' => '/about', 'description' => null, 'blocks' => []];

        $this->putJson(route('admin.pages.update', $page), [...$body, 'revision' => 1, 'share_image' => $src, 'noindex' => true])->assertRedirect();
        $this->assertSame([$src, true], [$page->refresh()->share_image, $page->noindex]);

        $this->putJson(route('admin.pages.update', $page), [...$body, 'revision' => 2, 'share_image' => '', 'noindex' => false])->assertRedirect();
        $this->assertSame([null, false], [$page->refresh()->share_image, $page->noindex]);
        $this->assertSame('share image, noindex changed', Revision::history($page->id)[0]['summary']);

        $this->postJson(route('admin.pages.restore', [$page, 2]), ['revision' => 3])->assertRedirect();
        $this->assertSame([$src, true], [$page->refresh()->share_image, $page->noindex]);

        $site = ['name' => 'Oak', 'description' => null, 'language' => 'en', 'header' => [], 'footer' => []];
        $this->putJson(route('admin.site.update'), [...$site, 'revision' => 0, 'share_image' => $src, 'discourage_search' => true])->assertRedirect();
        $this->putJson(route('admin.site.update'), [...$site, 'revision' => 1, 'share_image' => '', 'discourage_search' => false])->assertRedirect();
        $this->assertSame([null, false], [Site::current()->share_image, Site::current()->discourage_search]);

        $this->postJson(route('admin.site.restore', 1), ['revision' => 2])->assertRedirect();
        $this->assertSame([$src, true], [Site::current()->share_image, Site::current()->discourage_search]);
    }

    #[DataProvider('refusedImages')]
    public function test_a_share_image_must_be_in_the_media_library(mixed $image): void
    {
        $this->actingAs(User::factory()->admin()->create());
        self::image('page');
        $page = Page::factory()->create();

        $this->putJson(route('admin.pages.update', $page), ['title' => 'A', 'path' => '/a', 'blocks' => [], 'revision' => 1, 'share_image' => $image])
            ->assertUnprocessable()->assertOnlyJsonValidationErrors('share_image');
        $this->putJson(route('admin.site.update'), ['name' => 'A', 'language' => 'en', 'header' => [], 'footer' => [], 'revision' => 0, 'share_image' => $image])
            ->assertUnprocessable()->assertOnlyJsonValidationErrors('share_image');

        foreach ([
            [SavePage::class, ['path' => '/new', 'title' => 'New', 'blocks' => []]],
            [SaveSite::class, ['revision' => 0]],
        ] as [$tool, $arguments]) {
            NarviServer::tool($tool, [...$arguments, 'share_image' => $image])->assertHasErrors()
                ->assertStructuredContentPaths(['violations.0.path' => '/share_image', 'violations.0.rule' => 'argument']);
        }

        $this->assertDatabaseCount('pages', 1);
        $this->assertDatabaseEmpty('settings');
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function refusedImages(): array
    {
        return [
            'another site' => ['https://evil.example/storage/media/page.jpg'],
            'another host without a scheme' => ['//evil.example/storage/media/page.jpg'],
            'not in the library' => ['/storage/media/other.jpg'],
            'a file of the site' => ['/images/logo-on-dark.png'],
            'the path on the disk' => ['media/page.jpg'],
            'the name in another directory' => ['/storage/media/../media/page.jpg'],
            'a line break' => ["/storage/media/page.jpg\n<script>"],
            'NUL' => ["/storage/media/pa\0ge.jpg"],
            'not text' => [['/storage/media/page.jpg']],
        ];
    }

    public function test_the_tools_read_and_write_the_new_fields(): void
    {
        $src = self::image('page')->src();

        NarviServer::tool(SavePage::class, ['path' => '/about', 'title' => 'About', 'blocks' => [], 'share_image' => $src, 'noindex' => true])->assertOk();
        // Left out, they stay as they are.
        NarviServer::tool(SavePage::class, ['id' => Page::sole()->id, 'revision' => 1, 'path' => '/about', 'title' => 'About us', 'blocks' => []])->assertOk();
        NarviServer::tool(GetPage::class, ['path' => '/about'])->assertOk()->assertStructuredContentPaths(['share_image' => $src, 'noindex' => true]);
        NarviServer::tool(SavePage::class, ['id' => Page::sole()->id, 'revision' => 2, 'path' => '/about', 'title' => 'About us', 'blocks' => [], 'noindex' => 'no'])
            ->assertHasErrors()->assertStructuredContentPath('violations.0.path', '/noindex');

        NarviServer::tool(SaveSite::class, ['revision' => 0, 'share_image' => $src, 'discourage_search' => true])->assertOk()
            ->assertStructuredContentPath('changed', ['share_image', 'discourage_search']);
        NarviServer::tool(GetSite::class)->assertOk()->assertStructuredContentPaths(['share_image' => $src, 'discourage_search' => true]);
        NarviServer::tool(SaveSite::class, ['revision' => 1, 'discourage_search' => null])->assertHasErrors()
            ->assertStructuredContentPath('violations.0.path', '/discourage_search');
    }

    private static function image(string $name): Media
    {
        return Media::query()->create(['path' => "media/$name.jpg", 'name' => "$name.jpg", 'mime_type' => 'image/jpeg', 'size' => 1, 'width' => 1200, 'height' => 630, 'alt' => 'A "table"']);
    }
}
