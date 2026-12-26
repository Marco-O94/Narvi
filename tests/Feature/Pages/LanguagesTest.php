<?php

namespace Tests\Feature\Pages;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\GetPage;
use App\Mcp\Tools\GetSite;
use App\Mcp\Tools\ListPages;
use App\Mcp\Tools\ListRedirects;
use App\Mcp\Tools\RestoreDeletedPage;
use App\Mcp\Tools\RestoreSiteRevision;
use App\Mcp\Tools\SavePage;
use App\Mcp\Tools\SaveSite;
use App\Models\Page;
use App\Models\Proposal;
use App\Models\Redirect;
use App\Models\User;
use App\PublicPage;
use App\Site;
use App\Sitemap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Modules\Modules;
use RuntimeException;
use Tests\TestCase;

class LanguagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://oak.example']);
        Site::current()->save([
            'name' => 'Oak',
            'language' => 'it',
            'description' => 'Tavoli',
            'header' => [self::block('it-top')],
            'footer' => [self::block('it-end')],
            'languages' => (object) ['de' => (object) [], 'en' => (object) ['header' => [self::block('en-top')]]],
        ]);
    }

    public function test_a_page_speaks_its_language_all_the_way_through(): void
    {
        $this->page('/chi-siamo');
        $this->page('/en/about', 'en', ['title' => 'About', 'description' => null]);
        $this->page('/en', 'en', ['title' => 'Home']);
        $this->page('/', null, ['title' => 'Casa']);

        $this->get('/chi-siamo')->assertOk()
            ->assertSee('<html lang="it"', false)
            // Only a tag with a country names a language as Open Graph does.
            ->assertDontSee('og:locale')
            ->assertInertia(fn (Assert $page) => $page
                ->where('header.0.props.text', 'it-top')
                ->where('skip', ['words' => 'Vai al contenuto', 'lang' => null]));

        $response = $this->get('/en/about')->assertOk()
            ->assertSee('<html lang="en"', false)
            // The description of the site is in Italian.
            ->assertDontSee('Tavoli')
            ->assertInertia(fn (Assert $page) => $page
                ->where('header.0.props.text', 'en-top')
                // None of its own.
                ->where('footer.0.props.text', 'it-end')
                ->where('skip', ['words' => 'Skip to the content', 'lang' => null]));

        $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.+?)</script>~', (string) $response->getContent(), $match));
        $graph = collect(json_decode($match[1], true)['@graph'])->keyBy('@type');
        $this->assertSame('en', $graph['WebPage']['inLanguage']);
        // Not the Italian home page, which is above it in the path.
        $this->assertSame(['Home', 'About'], array_column($graph['BreadcrumbList']['itemListElement'], 'name'));

        $this->get('/en/about.md')->assertOk()->assertHeader('Content-Language', 'en');
        Site::current()->save(['languages' => (object) [...(array) Site::current()->languages, 'pt-BR' => (object) []]]);
        $this->page('/pt', 'pt-BR', ['published_at' => null])->update(['published_at' => now()]);
        $this->get('/pt')->assertOk()->assertSee('<meta property="og:locale" content="pt_BR">', false);
        Page::query()->where('path', '/pt')->sole()->forceDelete();
        Site::current()->save(['languages' => (object) array_diff_key((array) Site::current()->languages, ['pt-BR' => 0])]);
        $this->assertStringContainsString(
            "## Pages\n\n- [Casa](https://oak.example/index.md): Pagina\n- [Pagina](https://oak.example/chi-siamo.md): Pagina\n\n## Pages in English\n\n- [Home](https://oak.example/en.md): Pagina\n- [About](https://oak.example/en/about.md)\n",
            (string) $this->get('/llms.txt')->assertOk()->getContent(),
        );
    }

    public function test_each_version_names_all_the_others_and_itself_to_search_engines(): void
    {
        $first = $this->page('/chi-siamo');
        $this->page('/en/about', 'en', ['translation_group' => (string) $first->id]);
        $german = $this->page('/de/uns', 'de', ['translation_group' => (string) $first->id, 'published_at' => null]);
        $this->page('/altro');
        $two = ['it' => '/chi-siamo', 'en' => '/en/about', 'x-default' => '/chi-siamo'];

        $this->assertSame($two, $this->alternates('/chi-siamo'));
        $this->assertSame($two, $this->alternates('/en/about'));
        $this->assertSame([], $this->alternates('/altro'));

        $sitemap = (string) $this->get('/sitemap.xml')->assertOk()->getContent();
        $links = '<xhtml:link rel="alternate" hreflang="en" href="https://oak.example/en/about"/>';
        $this->assertSame(2, substr_count($sitemap, $links));
        $this->assertSame(2, substr_count($sitemap, 'hreflang="x-default" href="https://oak.example/chi-siamo"'));
        $this->assertStringContainsString('xmlns:xhtml="http://www.w3.org/1999/xhtml"', $sitemap);
        $this->assertNotFalse(simplexml_load_string($sitemap));

        // A draft joins when it is published, and one that engines may not list goes.
        $german->update(['published_at' => now()]);
        $first->update(['noindex' => true]);
        $this->assertSame([], $this->alternates('/chi-siamo'));
        $this->assertEqualsCanonicalizing(['en' => '/en/about', 'de' => '/de/uns', 'x-default' => '/en/about'], $this->alternates('/de/uns'));

        // Without a version in the language of the site the oldest one is for the others, whichever changed last.
        $german->touch();
        $this->travel(1)->hours();
        $german->update(['title' => 'Wir']);
        $this->assertSame('/en/about', app(Sitemap::class)->alternates['/de/uns']['x-default']);
        $this->assertEqualsCanonicalizing($this->alternates('/de/uns'), app(Sitemap::class)->alternates['/de/uns']);

        Site::current()->save(['discourage_search' => true]);
        $this->assertSame([], $this->alternates('/de/uns'));
    }

    public function test_a_page_of_a_module_names_its_versions_to_search_engines_as_the_module_says(): void
    {
        Exceptions::fake();
        $asked = [];
        $this->app->make(Modules::class)->translations('demo', function (Page $page, string $language, bool $isListed) use (&$asked): ?string {
            $asked[] = [$language, $isListed];

            return $language === 'en' && ! str_contains($page->path, 'alone') ? "/en$page->path" : null;
        });
        $this->app->make(Modules::class)->translations('broken', fn (Page $page, string $language): ?string => $language === 'de' ? throw new RuntimeException('No German.') : null);
        Route::middleware('web')->get('/chairs/{name}', fn (Request $request, string $name) => app(PublicPage::class)->show($request, new Page(['path' => "/chairs/$name", 'title' => $name, 'noindex' => $name === 'hidden'])));

        $this->assertSame(['it' => '/chairs/red', 'en' => '/en/chairs/red', 'x-default' => '/chairs/red'], $this->alternates('/chairs/red'));
        $this->assertContains(['en', true], $asked);
        // The languages of the others stay when one module fails, and the log says so once.
        Exceptions::assertReportedCount(1);
        $this->assertSame([], $this->alternates('/chairs/alone'));

        $asked = [];
        $this->assertSame([], $this->alternates('/chairs/hidden'));
        $this->assertNotContains(['en', true], $asked);
        Site::current()->save(['discourage_search' => true]);
        $this->assertSame([], $this->alternates('/chairs/red'));
    }

    public function test_the_browser_gets_what_it_needs_to_offer_another_language_whoever_asks(): void
    {
        $about = $this->page('/chi-siamo', null, ['noindex' => true]);
        $this->page('/en/about', 'en', ['translation_group' => (string) $about->id]);
        $german = $this->page('/de/uns', 'de', ['translation_group' => (string) $about->id, 'published_at' => null]);
        $this->page('/altro');
        $hint = fn (string $path, string $language = 'it'): ?array => $this->get($path, ['Accept-Language' => $language])->assertOk()->inertiaProps('alsoIn');
        $english = ['language' => 'en', 'name' => 'English', 'href' => '/en/about'];

        $this->assertSame(['words' => ['text' => 'Questa pagina è anche in :language', 'close' => 'Chiudi'], 'lang' => null, 'language' => 'it', 'versions' => [$english]], $hint('/chi-siamo'));
        // The caches keep one answer for everybody.
        $tag = fn (string $language): ?string => $this->get('/chi-siamo', ['Accept-Language' => $language])->headers->get('ETag');
        $this->assertSame($tag('it'), $tag('en'));
        $this->assertNull($hint('/altro', 'en'));

        // Narvi has no German words, and says that these are in English.
        $german->update(['published_at' => now()]);
        $this->assertSame(['en', 'de', 'This page is also in :language'], [$hint('/de/uns')['lang'], $hint('/de/uns')['language'], $hint('/de/uns')['words']['text']]);
        $this->assertEqualsCanonicalizing(['/chi-siamo', '/en/about'], array_column($hint('/de/uns')['versions'], 'href'));

        // Nothing is around the blocks of a blank page.
        $about->update(['layout' => 'blank']);
        $this->assertNull($hint('/chi-siamo'));
    }

    public function test_an_address_without_a_page_answers_in_the_language_of_the_pages_near_it(): void
    {
        $home = $this->page('/');
        $this->page('/en', 'en', ['translation_group' => (string) $home->id]);
        $this->page('/en/shop/chairs', 'en');
        $this->page('/en/shop/stuehle', 'de');
        $this->page('/en/shop/stuehle/rot', 'de');
        $this->page('/draft/page', 'en', ['published_at' => null]);
        $site = Site::current();

        $this->assertSame('en', $site->languageOf('/en'));
        $this->assertSame('en', $site->languageOf('/en/nothing/here'));
        $this->assertSame('de', $site->languageOf('/en/shop/stuehle/blau'));
        // Two of three.
        $this->assertSame('de', $site->languageOf('/en/shop/x'));
        $this->assertSame('it', $site->languageOf('/english'));
        $this->assertSame('it', $site->languageOf('/draft/other'));
        $this->assertSame('it', $site->languageOf("/\xff\0'%_/x"));

        $this->get('/en/nothing')->assertNotFound()->assertSee('<html lang="en"', false)->assertInertia(fn (Assert $page) => $page
            ->where('words.title', 'Page not found')
            ->where('header.0.props.text', 'en-top')
            ->where('home', '/en'));
        $this->get('/niente')->assertNotFound()->assertInertia(fn (Assert $page) => $page->where('words.title', 'Pagina non trovata')->where('home', '/'));

        // What search engines may list does not decide where a visitor goes.
        $home->update(['noindex' => true]);
        Site::current()->save(['discourage_search' => true]);
        $this->get('/en/nothing')->assertNotFound()->assertInertia(fn (Assert $page) => $page->where('home', '/en'));
        $this->assertSame('/', Site::home('de'));

        // What a module shows at an address without a page of the site, and what one says itself.
        $public = $this->app->make(PublicPage::class);
        $language = function (array $page) use ($public): string {
            preg_match('/<html lang="([^"]+)"/', (string) $public->show(request(), new Page(['title' => 'A chair', ...$page]))->getContent(), $match);

            return $match[1];
        };
        $this->assertSame('en', $language(['path' => '/en/products/chair']));
        $this->assertSame('de', $language(['path' => '/en/products/chair', 'language' => 'de']));
        $this->assertSame('it', $language(['path' => '/en/products/chair', 'language' => 'it']));
    }

    public function test_a_person_starts_a_translation_as_a_draft_and_the_first_page_does_not_change(): void
    {
        $this->actingAs(User::factory()->create());
        $page = $this->page('/chi-siamo');
        Page::query()->update(['appearance' => 'dark']);
        $page->refresh();

        $this->post(route('admin.pages.translate', $page), ['language' => 'en'])->assertSessionHasNoErrors();
        $copy = Page::query()->latest('id')->first();
        $this->assertInstanceOf(Page::class, $copy);
        $this->assertSame(['/en/chi-siamo', 'en', null, $page->group()], [$copy->path, $copy->language, $copy->published_at, $copy->group()]);
        $this->assertEquals($page->blocks, $copy->blocks);
        $this->assertSame('dark', $copy->appearance);
        $this->assertSame(1, $page->refresh()->revision);

        // One for each language, and only those of the site.
        $this->post(route('admin.pages.translate', $page), ['language' => 'en'])->assertSessionHasErrors('language');
        $this->post(route('admin.pages.translate', $page), ['language' => 'fr'])->assertSessionHasErrors('language');
        // The usual path commands: when another page has it, nothing is made and the person hears why.
        $other = $this->page('/altro');
        $this->page('/en/altro', 'en');
        $this->post(route('admin.pages.translate', $other), ['language' => 'en'])->assertSessionHasErrors('language');
        $this->assertSame(4, Page::query()->count());
        // From the translation to a third language: the same group.
        $this->post(route('admin.pages.translate', $copy), ['language' => 'de'])->assertSessionHasNoErrors();
        $this->assertSame('/de/chi-siamo', Page::query()->where('language', 'de')->sole()->path);

        $this->get(route('admin.pages.index', ['search' => 'de/chi-siamo']))->assertInertia(fn (Assert $inertia) => $inertia
            ->has('pages.data', 1)
            ->where('pages.data.0.path', '/chi-siamo')
            ->where('pages.data.0.language', 'it')
            ->has('pages.data.0.versions', 2)
            ->where('pages.data.0.versions.0', fn ($version): bool => [$version['path'], $version['language'], $version['published']] === ['/de/chi-siamo', 'de', false])
            ->where('pages.data.0.versions.1.id', $copy->id));
        $this->get(route('admin.pages.edit', $copy))->assertInertia(fn (Assert $inertia) => $inertia
            ->where('page.language', 'en')
            ->has('page.versions', 2)
            ->where('site.languages', ['it', 'de', 'en'])
            ->where('frame.header.0.props.text', 'en-top'));
    }

    public function test_a_person_changes_the_language_and_the_group_of_a_page(): void
    {
        $this->actingAs(User::factory()->create());
        $first = $this->page('/chi-siamo');
        $page = $this->page('/about', null, ['published_at' => null]);
        $save = fn (array $values) => $this->putJson(route('admin.pages.update', $page), [
            'title' => 'About', 'path' => '/about', 'blocks' => $page->blocks, 'revision' => $page->refresh()->revision, ...$values,
        ]);

        $save(['translation_of' => '/chi-siamo'])->assertJsonValidationErrorFor('language');
        $save(['language' => 'en', 'translation_of' => '/nothing'])->assertJsonValidationErrorFor('translation_of');
        $save(['language' => 'en', 'translation_of' => '/about'])->assertJsonValidationErrorFor('translation_of');
        $save(['language' => 'en', 'translation_of' => '/chi-siamo'])->assertRedirect();
        $this->assertSame(['en', $first->group()], [$page->refresh()->language, $page->group()]);

        // A save that says nothing of it changes nothing of it.
        $save([])->assertRedirect();
        $this->assertSame(['en', $first->group()], [$page->refresh()->language, $page->group()]);

        // The first page leaves too: its id must not bring the others back.
        $this->putJson(route('admin.pages.update', $first), ['title' => 'Chi', 'path' => '/chi-siamo', 'blocks' => $first->blocks, 'revision' => 1, 'language' => 'it', 'translation_of' => ''])->assertRedirect();
        $this->assertNotSame($page->group(), $first->refresh()->group());
        $this->assertNull($first->language);

        $save(['language' => 'it', 'translation_of' => null])->assertRedirect();
        $this->assertNull($page->refresh()->language);
    }

    public function test_an_agent_translates_a_page(): void
    {
        $page = $this->page('/chi-siamo');
        $arguments = ['path' => '/en/about', 'title' => 'About', 'blocks' => $page->blocks, 'language' => 'en', 'translation_of' => '/chi-siamo'];

        NarviServer::tool(GetSite::class)->assertOk()->assertStructuredContent(fn ($json) => $json->where('language', 'it')->has('languages.en.header', 1)->etc());
        NarviServer::tool(SavePage::class, [...$arguments, 'language' => 'fr'])->assertHasErrors(['The languages of the site are']);
        NarviServer::tool(SavePage::class, [...$arguments, 'language' => 'it'])->assertHasErrors(['already has a version in this language']);
        NarviServer::tool(SavePage::class, $arguments)->assertOk()->assertStructuredContent(fn ($json) => $json->where('page.language', 'en')->where('page.status', 'draft')->etc());
        $copy = Page::query()->where('path', '/en/about')->sole();

        NarviServer::tool(GetPage::class, ['path' => '/chi-siamo'])->assertStructuredContent(fn ($json) => $json
            ->where('language', 'it')
            ->where('versions', [['id' => $copy->id, 'title' => 'About', 'path' => '/en/about', 'language' => 'en', 'published' => false]])
            ->etc());
        NarviServer::tool(ListPages::class)->assertStructuredContent(fn ($json) => $json
            ->where('pages.1.language', 'en')
            ->where('pages.1.versions.0.path', '/chi-siamo')
            ->etc());

        // The change of a public page waits for a person, who reads which pages it is tied to.
        NarviServer::tool(SavePage::class, ['id' => $page->id, 'revision' => 1, 'path' => '/chi-siamo', 'title' => 'Pagina', 'blocks' => $page->blocks, 'translation_of' => null, 'propose' => true])->assertOk();
        $proposal = Proposal::query()->sole();
        $this->assertSame([['name' => 'versions in other languages', 'from' => '/en/about', 'to' => null]], $proposal->changes($page)['fields']);
        $this->actingAs(User::factory()->create())->post(route('admin.pages.proposal.accept', [$page, $proposal]))->assertSessionHasNoErrors();
        $this->assertNotSame($page->refresh()->group(), $copy->group());
    }

    public function test_an_agent_reads_the_usual_path_of_a_language_and_the_page_stays_where_it_asked(): void
    {
        $page = $this->page('/chi-siamo');
        $new = fn (string $path, array $values = []) => NarviServer::tool(SavePage::class, ['path' => $path, 'title' => 'About', 'blocks' => $page->blocks, 'language' => 'en', ...$values]);
        $says = fn (string $path) => fn (string $message): bool => str_contains($message, "\"$path\" for this page");

        foreach ([true, false] as $dryRun) {
            $new('/about', ['translation_of' => '/chi-siamo', 'dry_run' => $dryRun])->assertOk()->assertStructuredContentPaths([
                'page.path' => '/about', 'warnings.0.file' => 'arguments', 'warnings.0.path' => '/path', 'warnings.0.rule' => 'path', 'warnings.0.found' => '/about',
                'warnings.0.message' => $says('/en/about'),
            ]);
        }

        $about = Page::query()->where('path', '/about')->sole();
        $change = fn (array $values) => $new('/about', ['id' => $about->id, 'revision' => $about->refresh()->revision, ...$values]);
        // What was there already is left alone, and a tie counts as a new translation.
        $change(['title' => 'About us'])->assertOk()->assertStructuredContentPath('warnings', []);
        $change(['translation_of' => null])->assertOk();
        $change(['translation_of' => '/chi-siamo'])->assertOk()->assertStructuredContentPath('warnings.0.message', $says('/en/about'));
        $change(['path' => '/en/about'])->assertOk()->assertStructuredContentPath('warnings', []);
        // The page itself does not take the place it leaves, and another one does.
        $change(['dry_run' => true])->assertOk()->assertStructuredContentPath('warnings.0.message', $says('/en/about'));
        $new('/it/about')->assertOk()->assertStructuredContentPath('warnings.0.message', $says('/en/about'));

        $new('/')->assertOk()->assertStructuredContentPath('warnings.0.message', $says('/en'));
        $new('/en')->assertOk()->assertStructuredContentPath('warnings', []);
        $new('/english')->assertOk()->assertStructuredContentPath('warnings.0.message', $says('/en/english'));
        $new('/altro', ['language' => 'it'])->assertOk()->assertStructuredContentPath('warnings', []);
        // Also with blocks that are not finished, which have no warnings of their own yet.
        $new('/draft', ['blocks' => [self::block('x', 'core/image')]])->assertOk()->assertStructuredContentPaths(['publishable' => false, 'warnings.0.message' => $says('/en/draft')]);

        // Outside its tag a page speaks its language all the same, and so do the addresses under it.
        Page::query()->where('path', '/english')->sole()->update(['published_at' => now()]);
        $this->get('/english')->assertOk()->assertSee('<html lang="en"', false)->assertInertia(fn (Assert $inertia) => $inertia->where('header.0.props.text', 'en-top'));
        $this->assertSame(['en', 'it'], [Site::current()->languageOf('/english/x'), Site::current()->languageOf('/en/x')]);
    }

    public function test_a_person_publishes_also_what_is_in_another_language(): void
    {
        $page = $this->page('/chi-siamo');
        $english = $this->page('/en/about', 'en');
        Site::current()->save(['person_publishes' => true]);
        $tie = ['id' => $english->id, 'revision' => 1, 'path' => '/en/about', 'title' => 'About', 'blocks' => $english->blocks, 'translation_of' => '/chi-siamo'];

        NarviServer::tool(SavePage::class, ['path' => '/de/uns', 'title' => 'Uns', 'blocks' => $page->blocks, 'language' => 'de', 'translation_of' => '/chi-siamo'])->assertOk();
        NarviServer::tool(SavePage::class, $tie)->assertHasErrors(['person']);
        NarviServer::tool(SaveSite::class, ['revision' => 2, 'languages' => (object) ['en' => (object) ['header' => null]]])->assertHasErrors(['person']);
        $this->assertSame([], $this->alternates('/en/about'));
        $this->assertCount(1, Site::current()->in('en')->header);
        $this->assertSame(2, Site::current()->revision);

        NarviServer::tool(SavePage::class, [...$tie, 'propose' => true])->assertOk();
        $this->assertSame([], $this->alternates('/en/about'));
    }

    public function test_history_trash_and_redirects_keep_a_group_right(): void
    {
        $this->actingAs(User::factory()->create());
        $page = $this->page('/chi-siamo');
        $english = $this->page('/en/about', 'en', ['translation_group' => (string) $page->id]);

        // A moved translation keeps its own redirect.
        $english->fill(['path' => '/en/us'])->save(['keep_redirect' => true]);
        $this->get('/en/about')->assertRedirect('/en/us');
        NarviServer::tool(ListRedirects::class)->assertStructuredContent(fn ($json) => $json->where('redirects.0.page.language', 'en')->etc());
        $this->assertSame('/en/us', $this->alternates('/chi-siamo')['en']);

        // The trash holds no place in the group, and the way back is refused while another page has it.
        $english->delete();
        $this->assertSame([], $this->alternates('/chi-siamo'));
        $other = $this->page('/en/team', 'en', ['translation_group' => (string) $page->id]);
        NarviServer::tool(RestoreDeletedPage::class, ['id' => $english->id, 'revision' => 3])->assertHasErrors(['already has a version in this language']);
        $this->post(route('admin.pages.recover', $english->id), ['revision' => 3])->assertSessionHasErrors('language');
        $other->delete();
        $this->post(route('admin.pages.recover', $english->id), ['revision' => 3])->assertSessionHasNoErrors();

        // An old state brings back the language and the group, with the same check.
        $english->refresh()->tie(null);
        $english->fill(['language' => null])->save();
        $this->assertSame(['language, translation group changed', null], [DB::table('revisions')->where('page_id', $english->id)->where('revision', 4)->value('summary'), $english->language]);
        $this->post(route('admin.pages.restore', [$english, 4]), ['revision' => 5])->assertSessionHasNoErrors();
        $this->assertSame(['en', $page->group()], [$english->refresh()->language, $english->group()]);

        // A state from before there were languages says nothing of them.
        DB::table('revisions')->where('page_id', $english->id)->where('revision', 1)->update(['content' => DB::raw("(content::jsonb - 'language' - 'translation_group')::json")]);
        $this->post(route('admin.pages.restore', [$english, 1]), ['revision' => 6])->assertSessionHasNoErrors();
        $this->assertSame(['en', $page->group(), '/en/about'], [$english->refresh()->language, $english->group(), $english->path]);

        // Two writers at once: the database has the last word.
        $this->expectException(ValidationException::class);
        $this->page('/en/more', 'en', ['translation_group' => (string) $page->id]);
    }

    public function test_the_settings_keep_the_languages_that_pages_use(): void
    {
        $page = $this->page('/en/about', 'en');
        $revision = fn (): int => Site::current()->revision;
        $save = fn (array $values) => NarviServer::tool(SaveSite::class, ['revision' => $revision(), ...$values]);

        $save(['languages' => (object) ['en' => null]])->assertHasErrors(['The site must keep the language \\"en\\": 1 page of the site is in it.']);
        $save(['language' => 'en'])->assertHasErrors(['is the language of the site, or is there twice']);
        $save(['languages' => (object) ['EN' => (object) []]])->assertHasErrors(['must be one of these language tags']);
        $save(['languages' => (object) ['english language' => (object) []]])->assertHasErrors(['must be one of these language tags']);
        $save(['languages' => (object) ['fr' => (object) ['theme' => 1]]])->assertHasErrors(['holds only']);
        $save(['languages' => ['fr']])->assertHasErrors(['must be an object']);
        $save(['languages' => null])->assertHasErrors(['must be an object']);
        $save(['languages' => (object) ['fr' => (object) ['footer' => [self::block('x', 'core/nothing')]]]])->assertHasErrors(['/fr/footer/0/type']);

        // Only what is sent changes.
        $save(['languages' => (object) ['fr' => (object) ['footer' => [self::block('fr-end')]], 'de' => null]])->assertOk();
        $this->assertSame(['it', 'en', 'fr'], Site::current()->allLanguages());
        $this->assertSame(['header', 'footer', 'header in en', 'footer in fr'], array_keys(Site::current()->lists()));
        $this->page('/fr', 'fr');
        $save(['languages' => (object) ['en' => (object) ['header' => null]]])->assertOk();
        $this->get('/en/about')->assertInertia(fn (Assert $inertia) => $inertia->where('header.0.props.text', 'it-top'));

        // An old state brings the header back, and keeps the language that came since.
        NarviServer::tool(RestoreSiteRevision::class, ['restore' => 1, 'revision' => $revision()])->assertOk();
        $this->assertEqualsCanonicalizing(['it', 'de', 'en', 'fr'], Site::current()->allLanguages());
        $this->get('/en/about')->assertInertia(fn (Assert $inertia) => $inertia->where('header.0.props.text', 'en-top'));
        $this->assertSame(1, $page->refresh()->revision);
    }

    public function test_what_was_there_before_the_language_of_the_site_changed_comes_back(): void
    {
        $page = $this->page('/en/about', 'en');
        $page->delete();
        $save = fn (array $values) => NarviServer::tool(SaveSite::class, ['revision' => Site::current()->revision, ...$values]);
        $save(['language' => 'en', 'languages' => (object) ['en' => null, 'it' => (object) []]])->assertOk();

        // The page is in the language of the site now.
        NarviServer::tool(RestoreDeletedPage::class, ['id' => $page->id, 'revision' => 2])->assertOk();
        $this->assertNull($page->refresh()->language);
        $page->delete();

        NarviServer::tool(RestoreSiteRevision::class, ['restore' => 1, 'revision' => 2])->assertOk();
        $this->assertEqualsCanonicalizing(['it', 'de', 'en'], Site::current()->allLanguages());
        $this->assertSame('it', Site::current()->language);
    }

    public function test_the_panel_edits_the_languages_and_the_header_of_each(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson(route('admin.site.update'), ['name' => 'Oak', 'language' => 'it', 'languages' => null, 'revision' => 1])->assertJsonValidationErrorFor('languages');

        $this->get(route('admin.site.edit'))->assertInertia(fn (Assert $page) => $page->where('site.languages', ['de' => ['header' => false, 'footer' => false], 'en' => ['header' => true, 'footer' => false]]));
        $this->putJson(route('admin.site.update'), ['name' => 'Oak', 'language' => 'it', 'languages' => ['it' => (object) []], 'revision' => 1])->assertJsonValidationErrorFor('languages/it');
        $this->putJson(route('admin.site.update'), ['name' => 'Oak', 'language' => 'it', 'languages' => ['de' => null, 'en' => (object) [], 'fr' => (object) []], 'revision' => 1])->assertRedirect();
        $this->assertSame(['it', 'en', 'fr'], Site::current()->allLanguages());

        $french = route('admin.site.part.edit', ['part' => 'footer', 'language' => 'fr']);
        // What its pages show now, to start from.
        $this->get($french)->assertInertia(fn (Assert $page) => $page->where('part.language', 'fr')->where('part.blocks.0.props.text', 'it-end'));
        $this->putJson(route('admin.site.part.update', ['part' => 'footer', 'language' => 'fr']), ['footer' => [self::block('fr-end')], 'revision' => 2])->assertRedirect($french);
        $this->assertSame(['fr-end', 'it-end'], [Site::current()->in('fr')->footer[0]->id, Site::current()->footer[0]->id]);
        $this->assertCount(1, Site::current()->in('en')->header);
        $this->get(route('admin.site.part.edit', ['part' => 'footer', 'language' => 'es']))->assertNotFound();
    }

    public function test_the_starter_site_comes_in_another_language_tied_to_the_pages_there_are(): void
    {
        Artisan::call('narvi:starter', ['--json' => true]);
        $this->assertSame(1, Artisan::call('narvi:starter', ['--language' => 'fr']));
        // That of the site is not another one: its pages count.
        $this->assertSame(1, Artisan::call('narvi:starter', ['--language' => 'it']));
        $this->assertStringContainsString('already has pages', Artisan::output());
        $this->assertSame(0, Artisan::call('narvi:starter', ['--language' => 'en', '--json' => true]));

        $this->assertSame(['footer', '/en', '/en/about', '/en/contact'], json_decode(Artisan::output())->created);
        $this->assertSame(['/en', '/en/about', '/en/contact'], Page::query()->where('language', 'en')->orderBy('path')->pluck('path')->all());
        $this->assertSame(Page::query()->where('path', '/')->sole()->group(), Page::query()->where('path', '/en')->sole()->group());
        $footer = (string) json_encode(Site::current()->in('en')->footer, JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('"/en/about"', $footer);
        $this->assertStringNotContainsString('"/about"', $footer);
    }

    public function test_a_site_with_one_language_asks_the_database_nothing_more_for_it(): void
    {
        Site::current()->save(['languages' => (object) []]);
        $this->page('/chi-siamo');

        DB::enableQueryLog();
        $this->get('/chi-siamo')->assertOk()->assertDontSee('hreflang');
        $this->get('/niente')->assertNotFound();
        $this->assertStringNotContainsString('jsonb_array_elements_text', $sql = (string) json_encode(DB::getQueryLog()));
        $this->assertStringNotContainsString('coalesce(translation_group', $sql);
        $this->assertStringNotContainsString('xhtml', (string) $this->get('/sitemap.xml')->getContent());
        $this->assertDatabaseCount(Redirect::class, 0);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function page(string $path, ?string $language = null, array $values = []): Page
    {
        return Page::factory()->create(['path' => $path, 'language' => $language, 'title' => 'Pagina', 'description' => 'Pagina', ...$values]);
    }

    /**
     * @return array<string, string>
     */
    private function alternates(string $path): array
    {
        preg_match_all('~<link rel="alternate" hreflang="([^"]+)" href="https://oak\.example([^"]+)">~', (string) $this->get($path)->assertOk()->getContent(), $links);

        return array_combine($links[1], $links[2]);
    }

    private static function block(string $id, string $type = 'core/text'): object
    {
        return (object) ['id' => $id, 'type' => $type, 'version' => 1, 'props' => (object) ['text' => $id], 'children' => []];
    }
}
