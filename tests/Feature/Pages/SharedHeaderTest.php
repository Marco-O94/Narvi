<?php

namespace Tests\Feature\Pages;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\GetSite;
use App\Mcp\Tools\RestoreSiteRevision;
use App\Mcp\Tools\SaveSite;
use App\Models\Page;
use App\Models\User;
use App\Site;
use App\SiteFrame;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Modules\Modules;
use RuntimeException;
use Tests\InstallsBlocks;
use Tests\TestCase;

/**
 * One header and one footer for all the languages of the site: their texts translated, their links led to the pages in each language.
 */
class SharedHeaderTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Site::current()->save([
            'name' => 'Oak',
            'language' => 'it',
            'header' => [self::nav(['Home' => '/', 'Chi siamo' => '/chi-siamo?da=menu#squadra', 'Prezzi' => '/prezzi/', '24' => 'https://oak.example/24'])],
            'footer' => [self::block('core/text', ['text' => 'Scrivi a [noi](/contatti#modulo) o [altrove](https://example.com/contatti).'])],
            'languages' => (object) ['en' => (object) [], 'de' => (object) ['header' => [self::nav(['Start' => '/'])]]],
        ]);
    }

    public function test_a_language_without_its_own_shows_the_header_of_the_site_translated_with_links_to_its_pages(): void
    {
        $this->page('/en', 'en', $this->page('/'));
        $this->page('/en/about', 'en', $about = $this->page('/chi-siamo'));
        $this->page('/de/uns', 'de', $about);
        $prices = $this->page('/en/prices', 'en', $this->page('/prezzi'), ['published_at' => null]);
        $this->page('/en/contact', 'en', $this->page('/contatti'));
        $before = $this->links('/chi-siamo');
        Site::current()->save(['texts' => (object) ['en' => (object) ['Chi siamo' => 'About us', 'Menu' => 'Main', '24' => 'Day and night']]]);

        $this->assertSame(['Home' => '/en', 'About us' => '/en/about?da=menu#squadra', 'Prezzi' => '/prezzi/', 'Day and night' => 'https://oak.example/24'], $this->links('/en/about'));
        $this->get('/en/about')->assertInertia(fn (Assert $page) => $page
            ->where('header.0.props.label', 'Main')
            // A text that nobody translated keeps its words, and its links lead there too.
            ->where('footer.0.props.text', 'Scrivi a [noi](/en/contact#modulo) o [altrove](https://example.com/contatti).'));

        // The slash at the end opens the same page.
        $prices->update(['published_at' => now()]);
        $this->assertSame('/en/prices', $this->links('/en/about')['Prezzi']);

        // An address without a page has it too, and the language of the site and one with its own do not change.
        $this->get('/en/nothing')->assertNotFound()->assertInertia(fn (Assert $page) => $page->where('header.0.props.links.1.href', '/en/about?da=menu#squadra'));
        $this->assertSame($before, $this->links('/chi-siamo'));
        $this->assertSame(['Start' => '/'], $this->links('/de/uns'));
        // Its footer is still that of the site.
        $this->get('/de/uns')->assertInertia(fn (Assert $page) => $page->where('footer.0.props.text', fn (string $text): bool => str_contains($text, '(/contatti#modulo)')));
    }

    public function test_a_link_to_a_page_of_a_module_leads_where_the_module_says(): void
    {
        Exceptions::fake();
        $this->page('/en', 'en', $this->page('/'));
        $this->app->make(Modules::class)->translations('broken', fn (): ?string => throw new RuntimeException('No.'));
        $this->app->make(Modules::class)->translations('demo', fn (Page $page, string $language): ?string => $page->path === '/prezzi' ? "/$language/prices" : null);

        // A module that fails takes no page with it, and no answer of another.
        $this->assertSame('/en/prices', $this->links('/en')['Prezzi']);
        $this->assertSame('/chi-siamo?da=menu#squadra', $this->links('/en')['Chi siamo']);
        // The log says so once, not for each link and each visit.
        Exceptions::assertReportedCount(1);
    }

    public function test_the_texts_of_a_composite_and_the_defaults_of_a_block_are_translated_and_nothing_else(): void
    {
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/closing' => self::composite('site/closing', ['tree' => [
            ...self::tree('core/section', []),
            'children' => [self::tree('core/heading', ['text' => 'Aperti sempre', 'level' => 2]), self::tree('core/heading', ['text' => ['$bind' => 'text'], 'level' => 2])],
        ]])]));
        Site::current()->save(['header' => [], 'footer' => [
            self::pageBlock('site/closing'),
            self::block('core/box', ['anchor' => 'mappa'], [self::block('core/map', ['title' => 'mappa', 'address' => 'Via Roma 1', 'latitude' => 45.1, 'longitude' => 7.6])]),
        ]]);
        $this->page('/en', 'en');

        $texts = $this->untranslated();
        $this->assertSame(['Aperti sempre', 'Team', 'mappa', 'Via Roma 1', 'Show the map', 'Open in OpenStreetMap'], $texts);

        Site::current()->save(['texts' => (object) ['en' => (object) ['Aperti sempre' => 'Always open', 'mappa' => 'Map', 'Show the map' => 'See the map']]]);
        $this->get('/en')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('footer.0.children.0.props.text', 'Always open')
            // The same word, but a name for links.
            ->where('footer.1.props.anchor', 'mappa')
            ->where('footer.1.children.0.props.title', 'Map')
            ->where('footer.1.children.0.props.buttonLabel', 'See the map')
            ->missing('footer.1.children.0.props.linkLabel'));
    }

    public function test_a_footer_of_its_own_starts_from_all_that_visitors_read(): void
    {
        $this->assertSame([], $this->app->make(Installer::class)->install([
            'site/closing' => self::composite('site/closing', ['tree' => [
                ...self::tree('core/section', []),
                'children' => [self::tree('core/heading', ['text' => 'Aperti sempre', 'level' => 2]), self::tree('core/heading', ['text' => ['$bind' => 'text'], 'level' => 2])],
            ]]),
            'site/title' => self::composite('site/title'),
        ]));
        Site::current()->save(['footer' => [self::pageBlock('site/closing', ['text' => 'Chi siamo']), self::block('core/section', [], [self::block('site/title', ['text' => 'Chi siamo'])])]]);
        $this->page('/en', 'en');
        $this->actingAs(User::factory()->admin()->create());
        $address = route('admin.site.part.edit', ['part' => 'footer', 'language' => 'en']);
        $types = fn (): array => array_column($this->get($address)->assertOk()->inertiaProps('part.blocks'), 'type');

        Site::current()->save(['texts' => (object) ['en' => (object) ['Chi siamo' => 'About us']]]);
        $this->assertSame(['site/closing', 'core/section'], $types());

        // The props of the first cannot say this one, and the second needs no other blocks.
        Site::current()->save(['texts' => (object) ['en' => (object) ['Chi siamo' => 'About us', 'Aperti sempre' => 'Always open']]]);
        $this->assertSame(['core/section', 'core/section'], $types());
        $blocks = $this->app->make(SiteFrame::class)->start(Site::current()->in('en'), 'footer');
        $this->assertSame('site/title', $blocks[1]->children[0]->type);

        $shown = $this->get('/en')->inertiaProps('footer');
        $this->putJson(route('admin.site.part.update', ['part' => 'footer', 'language' => 'en']), ['revision' => Site::current()->revision, 'footer' => $blocks])->assertRedirect($address);
        $this->assertSame($shown, $this->get('/en')->inertiaProps('footer'));
        $this->assertSame('Always open', $shown[0]['children'][0]['props']['text']);
    }

    public function test_a_person_translates_the_texts(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $address = fn (string $language): string => route('admin.site.texts.edit', ['language' => $language]);
        $save = fn (array $texts, int $revision) => $this->putJson(route('admin.site.texts.update', ['language' => 'en']), ['texts' => ['en' => $texts], 'revision' => $revision]);

        $this->get($address('en'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/site-texts')
            ->where('main', 'it')
            ->where('texts', fn ($texts): bool => $texts->pluck('text')->all() === ['Menu', 'Home', 'Chi siamo', 'Prezzi', '24', 'Scrivi a [noi](/contatti#modulo) o [altrove](https://example.com/contatti).']
                && $texts->pluck('part')->unique()->values()->all() === ['header', 'footer'])
            ->where('texts.5.inline', true));
        // German has a header of its own.
        $this->get($address('de'))->assertInertia(fn (Assert $page) => $page->has('texts', 1)->where('texts.0.part', 'footer'));
        $this->get($address('it'))->assertNotFound();
        $this->get(route('admin.site.texts.edit'))->assertNotFound();

        $save(['Chi siamo' => 'About us', 'Home' => '', 'Prezzi' => ' '], 1)->assertRedirect($address('en'));
        $this->assertEquals((object) ['en' => (object) ['Chi siamo' => 'About us']], Site::current()->texts);
        $this->get(route('admin.site.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('texts', ['de' => ['all' => 1, 'translated' => 0], 'en' => ['all' => 6, 'translated' => 1]])
            ->where('history.data.0.summary', 'header and footer in other languages changed'));

        // Each text is checked as the block that shows it does.
        $save(['Chi siamo' => str_repeat('a', 61)], 2)->assertJsonValidationErrors(['texts/en/Chi siamo']);
        $save(['Scrivi a [noi](/contatti#modulo) o [altrove](https://example.com/contatti).' => '[us](javascript:alert(1))'], 2)->assertUnprocessable();
        $save(['Chi siamo' => 'About'], 1)->assertJsonValidationErrorFor('revision');

        // A header of its own starts from what its pages show, and then the translations of that of the site say nothing there.
        $this->page('/en/about', 'en', $this->page('/chi-siamo'));
        $start = $this->get(route('admin.site.part.edit', ['part' => 'header', 'language' => 'en']))->inertiaProps('part.blocks');
        $this->assertSame(['id' => 'core-nav', 'About us' => '/en/about?da=menu#squadra'], ['id' => $start[0]['id'], $start[0]['props']['links'][1]['label'] => $start[0]['props']['links'][1]['href']]);
        $this->assertSame('Chi siamo', Site::current()->header[0]->props->links[1]->label);

        // The restore opens where the change was.
        $this->post(route('admin.site.restore', 1), ['revision' => 2])->assertRedirect($address('en'));
        $this->assertEquals((object) [], Site::current()->texts);
    }

    public function test_an_agent_translates_the_texts(): void
    {
        $save = fn (array $values) => NarviServer::tool(SaveSite::class, ['revision' => Site::current()->revision, ...$values]);
        $save(['texts' => (object) ['en' => (object) ['Chi siamo' => 'About us', 'Home' => 'Start', '24' => 'Always']]])->assertOk();
        $this->assertSame(['Menu', 'Prezzi', 'Scrivi a [noi](/contatti#modulo) o [altrove](https://example.com/contatti).'], $this->untranslated());

        // Only what is sent changes.
        $save(['texts' => (object) ['en' => (object) ['Home' => null, 'Prezzi' => 'Prices']]])->assertOk();
        $this->assertEquals((object) ['en' => (object) ['Chi siamo' => 'About us', '24' => 'Always', 'Prezzi' => 'Prices']], Site::current()->texts);

        $save(['texts' => null])->assertHasErrors(['must be an object by language']);
        $save(['texts' => (object) ['en' => (object) ['Home' => 1]]])->assertHasErrors(['must be an object by language']);
        $save(['texts' => (object) ['en' => (object) ['Home' => "a\0"]]])->assertHasErrors(['NUL']);
        $save(['texts' => (object) ['fr' => (object) ['Home' => 'Accueil']]])->assertHasErrors(['is not one of the other languages']);
        $save(['texts' => (object) ['en' => (object) ['Prezzi' => str_repeat('a', 61)]]])->assertHasErrors(['/en/Prezzi']);
        // A language and its texts in one call, for the header of that call.
        $save(['header' => [self::nav(['Dove' => '/dove'])], 'languages' => (object) ['fr' => (object) []], 'texts' => (object) ['fr' => (object) ['Dove' => str_repeat('a', 61)]]])->assertHasErrors(['/fr/Dove']);
        $save(['header' => [self::nav(['Dove' => '/dove'])], 'languages' => (object) ['fr' => (object) []], 'texts' => (object) ['fr' => (object) ['Dove' => 'Où']]])->assertOk();

        // What translates nothing is said, before the save too, and is no reason to refuse.
        $save(['texts' => (object) ['en' => (object) ['dove' => 'Where', 'Dove' => 'Where', 'Chi siamo' => null]], 'dry_run' => true])
            ->assertOk()->assertStructuredContentPath('warnings', fn ($warnings): bool => collect($warnings)->pluck('path')->all() === ['/en/dove']);
        $save(['texts' => (object) ['en' => (object) ['Orari' => 'Hours']], 'header' => [self::nav(['Orari' => '/orari'])], 'dry_run' => true])
            ->assertOk()->assertStructuredContentPath('warnings', []);

        // Those of a language go away with it, and an old state brings back what it had, not taking what came since.
        $save(['languages' => (object) ['en' => null]])->assertOk();
        $this->assertSame(['fr'], array_keys((array) Site::current()->texts));
        NarviServer::tool(RestoreSiteRevision::class, ['restore' => 3, 'revision' => Site::current()->revision])->assertOk();
        $this->assertEquals((object) ['fr' => (object) ['Dove' => 'Où'], 'en' => (object) ['Chi siamo' => 'About us', '24' => 'Always', 'Prezzi' => 'Prices']], Site::current()->texts);
        $this->assertSame('Home', Site::current()->header[0]->props->links[0]->label);

        // Also in a call that translates for another one.
        $save(['languages' => (object) ['en' => null], 'texts' => (object) ['fr' => (object) ['Home' => 'Accueil']]])->assertOk();
        $this->assertEquals((object) ['fr' => (object) ['Dove' => 'Où', 'Home' => 'Accueil']], Site::current()->texts);
        $save(['languages' => (object) ['fr' => null], 'texts' => (object) ['fr' => (object) ['Home' => 'Accueil']]])->assertHasErrors(['is not one of the other languages']);
    }

    public function test_a_translation_that_no_longer_fits_does_not_stop_the_others(): void
    {
        Site::current()->save(['header' => [self::block('core/heading', ['text' => 'Chi siamo', 'level' => 2])], 'texts' => (object) ['en' => (object) ['Chi siamo' => str_repeat('a', 61)]]]);
        Site::current()->save(['header' => [self::nav(['Chi siamo' => '/chi-siamo'])]]);

        NarviServer::tool(SaveSite::class, ['revision' => 3, 'texts' => (object) ['en' => (object) ['Menu' => 'Main']]])->assertOk();
    }

    public function test_the_pages_in_the_language_of_the_site_ask_the_database_nothing_more(): void
    {
        $this->page('/chi-siamo');

        DB::enableQueryLog();
        $this->get('/chi-siamo')->assertOk();
        $this->assertStringNotContainsString('versions', (string) json_encode(DB::getQueryLog()));
    }

    /**
     * @return list<string> what an agent still finds to translate in English
     */
    private function untranslated(): array
    {
        $texts = [];
        NarviServer::tool(GetSite::class)->assertOk()->assertStructuredContentPath('untranslated.en', function ($found) use (&$texts): bool {
            $texts = [...$found];

            return true;
        });

        return $texts;
    }

    /**
     * @return array<string, string> the addresses in the header of a page, by label
     */
    private function links(string $path): array
    {
        return array_column($this->get($path)->assertOk()->inertiaProps('header.0.props.links'), 'href', 'label');
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function page(string $path, ?string $language = null, ?Page $versionOf = null, array $values = []): Page
    {
        return Page::factory()->create(['path' => $path, 'language' => $language, 'translation_group' => $versionOf?->group(), ...$values]);
    }

    /**
     * @param  array<string|int, string>  $links  the addresses by label
     */
    private static function nav(array $links): object
    {
        return self::block('core/nav', ['label' => 'Menu', 'links' => array_map(fn (string|int $label, string $href): object => (object) ['label' => (string) $label, 'href' => $href], array_keys($links), $links)]);
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  list<object>  $children
     */
    private static function block(string $type, array $props = [], array $children = []): object
    {
        return (object) ['id' => str_replace('/', '-', $type), 'type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => $children];
    }
}
