<?php

namespace Narvi\Articles\Tests;

use App\Models\Page;
use App\Models\Proposal;
use App\Models\User;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Articles\Article;
use Narvi\Articles\Author;
use Narvi\Articles\Category;
use Narvi\Core\Modules\Modules;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class ArticlesPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The one that starts with it off turns nothing on.
        if ($this->name() !== 'test_without_the_module_there_is_no_list') {
            $this->loadModule('articles');
        }
        $this->travelTo('2027-03-10 10:00:00');
    }

    public function test_the_list_shows_only_the_articles(): void
    {
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
        $anna = Author::query()->create(['name' => 'Anna']);
        [$water, $garden] = [Category::query()->create(['name' => 'Water', 'slug' => 'water']), Category::query()->create(['name' => 'Garden', 'slug' => 'garden'])];
        $roses = Page::factory()->create(['title' => 'Roses', 'path' => '/articles/roses', 'published_at' => '2027-03-01 09:00:00']);
        $tulips = Page::factory()->create(['title' => 'Tulipani', 'path' => '/it/articles/tulipani', 'language' => 'it', 'published_at' => null]);
        $trashed = Page::factory()->create(['title' => 'Lilies', 'path' => '/articles/lilies']);
        Page::factory()->create(['title' => 'About roses', 'path' => '/about']);
        Article::write($roses, ['author_id' => $anna->id, 'categories' => [$water->id, $garden->id]], 0);
        Article::write($tulips, [], 0);
        Article::write($trashed, [], 0);
        $trashed->delete();
        Proposal::query()->create(['page_id' => $roses->id, 'revision' => 1, 'content' => (object) [], 'keep_redirect' => false]);

        $rows = [
            ['id' => $tulips->id, 'title' => 'Tulipani', 'path' => '/it/articles/tulipani', 'language' => 'it', 'published' => false, 'proposed' => false, 'publishedOn' => null, 'author' => null, 'categories' => []],
            ['id' => $roses->id, 'title' => 'Roses', 'path' => '/articles/roses', 'language' => 'en', 'published' => true, 'proposed' => true, 'publishedOn' => '2027-03-01', 'author' => 'Anna', 'categories' => ['Garden', 'Water']],
        ];

        $this->actingAs(User::factory()->create());
        $this->assertSame($rows, $this->listed());
        $this->assertSame([$rows[1]], $this->listed('ROSES'));
        $this->assertSame([$rows[0]], $this->listed('/it/'));
        $this->assertSame([], $this->listed('lilies'));
        $this->assertSame([['Tulipani', 'draft', "/admin/pages/$tulips->id/edit"], ['Roses', 'Anna, published', "/admin/pages/$roses->id/edit"]], collect(app(Modules::class)->dashboardLists['articles']['articles']['rows']())->map(fn (array $row): array => [$row['title'], $row['detail'], $row['href'] ?? null])->all());
        $this->get('/admin/articles')->assertInertia(fn (Assert $inertia) => $inertia
            ->where('bases', ['en' => '/articles', 'it' => '/it/articles'])
            ->where('moduleNavigation', fn (Collection $entries): bool => $entries->where('group', 'Articles')->pluck('title')->all() === ['Articles', 'Authors', 'Categories']));
    }

    public function test_a_new_article_is_a_draft_page_with_its_article(): void
    {
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
        $this->actingAs(User::factory()->create());
        $anna = Author::query()->create(['name' => 'Anna']);
        $garden = Category::query()->create(['name' => 'Garden', 'slug' => 'garden']);

        $response = $this->start(['title' => 'Rose', 'path' => '/it/articles/rose', 'language' => 'it', 'author_id' => $anna->id, 'categories' => [$garden->id]]);

        $page = Page::query()->sole();
        $response->assertRedirect("/admin/pages/$page->id/edit");
        $this->assertSame(['Rose', '/it/articles/rose', 'it', null, []], [$page->title, $page->path, $page->language, $page->published_at, $page->blocks]);
        $article = Article::query()->with('categories')->sole();
        $this->assertSame([$page->id, $anna->id, [$garden->id]], [$article->page_id, $article->author_id, $article->categories->pluck('id')->all()]);

        // The language of the site, nobody and nothing: the title and the path are enough.
        $this->start(['title' => 'Tulips', 'path' => '/articles/tulips', 'language' => 'en', 'author_id' => null, 'categories' => []])->assertRedirect();
        $this->assertDatabaseHas('pages', ['path' => '/articles/tulips', 'language' => null]);
        $this->assertDatabaseCount('articles', 2);
    }

    public function test_what_is_refused_writes_nothing(): void
    {
        $this->actingAs(User::factory()->create());
        Page::factory()->create(['path' => '/articles/roses']);

        foreach ([
            'title' => ['title' => ''],
            'path' => ['path' => '/articles/roses'],
            'language' => ['language' => 'fr'],
            'author_id' => ['author_id' => 999],
            'categories.0' => ['categories' => [999]],
            'translation_of' => ['translation_of' => '/articles/roses'],
        ] as $field => $values) {
            $this->start($values)->assertJsonValidationErrors($field);
        }

        foreach (['', 'roses', '/Articles/Roses', '/articles/feed.xml', '/login'] as $path) {
            $this->start(['path' => $path])->assertJsonValidationErrors('path');
        }

        $this->assertDatabaseCount('pages', 1);
        $this->assertDatabaseCount('articles', 0);
    }

    public function test_a_page_without_its_article_is_not_left_behind(): void
    {
        $this->actingAs(User::factory()->create());
        Article::saving(fn () => throw new \RuntimeException('No room.'));

        $this->start()->assertServerError();

        $this->assertDatabaseCount('pages', 0);
    }

    public function test_only_approved_users_reach_it(): void
    {
        $this->get('/admin/articles')->assertRedirect('/login');
        $this->start()->assertUnauthorized();

        $this->actingAs(User::factory()->unapproved()->create());
        $this->get('/admin/articles')->assertRedirect(route('approval.pending'));
        $this->start();

        $this->assertDatabaseCount('pages', 0);
    }

    public function test_without_the_module_there_is_no_list(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin/articles')->assertNotFound();
        $this->start()->assertStatus(405);
        $this->assertDatabaseCount('pages', 0);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listed(string $search = ''): array
    {
        return $this->get('/admin/articles?search='.urlencode($search))->assertOk()->inertiaProps('articles.data');
    }

    /**
     * As JSON, which is how the panel sends a page.
     *
     * @param  array<string, mixed>  $values
     * @return TestResponse<Response>
     */
    private function start(array $values = []): TestResponse
    {
        return $this->postJson('/admin/articles', ['title' => 'Lilies', 'path' => '/articles/lilies', 'blocks' => [], ...$values]);
    }
}
