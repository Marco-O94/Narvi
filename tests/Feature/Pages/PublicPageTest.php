<?php

namespace Tests\Feature\Pages;

use App\Installation\Checks;
use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use App\Site;
use App\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\ViteException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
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
            ->where('title', 'Our team · '.config('app.name'))
            ->where('description', 'Who we are.')
            ->where('blocks', [[
                'type' => 'core/section',
                'props' => [],
                'children' => [['type' => 'core/heading', 'props' => ['text' => 'Team', 'level' => 1], 'children' => []]],
            ]]));

        // The browser must receive an object, not a list.
        $this->assertStringContainsString('"props":{}', (string) $response->getContent());
    }

    public function test_the_browser_of_a_guest_asks_again_and_is_told_when_nothing_changed(): void
    {
        // In a test every request shares one Vite, which writes the preload tags of a file only once.
        $this->withoutVite();
        $page = Page::factory()->create(['path' => '/about', 'title' => 'About']);

        $response = $this->get('/about')->assertOk()->assertHeader('Cache-Control', 'no-cache, private');
        $tag = (string) $response->headers->get('ETag');
        $this->assertNotSame('', $tag);

        $again = $this->get('/about', ['If-None-Match' => $tag])->assertStatus(304)->assertHeader('ETag', $tag);
        $this->assertSame('', $again->getContent());
        // As Apache gives it back when it compresses the page.
        $this->get('/about', ['If-None-Match' => substr($tag, 0, -1).'-gzip"'])->assertStatus(304);
        $this->assertStringContainsString('X-Inertia', (string) $again->headers->get('Vary'));

        // The same address answers a visit of Inertia with JSON.
        $this->get('/about', ['If-None-Match' => $tag, 'X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion()])->assertOk()->assertJsonPath('component', 'site/page');

        // What belongs to one session is in the page: the choice of a theme, or the errors of a form.
        $this->withUnencryptedCookie('appearance', 'dark')->get('/about', ['If-None-Match' => $tag])->assertOk();
        $this->withUnencryptedCookie('appearance', 'system');
        Route::middleware('web')->post('/form', fn () => throw ValidationException::withMessages(['email' => 'Wrong.']));
        $this->from('/about')->post('/form')->assertRedirect('/about');
        $this->get('/about', ['If-None-Match' => $tag])->assertOk()->assertSee('Wrong.');
        $this->get('/about', ['If-None-Match' => $tag])->assertStatus(304);

        $page->update(['title' => 'About us']);
        $this->get('/about', ['If-None-Match' => $tag])->assertOk()->assertSee('About us');
    }

    public function test_only_the_public_pages_of_guests_have_a_tag(): void
    {
        Page::factory()->create(['path' => '/about']);

        foreach (['/', '/nothing', '/login', '/admin'] as $address) {
            $this->get($address)->assertHeaderMissing('ETag')->assertHeader('Cache-Control', 'no-cache, private');
        }

        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => time()]);

        foreach (['/about', '/admin', '/admin/pages', '/admin/media/library', '/settings/users'] as $address) {
            $this->get($address)->assertOk()->assertHeaderMissing('ETag')->assertHeader('Cache-Control', 'no-cache, private');
        }
    }

    public function test_the_html_head_holds_the_escaped_title_and_description(): void
    {
        Page::factory()->create(['path' => '/about', 'title' => '</title><script>x', 'description' => '"><script>y']);

        $this->get('/about')
            ->assertSee('<title>&lt;/title&gt;&lt;script&gt;x · '.config('app.name').'</title>', false)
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

    public function test_a_page_described_as_zero_does_not_take_the_description_of_the_site(): void
    {
        Site::current()->save(['description' => 'Tables.']);
        Page::factory()->create(['path' => '/about', 'description' => '0']);

        $this->get('/about')->assertSee('<meta name="description" content="0"', false);
    }

    public function test_the_header_and_the_footer_surround_the_page(): void
    {
        Log::spy();
        Page::factory()->create(['path' => '/about']);
        Site::current()->save([
            'header' => [
                self::node('a', 'core/removed'),
                self::node('b', 'core/nav', ['label' => 'Main', 'links' => [(object) ['label' => 'Home', 'href' => '/']]]),
            ],
            'footer' => [self::node('a', 'core/text', ['text' => 'Closed in August.']), self::node('b', 'core/removed')],
        ]);

        $this->get('/about')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('header', 1)
            ->where('header.0.props.links.0.href', '/')
            ->where('blocks.0.type', 'core/heading')
            ->where('footer', [['type' => 'core/text', 'props' => ['text' => 'Closed in August.'], 'children' => []]]));

        // The blocks that are no longer installed are left out.
        Log::shouldHaveReceived('error')->twice();
    }

    public function test_a_blank_page_shows_only_its_blocks(): void
    {
        Site::current()->save(['header' => [self::node('a', 'core/section')], 'footer' => [self::node('a', 'core/section')]]);
        Page::factory()->create(['path' => '/', 'layout' => 'blank', 'blocks' => [self::node('b', 'core/section')]]);
        Page::factory()->create(['path' => '/about']);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->where('header', [])->where('footer', [])->has('blocks', 1));
        $this->get('/about')->assertOk()->assertInertia(fn (Assert $page) => $page->has('header', 1)->has('footer', 1));
        $this->get('/nope')->assertNotFound()->assertInertia(fn (Assert $page) => $page->has('header', 1)->has('footer', 1));
    }

    public function test_a_page_with_its_own_appearance_has_it_whatever_the_visitor_chose(): void
    {
        foreach (['auto', 'light', 'dark'] as $appearance) {
            Page::factory()->create(['path' => "/$appearance", 'appearance' => $appearance]);
        }

        $this->withUnencryptedCookie('appearance', 'dark');
        $this->get('/auto')->assertSee('class="dark"', false)->assertInertia(fn (Assert $page) => $page->missing('appearance'));
        $this->get('/light')->assertSee('style="color-scheme: light"', false)->assertDontSee('class="dark"', false)
            ->assertSee("const appearance = 'light';", false)->assertInertia(fn (Assert $page) => $page->where('appearance', 'light'));

        $this->withUnencryptedCookie('appearance', 'light');
        $this->get('/dark')->assertSee('class="dark"', false)->assertInertia(fn (Assert $page) => $page->where('appearance', 'dark'));
    }

    public function test_the_html_head_uses_the_settings_of_the_site(): void
    {
        Site::current()->save(['name' => 'Oak & <b>', 'description' => 'Tables & "chairs".', 'language' => 'pt-BR']);
        Page::factory()->create(['path' => '/', 'title' => 'Oak & <b>', 'description' => null]);
        Page::factory()->create(['path' => '/about', 'title' => 'Oak & <b>', 'description' => 'Who we are.']);

        $this->get('/')
            ->assertSee('<html lang="pt-BR"', false)
            ->assertSee('<title>Oak &amp; &lt;b&gt;</title>', false)
            ->assertSee('<meta name="description" content="Tables &amp; &quot;chairs&quot;."', false);

        $this->get('/about')
            ->assertSee('<title>Oak &amp; &lt;b&gt; · Oak &amp; &lt;b&gt;</title>', false)
            ->assertSee('<meta name="description" content="Who we are."', false);

        // The panel is not written in the language of the site.
        $this->get('/login')->assertSee('<html lang="en"', false)->assertSee('<title>'.config('app.name').'</title>', false);
    }

    public function test_every_public_page_follows_the_theme_of_the_site(): void
    {
        $this->buildFonts(['instrument-sans', 'inter', 'fraunces']);
        Page::factory()->create(['path' => '/about']);

        $this->get('/about')->assertDontSee('html:root{', false)
            ->assertSee('"Instrument Sans"', false)->assertDontSee('"Fraunces"', false);

        $theme = Theme::defaults();
        $theme->font_heading = 'fraunces';
        $theme->primary->light = '#1d4ed8';
        Site::current()->save(['theme' => $theme]);

        foreach (['/', '/about', '/nothing'] as $address) {
            $html = (string) $this->get($address)->getContent();

            $this->assertStringContainsString('<style>html:root{', $html);
            $this->assertStringContainsString('--primary:#1d4ed8;', $html);
            $this->assertStringContainsString('font-family: "Fraunces"', $html);
            $this->assertStringNotContainsString('font-family: "Inter"', $html);
            // The fonts come from the site: a visitor asks no one else for them.
            $this->assertDoesNotMatchRegularExpression('~url\(["\']?(https?:)?//~', $html);
        }

        $this->get('/login')->assertDontSee('html:root{', false);
    }

    public function test_a_blank_page_can_have_a_theme_of_its_own(): void
    {
        $this->buildFonts(['instrument-sans', 'newsreader']);
        $own = json_decode('{"background": {"light": "#fcf1e2", "dark": null}, "font_heading": "newsreader"}');
        $page = Page::factory()->create(['path' => '/haru', 'layout' => 'blank', 'theme' => $own]);
        Page::factory()->create(['path' => '/about']);

        $this->get('/haru')->assertSee('--background:#fcf1e2;', false)->assertSee('"Newsreader"', false);
        $this->get('/about')->assertDontSee('#fcf1e2', false)->assertDontSee('"Newsreader"', false);

        // The header of the site is not drawn for it.
        $page->update(['layout' => 'template']);
        $this->get('/haru')->assertDontSee('#fcf1e2', false);

        // It says nothing that a theme can be, such as after a downgrade.
        $page->update(['layout' => 'blank', 'theme' => (object) ['colour' => 'red']]);
        $this->get('/haru')->assertOk()->assertDontSee('html:root{', false);
    }

    public function test_the_doctor_says_when_the_fonts_are_not_served(): void
    {
        $theme = Theme::defaults();
        $this->buildFonts(['instrument-sans']);
        $this->assertSame('ok', Checks::fonts($theme)->status);
        // The page that asked still writes them.
        $this->assertStringContainsString('as="font"', (string) Vite::fonts());

        $theme->font_heading = 'newsreader';
        $this->assertSame('warning', Checks::fonts($theme)->status);

        // A development server that lost its list: Laravel then writes nothing, without an error.
        $this->buildFonts(['instrument-sans']);
        File::delete(dirname(Vite::hotFile()).'/fonts-manifest.dev.json');
        $check = Checks::fonts(Theme::defaults());
        $this->assertSame('warning', $check->status);
        $this->assertStringContainsString('start it again', (string) $check->fix);
    }

    public function test_a_page_is_shown_when_the_build_does_not_have_the_font_of_the_theme(): void
    {
        $this->buildFonts(['instrument-sans']);
        Page::factory()->create(['path' => '/about']);
        $theme = Theme::defaults();
        $theme->font_body = 'inter';
        Site::current()->save(['theme' => $theme]);
        Exceptions::fake();

        $this->get('/about')->assertOk()->assertSee('"Instrument Sans"', false);

        Exceptions::assertReported(ViteException::class);

        // Once an hour, and not at the rate of the visits.
        $this->get('/about')->assertOk();
        Exceptions::assertReportedCount(1);
    }

    public function test_draft_and_unknown_pages_are_not_found(): void
    {
        Page::factory()->draft()->create(['path' => '/draft']);

        $this->get('/draft')->assertNotFound();
        $this->get('/unknown')->assertNotFound();
    }

    public function test_the_words_of_the_404_page_are_in_the_language_of_the_site(): void
    {
        foreach (['it', 'it-CH', 'IT'] as $language) {
            Site::current()->save(['name' => 'Oak', 'language' => $language]);

            $this->get('/unknown')->assertNotFound()->assertSee('<title>Pagina non trovata · Oak</title>', false)->assertInertia(fn (Assert $page) => $page
                ->where('words', Lang::get('site.not_found', [], 'it'))->where('words.link', 'Vai alla pagina iniziale')->where('lang', null));
        }

        // Without a file for the language they are in English, and the page says so.
        foreach (['fi' => 'en', 'en-GB' => null] as $language => $lang) {
            Site::current()->save(['language' => $language]);

            $this->get('/unknown')->assertNotFound()->assertSee('<title>Page not found · Oak</title>', false)
                ->assertInertia(fn (Assert $page) => $page->where('words.title', 'Page not found')->where('lang', $lang));
        }
    }

    public function test_a_page_has_a_link_to_its_content_in_the_language_of_the_site(): void
    {
        Page::factory()->create(['path' => '/about']);

        foreach (['it' => ['words' => 'Vai al contenuto', 'lang' => null], 'fi' => ['words' => 'Skip to the content', 'lang' => 'en']] as $language => $skip) {
            Site::current()->save(['language' => $language]);

            foreach (['/about', '/unknown'] as $path) {
                $this->get($path)->assertInertia(fn (Assert $page) => $page->where('skip', $skip));
            }
        }
    }

    public function test_the_image_at_the_top_of_a_page_is_preloaded(): void
    {
        $media = Media::query()->create(['path' => 'media/oak.jpg', 'name' => 'oak.jpg', 'mime_type' => 'image/jpeg', 'size' => 1, 'width' => 1000, 'height' => 500]);
        $media->forceFill(['variants' => [['width' => 480, 'path' => 'media/oak-480.webp', 'bytes' => 1], ['width' => 960, 'path' => 'media/oak-960.webp', 'bytes' => 1]]])->save();
        $image = fn (string $id, string $src): stdClass => self::node($id, 'core/image', ['src' => $src, 'alt' => '']);
        $hero = self::node('h', 'core/hero-with-image', ['title' => 'Oak', 'text' => 'Tables.', 'buttonLabel' => 'Visit', 'buttonHref' => '/', 'src' => $media->src(), 'alt' => '']);
        $preloads = fn (string $path): array => preg_match_all('/<link rel="preload" as="image".*>/', (string) $this->get($path)->assertOk()->getContent(), $tags) ? $tags[0] : [];

        Page::factory()->create(['path' => '/hero', 'blocks' => [$hero, self::node('s', 'core/section', children: [$image('i', '/images/other.jpg')])]]);
        $this->assertSame(['<link rel="preload" as="image" imagesrcset="/storage/media/oak-480.webp 480w, /storage/media/oak-960.webp 960w" imagesizes="100vw" fetchpriority="high">'], $preloads('/hero'));
        $this->get('/hero')->assertInertia(fn (Assert $page) => $page->where('lead', $media->src()));

        // Inside a list, and not of the library.
        $gallery = self::node('g', 'core/gallery', ['images' => [(object) ['src' => 'https://example.com/a.jpg?b&c', 'alt' => ''], (object) ['src' => $media->src(), 'alt' => '']]]);
        Page::factory()->create(['path' => '/gallery', 'blocks' => [self::node('s', 'core/section', children: [$gallery])]]);
        $this->assertSame(['<link rel="preload" as="image" href="https://example.com/a.jpg?b&amp;c" fetchpriority="high">'], $preloads('/gallery'));

        Page::factory()->create(['path' => '/text', 'blocks' => [self::node('a', 'core/section'), self::node('b', 'core/section', children: [$image('i', $media->src())])]]);
        $this->assertSame([], $preloads('/text'));

        // Behind the first section, and not in a window that is closed.
        Page::factory()->create(['path' => '/photo', 'blocks' => [self::node('s', 'core/section', ['backgroundImage' => $media->src()], [$image('i', '/images/other.jpg')])]]);
        $this->get('/photo')->assertInertia(fn (Assert $page) => $page->where('lead', $media->src()));
        Page::factory()->create(['path' => '/window', 'blocks' => [self::node('s', 'core/section', children: [self::node('d', 'core/dialog', ['label' => 'Oak', 'title' => 'Oak'], [$image('i', $media->src())])])]]);
        $this->assertSame([], $preloads('/window'));

        // Not what a visitor sees first: in a closed tab, and under a long text.
        $text = fn (string $id, int $length): stdClass => self::node($id, 'core/text', ['text' => str_repeat('a', $length)]);
        $tabs = fn (stdClass ...$children): stdClass => self::node('t', 'core/tabs', ['label' => 'Tables', 'labels' => ['Oak', 'Ash']], $children);

        foreach ([[0, $tabs($text('a', 9), $image('i', $media->src()))], [1, $tabs($image('i', $media->src()), $text('a', 9))], [0, self::node('s', 'core/stack', children: [$text('a', 1000), $image('i', $media->src())])], [1, self::node('s', 'core/stack', children: [$text('a', 500), $image('i', $media->src())])]] as $index => [$count, $block]) {
            Page::factory()->create(['path' => "/lead-$index", 'blocks' => [$block]]);
            $this->assertCount($count, $preloads("/lead-$index"), "Page $index");
        }

        $this->get('/text')->assertInertia(fn (Assert $page) => $page->where('lead', null));
        $this->assertSame([], $preloads('/'));
    }

    public function test_existing_routes_win_over_a_page(): void
    {
        Page::factory()->create(['path' => '/login']);

        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/login'));
    }

    public function test_a_site_without_a_home_page_shows_a_placeholder(): void
    {
        $page = Page::factory()->draft()->create(['path' => '/']);

        Site::current()->save(['name' => 'Oak', 'language' => 'it']);
        $placeholder = fn (bool $canOpenPanel) => $this->get('/')->assertOk()
            ->assertSee('<html lang="it"', false)
            ->assertSee('<title>Oak</title>', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('site/placeholder')
                ->where('title', 'Oak')
                ->where('canOpenPanel', $canOpenPanel));

        $placeholder(false);
        $this->actingAs(User::factory()->unapproved()->create());
        $placeholder(false);
        $this->actingAs(User::factory()->create());
        $placeholder(true);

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
     * Makes the pages read the fonts of a build that has only these.
     *
     * @param  list<string>  $aliases
     */
    private function buildFonts(array $aliases): void
    {
        $directory = storage_path('framework/testing/'.Str::random());
        File::ensureDirectoryExists($directory);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($directory));

        $styles = array_map(
            fn (string $alias): string => '@font-face { font-family: "'.Str::headline($alias).'"; src: url("/build/assets/'.$alias.'.woff2"); }',
            array_combine($aliases, $aliases),
        );
        File::put("$directory/fonts-manifest.dev.json", (string) json_encode([
            'version' => 1,
            'families' => array_fill_keys($aliases, []),
            'preloads' => array_map(fn (string $alias): array => ['alias' => $alias, 'url' => "/build/assets/$alias.woff2", 'type' => 'font/woff2'], $aliases),
            'style' => ['inline' => implode($styles), 'familyStyles' => $styles],
        ]));
        File::put("$directory/hot", 'http://localhost');
        Vite::useHotFile("$directory/hot");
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
