<?php

namespace Tests\Feature\Pages;

use App\Languages;
use App\Models\Page;
use App\Models\User;
use App\PublicPage;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Modules\Modules;
use Tests\TestCase;

/**
 * The block core/language-switch, and the source "core/languages" behind it.
 */
class LanguageSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Site::current()->save([
            'name' => 'Oak',
            'language' => 'it',
            'header' => [self::block()],
            'languages' => (object) ['de' => (object) [], 'en' => (object) []],
        ]);
    }

    public function test_each_language_leads_to_the_same_page_or_to_its_home_page_or_is_left_out(): void
    {
        $home = self::page('/');
        $about = self::page('/chi-siamo');
        $english = self::page('/en/about', 'en', $about);
        $german = self::page('/de/uns', 'de', $about, ['published_at' => null]);

        // The German version is a draft, and there is no German home page.
        $this->assertSame(['it' => '/chi-siamo', 'en' => '/en/about'], $this->shown('/chi-siamo'));
        $this->assertSame(['it' => '/chi-siamo', 'en' => '/en/about'], $this->shown('/en/about'));
        // Without a home page in either there is nothing to choose, and no empty header.
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->has('header', 0));

        $draft = self::page('/de', 'de', $home, ['published_at' => null]);
        self::page('/en', 'en', $home);
        $this->assertSame(['it' => '/chi-siamo', 'en' => '/en/about'], $this->shown('/chi-siamo'));
        $draft->update(['published_at' => now()]);
        $this->assertEqualsCanonicalizing(['it' => '/chi-siamo', 'de' => '/de', 'en' => '/en/about'], $this->shown('/chi-siamo'));
        $german->update(['published_at' => now()]);
        $this->assertSame('/de/uns', $this->shown('/chi-siamo')['de']);
        // Once it is in the trash nobody is sent there.
        $english->delete();
        $this->assertSame('/en', $this->shown('/chi-siamo')['en']);

        // What search engines may list does not decide where a visitor goes.
        $german->update(['noindex' => true]);
        $this->assertSame('/de/uns', $this->shown('/chi-siamo')['de']);

        // The language of the site is one of the others here.
        $this->assertSame('/', $this->shown('/en')['it']);
        $this->get('/en/nothing')->assertNotFound()->assertInertia(fn (Assert $page) => $page
            ->where('header.0.data.languages', fn ($languages): bool => $languages->pluck('href', 'language')->sortKeys()->all() === ['de' => '/de', 'en' => '/en', 'it' => '/']
                && $languages->where('current', true)->pluck('language')->all() === ['en']));
    }

    public function test_a_page_that_the_panel_translates_and_one_without_a_translation_from_the_header_of_each_language(): void
    {
        $site = Site::current();
        $site->save(['languages' => (object) ['en' => (object) ['header' => [self::block('core/section', [self::block()])]]]]);
        $this->actingAs(User::factory()->create());
        $publish = fn (Page $page) => $this->put(route('admin.pages.publish', $page), ['revision' => $page->revision])->assertRedirect()->assertSessionHasNoErrors();
        $translate = function (Page $page): Page {
            $this->post(route('admin.pages.translate', $page), ['language' => 'en'])->assertSessionHasNoErrors();

            return Page::query()->latest('id')->firstOrFail();
        };

        $home = self::page('/');
        $about = self::page('/chi-siamo');
        self::page('/lavora-con-noi');
        $english = $translate($about);
        $this->assertSame('/en/chi-siamo', $english->path);

        // Nobody can choose a draft, and there is no English home page to lead to.
        $this->get('/chi-siamo')->assertOk()->assertInertia(fn (Assert $page) => $page->has('header', 0));

        $publish($english);
        $this->assertSame(['it' => '/chi-siamo', 'en' => '/en/chi-siamo'], $this->shown('/chi-siamo'));
        // The header of the English pages holds its own.
        $this->assertSame(['it' => '/chi-siamo', 'en' => '/en/chi-siamo'], $this->shown('/en/chi-siamo', 'header.0.children.0'));
        $this->get('/lavora-con-noi')->assertOk()->assertInertia(fn (Assert $page) => $page->has('header', 0));

        $publish($start = $translate($home));
        $this->assertSame('/en', $start->path);
        $this->assertSame(['it' => '/lavora-con-noi', 'en' => '/en'], $this->shown('/lavora-con-noi'));
        $this->assertSame(['it' => '/', 'en' => '/en'], $this->shown('/en', 'header.0.children.0'));

        // The path under the tag is only proposed: at another one the page is found all the same.
        $english->refresh()->update(['path' => '/about']);
        $this->assertSame('/about', $this->shown('/chi-siamo')['en']);
        $this->assertSame('/chi-siamo', $this->shown('/about', 'header.0.children.0')['it']);
    }

    public function test_the_words_are_in_the_language_of_the_page_and_the_names_in_their_own(): void
    {
        $home = self::page('/');
        self::page('/en', 'en', $home);
        self::page('/de', 'de', $home);
        $data = fn (string $path): array => $this->get($path)->assertOk()->inertiaProps('header.0.data');

        ['label' => $label, 'labelLanguage' => $language, 'languages' => $languages] = $data('/');
        $this->assertSame(['Lingue', 'it'], [$label, $language]);
        $this->assertEqualsCanonicalizing(['Italiano', 'English', 'Deutsch'], array_column($languages, 'name'));
        // Narvi has no German words, and says that these are in English.
        $this->assertSame(['Languages', 'en'], array_values(array_diff_key($data('/de'), ['languages' => 0])));

        $this->assertSame(array_keys(Languages::names()), array_keys(json_decode((string) file_get_contents(base_path('schemas/language-own-names.json')), true)));
        $this->assertSame('x-old', Languages::ownName('x-old'));
    }

    public function test_a_page_of_a_module_leads_where_the_module_says(): void
    {
        self::page('/en', 'en', self::page('/'));
        $this->app->make(Modules::class)->translations('demo', fn (Page $page, string $language): ?string => $language === 'de' ? "/de$page->path" : null);
        $chair = new Page(['path' => '/sedie/rossa', 'title' => 'Sedia', 'language' => null]);

        preg_match('~"languages":(\[.+?\])~', html_entity_decode((string) $this->app->make(PublicPage::class)->show(request(), $chair)->getContent()), $match);
        $this->assertEqualsCanonicalizing(['it' => '/sedie/rossa', 'de' => '/de/sedie/rossa', 'en' => '/en'], array_column(json_decode($match[1], true), 'href', 'language'));

        // A page of the site has its versions, and no module speaks for it.
        self::page('/sedie');
        $this->assertSame(['it' => '/sedie', 'en' => '/en'], $this->shown('/sedie'));
    }

    public function test_the_builder_asks_with_the_page_and_without_it(): void
    {
        self::page('/en', 'en', self::page('/'));
        $about = self::page('/chi-siamo');
        self::page('/en/about', 'en', $about);
        $this->actingAs(User::factory()->create());
        $ask = fn (array $sent): array => array_column($this->postJson('/admin/blocks/data', ['type' => 'core/language-switch', 'props' => (object) [], ...$sent])->assertOk()->json('data.languages'), 'href', 'language');

        $this->assertSame(['it' => '/chi-siamo', 'en' => '/en/about'], $ask(['language' => 'it', 'page' => $about->id]));
        // The header of the site is around every page, and one of them may have a version in German.
        $this->assertEqualsCanonicalizing(['it' => '/', 'de' => '/', 'en' => '/en'], $ask(['language' => 'en']));
        $this->get(route('admin.pages.edit', $about))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('frame.header.0.data.languages', fn ($languages): bool => $languages->pluck('href', 'language')->all() === ['it' => '/chi-siamo', 'en' => '/en/about']));
    }

    public function test_a_page_says_the_languages_in_its_markdown(): void
    {
        $page = self::page('/chi-siamo', null, null, ['blocks' => [self::block('core/section', [self::block()])]]);
        self::page('/en/about', 'en', $page);

        $this->assertStringEndsWith("- [Italiano](/chi-siamo)\n- [English](/en/about)\n", (string) $this->get('/chi-siamo.md')->assertOk()->getContent());
    }

    public function test_a_site_with_one_language_shows_none_and_asks_nothing_more(): void
    {
        Site::current()->save(['languages' => (object) []]);
        self::page('/chi-siamo');

        DB::enableQueryLog();
        $this->get('/chi-siamo')->assertOk()->assertInertia(fn (Assert $page) => $page->has('header', 0));
        $this->assertStringNotContainsString('coalesce(translation_group', (string) json_encode(DB::getQueryLog()));
    }

    public function test_the_starter_header_has_it_only_on_a_site_with_more_than_one_language(): void
    {
        foreach ([true, false] as $hasMore) {
            Page::query()->forceDelete();
            Site::current()->save(['header' => [], 'footer' => [], ...$hasMore ? [] : ['languages' => (object) []]]);
            $this->assertSame(0, Artisan::call('narvi:starter', ['--json' => true]), Artisan::output());
            $header = (string) json_encode(Site::current()->header, JSON_UNESCAPED_SLASHES);
            $this->assertSame($hasMore, str_contains($header, 'core/language-switch'));
            $this->assertSame(! $hasMore, str_contains($header, 'core/columns'));
        }
    }

    /**
     * @return array<string, string> the addresses in the header of a page, by language. That of the page itself is the marked one
     */
    private function shown(string $path, string $block = 'header.0'): array
    {
        $languages = $this->get($path)->assertOk()->inertiaProps("$block.data.languages");
        $this->assertSame([$path], array_column(array_filter($languages, fn (array $language): bool => $language['current']), 'href'));

        return array_column($languages, 'href', 'language');
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private static function page(string $path, ?string $language = null, ?Page $versionOf = null, array $values = []): Page
    {
        return Page::factory()->create(['path' => $path, 'language' => $language, 'translation_group' => $versionOf?->group(), 'title' => 'Pagina', ...$values]);
    }

    /**
     * @param  list<object>  $children
     */
    private static function block(string $type = 'core/language-switch', array $children = []): object
    {
        return (object) ['id' => str_replace('/', '-', $type), 'type' => $type, 'version' => 1, 'props' => (object) [], 'children' => $children];
    }
}
