<?php

namespace Narvi\Articles\Tests;

use App\Models\Media;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\User;
use App\Rules\PagePath;
use App\Rules\RedirectPath;
use App\Site;
use App\Sitemap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Articles\Article;
use Narvi\Articles\Author;
use Narvi\Articles\Category;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Pages\PageValidator;
use Narvi\Seo\Audit;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class PublicArticlesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadModule('articles');
        $this->travelTo('2027-03-10 10:00:00');
        config(['app.url' => 'https://example.com']);
        Site::current()->save(['name' => 'Roses', 'language' => 'en']);
    }

    public function test_the_visible_days_are_the_structured_ones_and_only_a_person_changes_them(): void
    {
        $about = self::page('/team/anna', [self::block('author')]);
        $anna = self::author('Anna', ['role' => 'Gardener', 'page_id' => $about->id, 'profiles' => ['https://www.example.org/anna']]);
        $berta = self::author('Berta', ['kind' => 'organization']);
        $garden = Category::query()->create(['name' => 'Garden', 'slug' => 'garden']);
        $page = self::page('/roses', [self::block('byline'), self::block('sources')]);
        Article::write($page, [
            'author_id' => $anna->id, 'published_on' => '2027-03-01', 'updated_on' => '2027-03-05', 'reviewer_id' => $berta->id, 'reviewed_on' => '2027-02-27',
            'categories' => [$garden->id], 'sources' => [['title' => 'Water', 'url' => 'https://example.org/water']],
        ], 0);

        $before = $this->get('/roses')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->where('blocks.0.data', [
                'facts' => [
                    ['kind' => 'author', 'label' => 'By', 'text' => 'Anna', 'href' => '/team/anna', 'detail' => 'Gardener'],
                    ['kind' => 'published', 'label' => 'Published', 'day' => 'March 1, 2027', 'date' => '2027-03-01'],
                    ['kind' => 'updated', 'label' => 'Updated', 'day' => 'March 5, 2027', 'date' => '2027-03-05'],
                    ['text' => 'Berta', 'kind' => 'reviewer', 'label' => 'Reviewed by', 'day' => 'February 27, 2027', 'date' => '2027-02-27'],
                ],
                'categories' => [['name' => 'Garden', 'href' => '/articles/category/garden']],
            ])
            ->where('blocks.1.data.sources.0.title', 'Water'))
            ->assertSee('<meta property="og:type" content="article">', false)
            ->assertDontSee('<meta property="og:type" content="website">', false)
            ->assertSee('<meta property="article:published_time" content="2027-03-01">', false)
            ->assertSee('<meta property="article:modified_time" content="2027-03-05">', false);
        $this->assertSame([
            '@type' => 'Article', '@id' => 'https://example.com/roses#article', 'mainEntityOfPage' => ['@id' => 'https://example.com/roses#webpage'], 'headline' => $page->title, 'inLanguage' => 'en',
            // The profiles are on the page about her, and not here.
            'author' => ['@type' => 'Person', 'name' => 'Anna', 'jobTitle' => 'Gardener', 'url' => 'https://example.com/team/anna'],
            'datePublished' => '2027-03-01', 'dateModified' => '2027-03-05', 'articleSection' => ['Garden'],
            'citation' => [['@type' => 'CreativeWork', 'name' => 'Water', 'url' => 'https://example.org/water']],
        ], self::node($before, 'Article'));
        $this->assertSame([['@type' => 'Organization', 'name' => 'Berta']], Arr::pluck(self::nodes($before), 'reviewedBy', null) |> array_filter(...) |> array_values(...));

        // Another day, and the blocks the other way round.
        $this->travelTo('2027-04-01 10:00:00');
        $page->refresh()->update(['blocks' => array_reverse($page->blocks)]);
        $after = $this->get('/roses')->assertInertia(fn (Assert $inertia) => $inertia->where('blocks.1.data.facts.2.date', '2027-03-05'));
        $this->assertSame('2027-03-05', self::node($after, 'Article')['dateModified']);
    }

    public function test_an_article_tells_machines_nothing_that_it_does_not_show(): void
    {
        $anna = self::author('Anna', ['role' => 'Gardener', 'profiles' => ['https://example.org/anna']]);
        $page = self::page('/roses', []);
        Article::write($page, ['author_id' => $anna->id, 'published_on' => '2027-03-01', 'sources' => [['title' => 'Water', 'url' => 'https://example.org/water']]], 0);

        $response = $this->get('/roses')->assertOk()->assertDontSee('article:published_time');
        $this->assertSame(['@type', '@id', 'mainEntityOfPage', 'headline', 'inLanguage'], array_keys(self::node($response, 'Article')));
        $response->assertDontSee('Anna');

        // The image is part of the article when visitors get it, and not in a block that shows nothing.
        $image = '/storage/media/rose.jpg';
        $holds = fn (string $type): array => ['id' => 'a', 'type' => $type, 'version' => 1, 'props' => (object) ['src' => $image, 'alt' => ''], 'children' => []];
        $page->update(['share_image' => $image, 'blocks' => [$holds('site/gone')]]);
        $this->assertArrayNotHasKey('image', self::node($this->get('/roses'), 'Article') ?? []);
        $page->update(['blocks' => [$holds('core/image')]]);
        $this->assertStringEndsWith($image, self::node($this->get('/roses'), 'Article')['image']);

        // With all that is known of her on the page, all of it is in the markup.
        $page->update(['blocks' => [self::block('author')]]);
        $this->assertSame(['https://example.org/anna'], self::node($this->get('/roses'), 'Article')['author']['sameAs']);
    }

    public function test_a_byline_with_one_part_tells_machines_only_that_part(): void
    {
        $garden = Category::query()->create(['name' => 'Garden', 'slug' => 'garden']);
        $page = self::page('/roses', [self::block('byline', ['part' => 'categories'])]);
        Article::write($page, ['author_id' => self::author('Anna')->id, 'published_on' => '2027-03-01', 'categories' => [$garden->id]], 0);

        $response = $this->get('/roses')->assertDontSee('article:published_time')->assertDontSee('Anna');
        $this->assertSame([['Garden'], null], [self::node($response, 'Article')['articleSection'], self::node($response, 'Article')['datePublished'] ?? null]);

        $page->update(['blocks' => [self::block('byline', ['part' => 'people'])]]);
        $response = $this->get('/roses')->assertInertia(fn (Assert $inertia) => $inertia->where('blocks.0.data.categories', []));
        $this->assertSame(['Anna', '2027-03-01', null], [self::node($response, 'Article')['author']['name'], self::node($response, 'Article')['datePublished'], self::node($response, 'Article')['articleSection'] ?? null]);
    }

    public function test_a_block_with_nothing_to_show_is_left_out_without_an_error(): void
    {
        $page = self::page('/plain', [self::block('byline'), self::block('sources'), self::block('author'), ['id' => 'h', 'type' => 'core/heading', 'version' => 1, 'props' => ['text' => 'Plain', 'level' => 1], 'children' => []]]);

        $this->get('/plain')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia->has('blocks', 1)->where('blocks.0.type', 'core/heading'));
        $this->assertSame("# Plain\n", $this->get('/plain.md')->assertOk()->getContent());

        // Without an author it is an article all the same.
        Article::write($page, [], 0);
        $this->get('/plain')->assertInertia(fn (Assert $inertia) => $inertia->has('blocks', 2)->where('blocks.0.data', [
            'facts' => [['kind' => 'published', 'label' => 'Published', 'day' => 'March 1, 2027', 'date' => '2027-03-01']], 'categories' => [],
        ]));
    }

    public function test_the_page_about_an_author_is_a_profile_in_every_language(): void
    {
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
        $page = self::page('/team/anna', [self::block('author')]);
        $anna = self::author('Anna', [
            'role' => 'Gardener', 'about' => 'Twenty years of roses.', 'qualifications' => ['Agronomy'], 'subjects' => ['Roses'], 'picture' => '/storage/media/anna.jpg',
            'profiles' => ['https://www.example.org/anna/'], 'page_id' => $page->id,
        ]);
        Media::query()->create(['name' => 'anna.jpg', 'path' => 'media/anna.jpg', 'alt' => '', 'mime_type' => 'image/jpeg', 'size' => 1, 'width' => 400, 'height' => 400]);
        $copy = $page->translation('it');
        $copy->fill(['published_at' => now()])->save();

        foreach (['/team/anna', '/it/team/anna'] as $path) {
            $response = $this->get($path)->assertInertia(fn (Assert $inertia) => $inertia->has('images', 1)->where('blocks.0.data.authors', [[
                'level' => 2, 'name' => 'Anna', 'role' => 'Gardener', 'about' => 'Twenty years of roses.', 'picture' => '/storage/media/anna.jpg',
                'lists' => [
                    ['title' => 'Qualifications', 'items' => [['text' => 'Agronomy']]],
                    ['title' => 'Subjects', 'items' => [['text' => 'Roses']]],
                    ['title' => 'Elsewhere', 'items' => [['text' => 'example.org/anna', 'href' => 'https://www.example.org/anna/']]],
                ],
            ]]));
            $this->assertEquals([
                '@type' => 'Person', 'name' => 'Anna', 'jobTitle' => 'Gardener', 'url' => "https://example.com$path", 'description' => 'Twenty years of roses.', 'image' => 'https://example.com/storage/media/anna.jpg',
                'hasCredential' => [['@type' => 'EducationalOccupationalCredential', 'name' => 'Agronomy']], 'knowsAbout' => ['Roses'], 'sameAs' => ['https://www.example.org/anna/'],
            ], self::node($response, 'ProfilePage')['mainEntity']);
        }

        // An article leads to the page in its own language.
        $article = Page::factory()->create(['path' => '/it/rose', 'language' => 'it', 'published_at' => now(), 'blocks' => [self::block('byline')]]);
        Article::write($article, ['author_id' => $anna->id], 0);
        $this->get('/it/rose')->assertInertia(fn (Assert $inertia) => $inertia->where('blocks.0.data.facts.0.href', '/it/team/anna')->where('blocks.0.data.facts.1.day', '10 marzo 2027'));

        // Hidden in one language, visitors still read about her in the other.
        $page->update(['published_at' => null]);
        $article->update(['published_at' => null]);
        $this->assertTrue($anna->refresh()->isPublic());
    }

    public function test_the_list_follows_what_is_published_and_each_part_has_an_address(): void
    {
        $garden = Category::query()->create(['name' => 'Garden', 'slug' => 'garden']);
        $blog = self::page('/blog', [self::block('list', ['count' => 2, 'paging' => true])]);
        self::page('/home', [self::block('list', ['category' => 'garden'])]);

        foreach ([1, 2, 3, 4, 5] as $day) {
            Article::write(self::page("/a$day", []), ['published_on' => "2027-02-0$day", 'categories' => $day === 2 ? [$garden->id] : []], 0);
        }

        $draft = Page::factory()->create(['path' => '/a6', 'published_at' => null]);
        Article::write($draft, [], 0);
        // The page of the blog may be an article too, and does not list itself.
        Article::write($blog, [], 0);

        $this->assertSame([['/a5', '/a4'], 1, 3, null, '/blog?page=2'], $this->shown('/blog'));
        $this->assertSame([['/a3', '/a2'], 2, 3, '/blog', '/blog?page=3'], $this->shown('/blog?page=2'));
        $this->assertSame([['/a1'], 3, 3, '/blog?page=2', null], $this->shown('/blog?page=99'));
        $this->assertSame([['/a5', '/a4'], 1, 3, null, '/blog?page=2'], $this->shown('/blog?page[]=x'));
        $this->assertSame([['/a2'], 1, 1, null, null], $this->shown('/home?page=2'));
        $this->get('/blog?page=2')->assertSee('<link rel="canonical" href="https://example.com/blog?page=2">', false);
        $this->assertSame(['https://example.com/blog?page=2#webpage', 'https://example.com/blog?page=2'], [self::node($this->get('/blog?page=2'), 'WebPage')['@id'], self::node($this->get('/blog?page=2'), 'WebPage')['url']]);
        // The module names the page by its path.
        $this->assertSame(['@id' => 'https://example.com/blog?page=2#webpage'], self::node($this->get('/blog?page=2'), 'Article')['mainEntityOfPage']);
        $this->assertStringEndsWith("\n\n[Next page](/blog?page=2)\n", (string) $this->get('/blog.md')->assertOk()->getContent());
        $this->get('/blog?page=1')->assertSee('<link rel="canonical" href="https://example.com/blog">', false);

        $draft->update(['published_at' => now()]);
        $this->assertSame(['/a6', '/a5'], $this->shown('/blog')[0]);
    }

    public function test_each_category_has_a_page_in_each_language_with_public_articles(): void
    {
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
        $garden = Category::query()->create(['name' => 'Garden', 'slug' => 'garden']);
        Category::query()->create(['name' => 'Empty', 'slug' => 'empty']);
        $english = self::page('/roses', []);
        $italian = Page::factory()->create(['path' => '/it/rose', 'title' => 'Rose', 'language' => 'it', 'published_at' => '2027-03-01 09:00:00']);

        foreach ([$english, $italian] as $page) {
            Article::write($page, ['categories' => [$garden->id]], 0);
        }

        $this->assertSame([['/roses'], 1, 1, null, null], $this->shown('/articles/category/garden', 'blocks.0.children.1'));
        $response = $this->get('/it/articles/category/garden')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->where('title', 'Garden · Roses')
            ->where('blocks.0.children.1.data.articles.0.href', '/it/rose')
            ->where('blocks.0.children.1.props.nextLabel', 'Pagina successiva'))
            ->assertSee('<html lang="it"', false)
            ->assertSee('<link rel="canonical" href="https://example.com/it/articles/category/garden">', false)
            ->assertSee('<link rel="alternate" type="application/rss+xml" title="Roses" href="https://example.com/it/articles/feed.xml">', false)
            ->assertSee('<meta property="og:type" content="website">', false)
            ->assertSee('hreflang="en" href="https://example.com/articles/category/garden"', false)
            ->assertSee('hreflang="x-default" href="https://example.com/articles/category/garden"', false);
        $this->assertNotNull(self::node($response, 'CollectionPage'));
        $this->assertStringContainsString("# Garden\n\n- [Rose](/it/rose)", (string) $this->get('/it/articles/category/garden.md')->assertOk()->getContent());

        foreach (['/articles/category/empty', '/articles/category/nothing', '/fr/articles/category/garden', '/en/articles/category/garden', '/fr/articles/feed.xml'] as $path) {
            $this->get($path)->assertNotFound();
        }

        $addresses = array_filter(app(Sitemap::class)->addresses, fn (string $path): bool => str_contains($path, 'category'), ARRAY_FILTER_USE_KEY);
        $this->assertSame(['/articles/category/garden', '/it/articles/category/garden'], array_keys($addresses));

        // What search engines should not list is still there for visitors.
        $italian->update(['noindex' => true]);
        $this->get('/it/articles/category/garden')->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
        $this->assertArrayNotHasKey('/it/articles/category/garden', app(Sitemap::class)->addresses);
        $this->get('/articles/category/garden')->assertOk()->assertDontSee('hreflang', false)->assertInertia(fn (Assert $inertia) => $inertia->where('alsoIn.versions.0.href', '/it/articles/category/garden'));
        $italian->update(['published_at' => null]);
        $this->get('/it/articles/category/garden')->assertNotFound();
    }

    public function test_a_page_and_a_redirect_can_have_an_address_that_no_category_has(): void
    {
        $garden = Category::query()->create(['name' => 'Garden', 'slug' => 'garden']);
        Article::write(self::page('/a1', []), ['categories' => [$garden->id]], 0);
        $isFree = fn (string $path): bool => validator(['path' => $path], ['path' => [new PagePath]])->passes();
        $this->assertSame([true, true, false, false], array_map($isFree, ['/articles/category/news', '/it/articles/category/garden', '/articles/category/garden', '/articles/feed.xml']));
        $this->assertTrue(validator(['path' => '/articles/category/old'], ['path' => [new RedirectPath]])->passes());

        self::page('/articles/category/news', []);
        $this->get('/articles/category/news')->assertOk();
        Redirect::add('/articles/category/old', '/articles/category/news');
        $this->get('/articles/category/old')->assertRedirect('/articles/category/news');
        $this->get('/articles/category/garden')->assertOk();
    }

    public function test_the_feed_holds_the_articles_of_its_language(): void
    {
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
        $page = self::page('/roses', [], ['title' => "Roses & <b>\u{8}frost", 'description' => 'Cold.']);
        Article::write($page, ['author_id' => self::author('Anna')->id, 'published_on' => '2027-02-01'], 0);
        Article::write(self::page('/hidden', [], ['noindex' => true]), [], 0);
        Article::write(Page::factory()->create(['path' => '/it/rose', 'language' => 'it', 'published_at' => null]), [], 0);

        $response = $this->get('/articles/feed.xml')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8');
        $feed = simplexml_load_string((string) $response->getContent());
        $this->assertNotFalse($feed);
        $this->assertSame(['Roses', 'en'], [(string) $feed->channel->title, (string) $feed->channel->language]);
        $this->assertCount(1, $feed->channel->item);
        $item = $feed->channel->item[0];
        $this->assertSame(
            ['Roses & <b>frost', 'https://example.com/roses', 'Cold.', 'Mon, 01 Feb 2027 00:00:00 +0000', 'Anna'],
            [(string) $item->title, (string) $item->link, (string) $item->description, (string) $item->pubDate, (string) $item->children('http://purl.org/dc/elements/1.1/')->creator],
        );
        $this->get('/articles/feed.xml', ['If-None-Match' => $response->headers->get('ETag')])->assertStatus(304);

        $this->assertStringNotContainsString('<item>', (string) $this->get('/it/articles/feed.xml')->assertOk()->getContent());
    }

    public function test_the_feed_of_a_language_leads_to_its_home_page(): void
    {
        Site::current()->save(['languages' => (object) ['de' => (object) [], 'it' => (object) []]]);
        $home = self::page('/', []);
        self::page('/it', [], ['language' => 'it', 'translation_group' => (string) $home->id]);
        $link = fn (string $address): string => (string) (simplexml_load_string((string) $this->get($address)->assertOk()->getContent()) ?: throw new RuntimeException)->channel->link;

        $this->assertSame(['https://example.com/', 'https://example.com/it', 'https://example.com/'], array_map($link, ['/articles/feed.xml', '/it/articles/feed.xml', '/de/articles/feed.xml']));
    }

    public function test_the_markdown_keeps_the_levels_and_the_addresses(): void
    {
        $page = self::page('/roses', [self::block('sources'), self::block('author'), [...self::block('author', ['level' => 3]), 'id' => 'last']]);
        Article::write($page, ['author_id' => self::author('Anna')->id, 'sources' => [['title' => 'Old', 'url' => 'http://old.org'], ['title' => 'New', 'url' => 'https://new.org']]], 0);

        $this->assertStringContainsString("## Sources\n\n- Old – http://old.org\n- [New](https://new.org)\n\n## Anna\n\n### Anna\n", (string) $this->get('/roses.md')->assertOk()->getContent());
    }

    public function test_the_builder_asks_for_the_page_that_it_changes(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->create(['path' => '/roses', 'published_at' => null]);
        Article::write($page, ['author_id' => self::author('Anna')->id], 0);
        $ask = fn (array $more): mixed => $this->postJson('/admin/blocks/data', ['type' => 'articles/byline', 'props' => (object) [], ...$more])->assertOk()->json('data.facts.0.text');

        $this->assertSame('Anna', $ask(['page' => $page->id]));
        $this->assertNull($ask([]));
        $this->assertNull($ask(['page' => 'x']));
    }

    public function test_the_seo_check_follows_the_links_of_the_blocks(): void
    {
        $about = self::page('/team/anna', [self::block('author')]);
        $anna = self::author('Anna', ['page_id' => $about->id]);
        Article::write(self::page('/a1', [self::block('byline')]), ['author_id' => $anna->id, 'published_on' => '2027-02-01'], 0);
        Article::write(self::page('/a2', []), ['published_on' => '2027-02-02'], 0);
        $home = self::page('/', [self::block('list', ['count' => 1])]);
        $this->loadModule('seo');

        $this->assertSame(['page /a1'], $this->found('orphan'));
        $home->update(['blocks' => [self::block('list', ['count' => 1, 'paging' => true])]]);
        $this->assertSame([], $this->found('orphan'));

        // One in the footer is on every page. A page without it does not count, and none counts for itself.
        $home->update(['blocks' => []]);
        $this->assertSame(['page /a1', 'page /a2'], $this->found('orphan'));
        Site::current()->save(['footer' => [self::block('list', ['count' => 1])]]);
        $this->assertSame([], $this->found('orphan'), 'On /a2 the footer lists /a1.');
        Page::query()->where('path', '/a2')->sole()->update(['layout' => 'blank']);
        $this->assertSame(['page /a1'], $this->found('orphan'));
    }

    public function test_the_seo_check_follows_the_pages_of_the_categories(): void
    {
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
        $garden = Category::query()->create(['name' => 'Garden', 'slug' => 'garden']);

        foreach (['/a1', '/a2', '/a3'] as $path) {
            Article::write(self::page($path, $path === '/a3' ? [] : [self::block('byline')]), ['categories' => $path === '/a3' ? [] : [$garden->id]], 0);
        }

        $button = fn (string $href): array => ['id' => trim(str_replace(['/', '.'], '-', $href), '-'), 'type' => 'core/button', 'version' => 1, 'props' => ['label' => 'Go', 'href' => $href], 'children' => []];
        $home = self::page('/', [$button('/a3')]);
        $this->loadModule('seo');

        // The byline of each leads to the category, which lists the other.
        $this->assertSame([], $this->found('orphan'));
        Page::query()->where('path', '/a2')->sole()->update(['blocks' => []]);
        $this->assertSame(['page /a1'], $this->found('orphan'));

        // A link that somebody wrote does the same, and one to a category without articles leads nowhere.
        $home->update(['blocks' => array_map($button, ['/a3', '/articles/category/garden', '/articles/category/garden.md', '/articles/category/deleted', '/it/articles/category/garden', '/fr/articles/category/garden', '/articles/feed.xml'])]);
        $this->assertSame([], $this->found('orphan'));
        $this->assertSame(['/3/props/href', '/4/props/href', '/5/props/href'], array_column(array_filter(app(Audit::class)->run(), fn (array $finding): bool => $finding['rule'] === 'link'), 'path'));
    }

    public function test_the_seo_check_reads_the_title_that_a_block_writes(): void
    {
        $page = self::page('/team/anna', [self::block('author', ['level' => 1])]);
        self::author('Anna', ['page_id' => $page->id]);
        $this->loadModule('seo');
        $this->assertSame([], $this->found('heading'));

        $page->update(['blocks' => [self::block('author')]]);
        $this->assertSame(['page /team/anna'], $this->found('heading'));
    }

    public function test_the_seo_check_asks_no_more_for_a_larger_site(): void
    {
        $anna = self::author('Anna', ['page_id' => self::page('/team/anna', [self::block('author')])->id]);
        $this->loadModule('seo');
        $write = function (int $from, int $to) use ($anna): void {
            foreach (range($from, $to) as $number) {
                Article::write(self::page("/a$number", [self::block('byline'), self::block('list', ['count' => 3])]), ['author_id' => $anna->id], 0);
            }
        };
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(Audit::class)->run();

            return count(DB::getQueryLog());
        };

        $write(1, 5);
        // Read once for the whole process, and it asks the database when a block of the site waits for an approval.
        app(BlockRegistry::class);
        $few = $queries();
        $write(6, 30);
        $this->assertSame($few, $queries());
    }

    public function test_the_starter_adds_the_page_of_the_blog(): void
    {
        $this->assertSame(0, Artisan::call('narvi:starter', ['--json' => true]), Artisan::output());

        $page = Page::query()->where('path', '/articles')->sole();
        $this->assertNull($page->published_at);
        $this->assertSame([], $page->publicationViolations(app(PageValidator::class)));
        $page->update(['published_at' => now()]);
        $this->assertSame([[], 1, 1, null, null], $this->shown('/articles', 'blocks.0.children.2'));
    }

    /**
     * @return list<string> the pages with a finding of the check
     */
    private function found(string $rule): array
    {
        return array_column(array_filter(app(Audit::class)->run(), fn (array $finding): bool => $finding['rule'] === $rule), 'file');
    }

    /**
     * @return array{list<string>, int, int, string|null, string|null}
     */
    private function shown(string $address, string $block = 'blocks.0'): array
    {
        $data = Arr::get($this->get($address)->assertOk()->inertiaPage()['props'], "$block.data");

        return [array_column($data['articles'], 'href'), $data['page'], $data['pages'], $data['previous']['href'] ?? null, $data['next']['href'] ?? null];
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return list<array<string, mixed>>
     */
    private static function nodes(TestResponse $response): array
    {
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', (string) $response->getContent(), $match);

        return json_decode($match[1] ?? '', true, flags: JSON_THROW_ON_ERROR)['@graph'];
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return array<string, mixed>|null
     */
    private static function node(TestResponse $response, string $type): ?array
    {
        return array_find(self::nodes($response), fn (array $node): bool => $node['@type'] === $type);
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, mixed>  $values
     */
    private static function page(string $path, array $blocks, array $values = []): Page
    {
        return Page::factory()->create(['path' => $path, 'published_at' => '2027-03-01 09:00:00', 'noindex' => false, 'share_image' => null, 'blocks' => $blocks, ...$values]);
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private static function block(string $name, array $props = []): array
    {
        return ['id' => $name, 'type' => "articles/$name", 'version' => 1, 'props' => (object) $props, 'children' => []];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private static function author(string $name, array $values = []): Author
    {
        return Author::query()->create(['name' => $name, ...$values]);
    }
}
