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
use Illuminate\Support\Facades\DB;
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

    public function test_a_page_says_what_it_is_and_where_it_sits(): void
    {
        Site::current()->save(['name' => 'Oak </script>', 'language' => 'it', 'description' => 'Tables', 'share_image' => self::image('share')->src()]);
        Page::factory()->create(['path' => '/', 'title' => 'Home', 'description' => null]);
        Page::factory()->draft()->create(['path' => '/services']);
        Page::factory()->create(['path' => '/services/wood', 'title' => 'Wood', 'noindex' => true]);
        Page::factory()->create(['path' => '/services/wood/oak', 'title' => 'Oak & ash']);
        Page::factory()->create(['path' => '/services/wood/oak/old', 'title' => '</script><script>alert(1)</script>', 'seo_title' => 'Old oak', 'description' => 'Very old']);
        $graph = function (string $path): array {
            $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', (string) $this->get($path)->assertOk()->getContent(), $script));
            $data = json_decode($script[1], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('https://schema.org', $data['@context']);

            return $data['@graph'];
        };

        $this->assertSame([
            ['@type' => 'WebSite', '@id' => 'https://oak.example/#website', 'name' => 'Oak </script>', 'url' => 'https://oak.example/', 'inLanguage' => 'it'],
            ['@type' => 'WebPage', '@id' => 'https://oak.example/#webpage', 'name' => 'Home', 'description' => 'Tables', 'url' => 'https://oak.example/', 'inLanguage' => 'it', 'image' => 'https://oak.example/storage/media/share.jpg'],
        ], $graph('/'));

        [$page, $breadcrumb] = $graph('/services/wood/oak/old');
        $this->assertSame(['WebPage', 'Old oak', 'Very old', $breadcrumb['@id']], [$page['@type'], $page['name'], $page['description'], $page['breadcrumb']['@id']]);
        // Neither the draft nor the page that search engines leave out.
        $this->assertSame([
            [1, 'Home', 'https://oak.example/'],
            [2, 'Oak & ash', 'https://oak.example/services/wood/oak'],
            [3, '</script><script>alert(1)</script>', 'https://oak.example/services/wood/oak/old'],
        ], array_map(fn (array $step): array => [$step['position'], $step['name'], $step['item']], $breadcrumb['itemListElement']));

        $this->get('/services/wood')->assertDontSee('ld+json');
        $this->get('/nothing')->assertNotFound()->assertDontSee('ld+json');

        // No parent is public.
        Page::query()->where('path', '/')->sole()->update(['published_at' => null]);
        $this->assertSame(['WebPage'], array_column($graph('/services/wood/oak'), '@type'));

        Site::current()->save(['discourage_search' => true]);
        $this->get('/services/wood/oak')->assertDontSee('ld+json');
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

    public function test_each_kind_of_ai_crawler_is_refused_on_its_own(): void
    {
        $this->assertStringNotContainsString('Bot', (string) $this->get('/robots.txt')->getContent());

        Site::current()->save(['allow_ai_training' => false]);
        $training = "\n\nUser-agent: GPTBot\nUser-agent: ClaudeBot\nUser-agent: Google-Extended\nUser-agent: CCBot\nUser-agent: Applebot-Extended\nUser-agent: Bytespider\nUser-agent: meta-externalagent\nDisallow: /\n\nSitemap: ";
        $this->get('/robots.txt')->assertSee($training, false)->assertDontSee('SearchBot')->assertDontSee('PerplexityBot')
            ->assertSee("User-agent: *\nDisallow: /admin$\n", false);

        Site::current()->save(['allow_ai_search' => false, 'allow_ai_training' => true]);
        $this->get('/robots.txt')->assertDontSee(Site::AI_CRAWLERS['allow_ai_training'])
            ->assertSee("\n\nUser-agent: OAI-SearchBot\nUser-agent: Claude-SearchBot\nUser-agent: PerplexityBot\nDisallow: /\n\nSitemap: ", false);

        // No group opens the panel.
        Site::current()->save(['allow_ai_training' => false]);
        $groups = array_filter(explode("\n\n", (string) $this->get('/robots.txt')->getContent()), fn (string $group): bool => str_starts_with($group, 'User-agent'));
        $this->assertCount(3, $groups);

        foreach ($groups as $group) {
            $this->assertMatchesRegularExpression('~^Disallow: /(admin/)?$~m', $group);
            $this->assertStringNotContainsString('Allow:', $group);
        }
    }

    public function test_every_public_page_has_the_icon_and_the_codes_of_the_site(): void
    {
        $this->get('/')->assertSee('<link rel="icon" href="/favicon.ico" sizes="any">', false)->assertDontSee('site-verification')->assertDontSee('msvalidate');

        $icon = self::image('icon', 512);
        $this->actingAs(User::factory()->admin()->create())->putJson(route('admin.site.update'), [
            'name' => 'Oak', 'language' => 'en', 'revision' => 0, 'icon' => $icon->src(), 'google_verification' => 'a-b_C1=', 'bing_verification' => '0', 'allow_ai_search' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse(Site::current()->allow_ai_search);
        $tags = [
            '<link rel="icon" href="/storage/media/icon.jpg">', '<link rel="apple-touch-icon" href="/storage/media/icon.jpg">',
            '<meta name="google-site-verification" content="a-b_C1=">', '<meta name="msvalidate.01" content="0">',
        ];

        // The site without pages, then a home page, and an address without a page.
        $this->get('/')->assertInertia(fn ($page) => $page->component('site/placeholder'))->assertSee($tags, false)->assertDontSee('favicon.ico');
        Page::factory()->create(['path' => '/']);
        $this->get('/')->assertInertia(fn ($page) => $page->component('site/page'))->assertSee($tags, false);
        $this->get('/nothing')->assertNotFound()->assertSee($tags, false);
        $this->get('/admin')->assertSee('favicon.ico')->assertDontSee('msvalidate');

        // An old state can name an image that was deleted since.
        $icon->delete();
        $this->get('/')->assertSee('favicon.ico');

        // A state from before the settings existed brings back their defaults.
        Revision::query()->update(['content' => '{"name": "Before"}']);
        $this->postJson(route('admin.site.restore', 0), ['revision' => 1])->assertRedirect();
        $this->assertSame([null, null, null, true], [Site::current()->icon, Site::current()->google_verification, Site::current()->bing_verification, Site::current()->allow_ai_search]);
    }

    public function test_only_the_code_and_a_square_image_are_accepted(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $site = ['name' => 'Oak', 'language' => 'en', 'revision' => 0];

        foreach (['<meta name="google-site-verification" content="abc" />', 'a b', "abc\n", "a\0", 'é', '"', ['abc'], str_repeat('a', 256)] as $code) {
            $response = NarviServer::tool(SaveSite::class, ['revision' => 0, 'google_verification' => $code, 'bing_verification' => $code]);

            if ($code === "abc\n") {
                // The line break of a paste is trimmed.
                $response->assertOk();
                Site::current()->save(['google_verification' => null, 'bing_verification' => null]);
                $site['revision'] = Site::current()->revision;

                continue;
            }

            $response->assertHasErrors()->assertStructuredContentPaths(['violations.0.path' => '/google_verification', 'violations.1.path' => '/bing_verification']);
        }

        $this->putJson(route('admin.site.update'), [...$site, 'google_verification' => '<meta name="google-site-verification" content="abc" />'])
            ->assertUnprocessable()->assertOnlyJsonValidationErrors(['google_verification' => 'must be only the code']);

        foreach ([self::image('wide')->src(), self::image('small', 179)->src(), '/storage/media/none.png'] as $icon) {
            $this->putJson(route('admin.site.update'), [...$site, 'icon' => $icon])->assertUnprocessable()->assertOnlyJsonValidationErrors('icon');
        }

        $this->putJson(route('admin.site.update'), [...$site, 'allow_ai_training' => 'no'])->assertUnprocessable()->assertOnlyJsonValidationErrors('allow_ai_training');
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

    public function test_a_shared_link_gets_the_jpeg_made_for_it(): void
    {
        $image = self::image('page');
        $image->forceFill(['share' => ['path' => 'media/page-share.jpg', 'width' => 900, 'height' => 450, 'bytes' => 9]])->save();
        Page::factory()->create(['path' => '/about', 'share_image' => $image->src()]);

        $this->get('/about')->assertSeeInOrder([
            '<meta property="og:image" content="https://oak.example/storage/media/page-share.jpg">',
            '<meta property="og:image:type" content="image/jpeg">',
            '<meta property="og:image:width" content="900">',
            '<meta property="og:image:height" content="450">',
            '<meta name="twitter:image" content="https://oak.example/storage/media/page-share.jpg">',
        ], false);

        // An animation has none.
        $image->forceFill(['share' => []])->save();
        $this->get('/about')->assertSee('<meta property="og:image" content="https://oak.example/storage/media/page.jpg">', false);
    }

    public function test_a_title_for_search_engines_takes_the_place_of_the_other(): void
    {
        $this->actingAs(User::factory()->create());
        Site::current()->save(['name' => 'Oak']);
        $page = Page::factory()->create(['path' => '/about', 'title' => 'About', 'description' => null, 'blocks' => []]);
        $before = $page->revision;
        $body = ['title' => 'About', 'path' => '/about', 'description' => null, 'blocks' => []];
        $titles = fn (string $title, string $shared) => $this->get('/about')->assertSee(["<title>$title</title>", "<meta property=\"og:title\" content=\"$shared\">", "<meta name=\"twitter:title\" content=\"$shared\">"], false);

        $titles('About · Oak', 'About');

        $this->putJson(route('admin.pages.update', $page), [...$body, 'revision' => 1, 'seo_title' => 'Who makes our tables'])->assertRedirect();
        $titles('Who makes our tables', 'Who makes our tables');
        $this->assertSame('seo title changed', Revision::entries($page->id)->value('summary'));

        // Left out, it stays. Null or a blank text removes it.
        NarviServer::tool(SavePage::class, [...$body, 'id' => $page->id, 'revision' => 2, 'title' => 'About us'])->assertOk();
        NarviServer::tool(GetPage::class, ['path' => '/about'])->assertOk()->assertStructuredContentPath('seo_title', 'Who makes our tables');
        NarviServer::tool(SavePage::class, [...$body, 'id' => $page->id, 'revision' => 3, 'seo_title' => ' '])->assertOk();
        $this->assertNull($page->refresh()->seo_title);
        NarviServer::tool(SavePage::class, [...$body, 'id' => $page->id, 'revision' => 4, 'seo_title' => str_repeat('a', 256)])->assertHasErrors()->assertStructuredContentPath('violations.0.path', '/seo_title');

        $this->postJson(route('admin.pages.restore', [$page, 3]), ['revision' => 4])->assertRedirect();
        $this->assertSame('Who makes our tables', $page->refresh()->seo_title);

        // A state from before the field existed.
        DB::table('revisions')->where('page_id', $page->id)->where('revision', $before)->update(['content' => DB::raw("content - 'seo_title'")]);
        $this->postJson(route('admin.pages.restore', [$page, $before]), ['revision' => 5])->assertRedirect();
        $this->assertNull($page->refresh()->seo_title);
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
        $this->assertSame('share image, noindex changed', Revision::entries($page->id)->value('summary'));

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

    private static function image(string $name, ?int $side = null): Media
    {
        return Media::query()->create(['path' => "media/$name.jpg", 'name' => "$name.jpg", 'mime_type' => 'image/jpeg', 'size' => 1, 'width' => $side ?? 1200, 'height' => $side ?? 630, 'alt' => 'A "table"']);
    }
}
