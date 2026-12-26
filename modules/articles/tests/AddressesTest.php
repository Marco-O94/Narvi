<?php

namespace Narvi\Articles\Tests;

use App\Mcp\Servers\NarviServer;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Setting;
use App\Models\User;
use App\Rules\PagePath;
use App\Site;
use App\Sitemap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Process;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Articles\Addresses;
use Narvi\Articles\Article;
use Narvi\Articles\Category;
use Narvi\Articles\ListCategories;
use Narvi\Seo\Audit;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class AddressesTest extends TestCase
{
    use RefreshDatabase;

    private Category $garden;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://example.com']);
        Site::current()->save(['name' => 'Roses', 'language' => 'it', 'languages' => (object) ['en' => (object) [], 'pt-BR' => (object) []]]);

        if ($this->name() !== 'test_without_the_module_nothing_answers') {
            $this->loadModule('articles');
            $this->garden = Category::query()->create(['name' => 'Garden', 'slug' => 'garden']);

            foreach (['/rose' => null, '/en/roses' => 'en', '/pt-br/rosas' => 'pt-BR'] as $path => $language) {
                Article::write(self::page($path, ['language' => $language]), ['categories' => [$this->garden->id]], 0);
            }
        }
    }

    public function test_untouched_the_addresses_are_those_of_the_release_before(): void
    {
        foreach (['', '/en', '/pt-br'] as $start) {
            $this->get("$start/articles/category/garden")->assertOk()->assertSee("<link rel=\"canonical\" href=\"https://example.com$start/articles/category/garden\">", false);
            $this->get("$start/articles/category/garden.md")->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8');
            $this->get("$start/articles/feed.xml")->assertOk()->assertSee("href=\"https://example.com$start/articles/feed.xml\"", false);
        }

        $this->get('/articles/category/g%61rden/')->assertOk();

        foreach (['/it/articles/feed.xml', '/pt-BR/articles/feed.xml', '/articles/category/none', '/articles/word/garden', '/articles/category/garden.xml', '/en/en/articles/feed.xml'] as $path) {
            $this->get($path)->assertNotFound();
        }

        $this->post('/articles/feed.xml')->assertMethodNotAllowed();
        $this->assertDatabaseMissing('settings', ['key' => 'articles.addresses']);
    }

    public function test_the_words_of_each_language_are_used_everywhere(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        // Two languages can have the same word: one of them is in front.
        $this->change(['it' => ['base' => 'blog', 'word' => 'categoria'], 'en' => ['base' => 'blog'], 'pt-BR' => ['base' => 'artigos', 'word' => 'tema']])->assertSessionHasNoErrors()->assertRedirect('/admin/articles/addresses');
        $all = ['it' => ['/blog', '/blog/categoria/garden'], 'en' => ['/en/blog', '/en/blog/category/garden'], 'pt-BR' => ['/pt-br/artigos', '/pt-br/artigos/tema/garden']];

        foreach ($all as [$base, $category]) {
            $this->get($category)->assertOk()
                ->assertSee("<link rel=\"canonical\" href=\"https://example.com$category\">", false)
                ->assertSee("title=\"Roses\" href=\"https://example.com$base/feed.xml\"", false);
            $this->get("$category.md")->assertOk();
            $this->get("$base/feed.xml")->assertOk()->assertSee("href=\"https://example.com$base/feed.xml\" rel=\"self\"", false);
        }

        $isOfModule = fn (string $path): bool => str_ends_with($path, '/garden');
        $this->assertSame(array_column($all, 1), array_values(array_filter(array_keys(app(Sitemap::class)->addresses), $isOfModule)));
        $this->get('/en/roses')->assertInertia(fn (Assert $inertia) => $inertia->where('blocks.0.data.categories.0.href', '/en/blog/category/garden'));
        $this->get('/admin/articles')->assertInertia(fn (Assert $inertia) => $inertia->where('bases', array_map(fn (array $paths): string => $paths[0], $all)));
        $this->get('/admin/articles/categories')->assertInertia(fn (Assert $inertia) => $inertia->where('categories.data.0.path', '/blog/categoria/garden'));
        $this->get('/admin/articles/addresses')->assertInertia(fn (Assert $inertia) => $inertia
            ->component('modules/articles/addresses')
            ->where('moduleNavigation', fn (Collection $entries): bool => $entries->where('group', 'Articles')->contains('title', 'Addresses'))
            ->where('revision', 1)
            ->where('languages.2', ['language' => 'pt-BR', 'start' => '/pt-br', 'base' => 'artigos', 'word' => 'tema']));
        NarviServer::tool(ListCategories::class)->assertStructuredContent(fn ($json) => $json
            ->where('addresses.pt-BR', ['articles' => '/pt-br/artigos', 'category' => '/pt-br/artigos/tema/<slug>', 'feed' => '/pt-br/artigos/feed.xml'])
            ->etc());

        // No page can be made there, and one can where nothing of the module is.
        $isFree = fn (string $path): bool => validator(['path' => $path], ['path' => [new PagePath]])->passes();
        $this->assertSame([false, true, true], array_map($isFree, ['/blog/categoria/garden', '/blog/category/garden', '/blog/categoria/news']));
        // The article itself did not move.
        $this->get('/rose')->assertOk();
    }

    public function test_a_visitor_who_changes_language_stays_on_the_same_category(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->change(['en' => ['base' => 'blog']])->assertSessionHasNoErrors();
        Site::current()->save(['header' => [(object) ['id' => 'languages', 'type' => 'core/language-switch', 'version' => 1, 'props' => (object) [], 'children' => []]]]);
        $shown = fn (string $path): array => array_column($this->get($path)->assertOk()->inertiaProps('header.0.data.languages'), 'href', 'language');

        $this->assertSame(['it' => '/articles/category/garden', 'en' => '/en/blog/category/garden', 'pt-BR' => '/pt-br/articles/category/garden'], $shown('/articles/category/garden'));
        // Without an article in it nobody finds the category in that language, which has no home page either.
        Page::query()->where('path', '/pt-br/rosas')->sole()->delete();
        $this->assertSame(['it' => '/articles/category/garden', 'en' => '/en/blog/category/garden'], $shown('/en/blog/category/garden'));
    }

    public function test_old_addresses_lead_to_the_present_ones_in_one_step(): void
    {
        Addresses::save(['it' => ['base' => 'blog'], 'en' => ['base' => 'news']], 0);
        Addresses::save(['it' => ['word' => 'categoria']], 1);
        Addresses::save(['it' => ['base' => 'articoli']], 2);

        foreach (['articles/category', 'blog/category', 'blog/categoria'] as $old) {
            $this->get("/$old/garden?page=2")->assertStatus(301)->assertHeader('Location', '/articoli/categoria/garden?page=2')->assertHeader('Cache-Control', 'no-cache, private');
            $this->get("/$old/garden.md")->assertStatus(301)->assertRedirect('/articoli/categoria/garden.md');
            // What is not at the new address is not sent there.
            $this->get("/$old/none")->assertNotFound();
        }

        foreach (['/articles/feed.xml' => '/articoli/feed.xml', '/blog/feed.xml' => '/articoli/feed.xml', '/en/articles/feed.xml' => '/en/news/feed.xml'] as $old => $new) {
            $this->get($old)->assertStatus(301)->assertRedirect($new);
            $this->get($new)->assertOk();
        }

        // Two words that were never there together.
        $this->get('/articles/categoria/garden')->assertNotFound();

        // Back to the first words: the others lead there, and nothing goes round in circles.
        Addresses::save(['it' => ['base' => 'articles', 'word' => 'category']], 3);
        $this->get('/articles/category/garden')->assertOk();
        $this->get('/articoli/categoria/garden')->assertStatus(301)->assertRedirect('/articles/category/garden');
    }

    public function test_a_page_or_a_redirect_at_an_old_address_wins(): void
    {
        Addresses::save(['it' => ['base' => 'blog']], 0);
        $this->assertTrue(PagePath::isTaken('/articles/category/garden'));

        // Visitors do not see a draft.
        $page = self::page('/articles/category/garden', ['published_at' => null]);
        $this->get('/articles/category/garden')->assertStatus(301)->assertRedirect('/blog/category/garden');
        $this->get('/articles/category/garden.md')->assertStatus(301)->assertRedirect('/blog/category/garden.md');
        $this->assertTrue(PagePath::isTaken('/articles/category/garden'));

        $page->update(['published_at' => now()]);
        Redirect::add('/articles/feed.xml', '/rose');

        $this->get('/articles/category/garden')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia->where('title', "$page->title · Roses"));
        $this->get('/articles/category/garden.md')->assertOk();
        $this->get('/articles/feed.xml')->assertRedirect('/rose');
        $this->assertFalse(PagePath::isTaken('/articles/category/garden'));
    }

    public function test_the_seo_check_follows_old_and_new_links(): void
    {
        $button = fn (string $href, string $id): array => ['id' => $id, 'type' => 'core/button', 'version' => 1, 'props' => ['label' => 'Go', 'href' => $href], 'children' => []];
        self::page('/', ['blocks' => [$button('/articles/category/garden', 'a'), $button('/articles/feed.xml', 'b'), $button('/blog/feed.xml', 'c'), $button('/articles/category/none', 'd')]]);
        Addresses::save(['it' => ['base' => 'blog']], 0);
        $this->loadModule('seo');
        $found = app(Audit::class)->run();

        $this->assertSame(['/3/props/href'], array_column(array_filter($found, fn (array $finding): bool => $finding['rule'] === 'link'), 'path'));
        // The link to the old address of the category reaches its article.
        $this->assertNotContains('page /rose', array_column(array_filter($found, fn (array $finding): bool => $finding['rule'] === 'orphan'), 'file'));
    }

    /**
     * @param  array<string, string>  $words
     */
    #[DataProvider('refusals')]
    public function test_a_word_that_cannot_be_used_writes_nothing(array $words, string $field, string $says, string $language = 'it'): void
    {
        $this->loadModule('shop');
        self::page('/blog/tema/garden', ['published_at' => null]);
        $this->actingAs(User::factory()->admin()->create());

        // One that is right next to it is not written either.
        $this->change([$language => $words, 'pt-BR' => ['base' => 'artigos']])->assertSessionHasErrors("languages.$language.$field");

        $this->assertStringContainsString($says, session('errors')->first("languages.$language.$field"));
        $this->assertNull(Setting::read('articles.addresses'));
        $this->get('/pt-br/articles/feed.xml')->assertOk();
    }

    /**
     * @return iterable<string, array{0: array<string, string>, 1: string, 2: string, 3?: string}>
     */
    public static function refusals(): iterable
    {
        yield 'nothing' => [['base' => ''], 'base', 'required'];
        yield 'a capital letter' => [['base' => 'Blog'], 'base', 'lowercase'];
        yield 'two segments' => [['base' => 'blog/news'], 'base', 'lowercase'];
        yield 'the name of the feed' => [['word' => 'feed.xml'], 'word', 'lowercase'];
        yield 'too long' => [['word' => str_repeat('a', 41)], 'word', '40'];
        yield 'a language' => [['base' => 'en'], 'base', 'a language of the site'];
        yield 'a language with a region' => [['base' => 'pt-br'], 'base', 'a language of the site', 'en'];
        yield 'the panel' => [['base' => 'admin'], 'base', 'answers under'];
        yield 'what the server answers' => [['base' => 'storage'], 'base', 'answers under'];
        yield 'the health check' => [['base' => 'up'], 'base', 'answers under'];
        yield 'another module' => [['base' => 'products'], 'base', 'answers under'];
        yield 'another module after a language' => [['base' => 'shop'], 'base', 'answers under', 'en'];
        yield 'a page, also a draft' => [['base' => 'blog', 'word' => 'tema'], 'word', '/blog/tema/garden'];
    }

    public function test_a_word_that_stays_is_not_checked_again(): void
    {
        self::page('/articles/category/garden');
        Addresses::save(['en' => ['base' => 'news'], 'it' => ['base' => 'articles']], 0);

        $this->get('/en/news/feed.xml')->assertOk();
        // As in the release before, the category hides that page.
        $this->get('/articles/category/garden')->assertInertia(fn (Assert $inertia) => $inertia->where('title', 'Garden · Roses'));
    }

    public function test_the_words_follow_the_languages_of_the_site(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Addresses::save(['en' => ['base' => 'blog']], 0);
        Site::current()->save(['languages' => (object) ['fr' => (object) []]]);

        foreach (['/en/blog/feed.xml', '/en/articles/feed.xml', '/en/blog/category/garden'] as $path) {
            $this->get($path)->assertNotFound();
        }

        $this->get('/fr/articles/feed.xml')->assertOk();
        $this->get('/admin/articles/addresses')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->where('languages', [['language' => 'it', 'start' => '', 'base' => 'articles', 'word' => 'category'], ['language' => 'fr', 'start' => '/fr', 'base' => 'articles', 'word' => 'category']]));

        // From a screen that was open before.
        $this->change(['it' => ['base' => 'articoli'], 'en' => ['base' => 'blog']], 1)->assertSessionHasErrors(['languages' => 'The languages of the site changed in the meantime.']);
        $this->change(['it' => ['base' => 'articoli'], 'fr' => ['base' => 'journal']], 1)->assertSessionHasNoErrors();
        $this->get('/fr/journal/feed.xml')->assertOk();
        $this->get('/articoli/feed.xml')->assertOk();
    }

    public function test_a_form_opened_before_another_change_is_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Addresses::save(['it' => ['base' => 'blog']], 0);

        $this->change(['it' => ['base' => 'articoli']])->assertSessionHasErrors('revision');
        $this->change(['fr' => ['base' => 'articoli']], 1)->assertSessionHasErrors('languages');
        $this->change(['it' => ['base' => 'blog']], 1)->assertSessionHasNoErrors();

        $this->assertSame(['blog', 1], [Addresses::current()->words('it')['base'], Addresses::current()->revision]);
    }

    public function test_only_administrators_change_them(): void
    {
        $this->get('/admin/articles/addresses')->assertRedirect('/login');
        $this->change(['it' => ['base' => 'blog']])->assertRedirect('/login');

        $this->actingAs(User::factory()->create());
        $this->get('/admin/articles/addresses')->assertForbidden();
        $this->change(['it' => ['base' => 'blog']])->assertForbidden();

        $this->assertNull(Setting::read('articles.addresses'));
    }

    public function test_without_the_module_nothing_answers(): void
    {
        Setting::write('articles.addresses', ['revision' => 1, 'languages' => ['it' => ['base' => 'blog', 'word' => 'tema', 'earlier' => [['base' => 'articles', 'word' => 'category']]]]]);

        foreach (['/articles/feed.xml', '/blog/feed.xml', '/blog/tema/garden', '/articles/category/garden'] as $path) {
            $this->get($path)->assertNotFound();
            $this->assertFalse(PagePath::isTaken($path));
        }

        $this->actingAs(User::factory()->admin()->create())->get('/admin/articles/addresses')->assertNotFound();
    }

    public function test_the_routes_and_the_list_of_modules_need_no_database(): void
    {
        // It loads every module with its routes, as the build of a release does. Nothing listens at that port.
        $run = Process::path(base_path())->env(['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1', 'DB_URL' => ''])->run([PHP_BINARY, 'artisan', 'narvi:modules', '--json']);

        $this->assertTrue($run->successful(), $run->output().$run->errorOutput());
        $this->assertContains('articles', array_column(json_decode($run->output(), true)['modules'], 'name'));
    }

    /**
     * @param  array<string, array<string, string>>  $languages
     * @return TestResponse<Response>
     */
    private function change(array $languages, int $revision = 0): TestResponse
    {
        return $this->put('/admin/articles/addresses', ['revision' => $revision, 'languages' => $languages]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private static function page(string $path, array $values = []): Page
    {
        return Page::factory()->create(['path' => $path, 'published_at' => '2026-03-01 09:00:00', 'noindex' => false, 'share_image' => null, 'blocks' => [['id' => 'byline', 'type' => 'articles/byline', 'version' => 1, 'props' => (object) [], 'children' => []]], ...$values]);
    }
}
