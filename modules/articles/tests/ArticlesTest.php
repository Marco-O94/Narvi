<?php

namespace Narvi\Articles\Tests;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\TranslatePage;
use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Mcp\Server\Testing\TestResponse;
use Laravel\Mcp\Server\Tool;
use Narvi\Articles\Article;
use Narvi\Articles\Author;
use Narvi\Articles\Category;
use Narvi\Articles\ListArticles;
use Narvi\Articles\ListAuthors;
use Narvi\Articles\ListCategories;
use Narvi\Articles\SaveArticle;
use Narvi\Articles\SaveAuthor;
use Narvi\Articles\SaveCategory;
use Narvi\Seo\Audit;
use Tests\TestCase;

class ArticlesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadModule('articles');
        $this->travelTo('2027-03-10 10:00:00');
    }

    public function test_a_person_writes_what_an_article_says_of_itself(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->create(['path' => '/roses', 'published_at' => '2027-03-01 09:00:00']);
        $row = $page->fresh()->getAttributes();
        [$anna, $berta] = [self::author('Anna'), self::author('Berta')];
        $category = Category::query()->create(['name' => 'Garden', 'slug' => 'garden']);
        $sent = [
            'revision' => 0, 'author_id' => $anna->id, 'published_on' => '', 'updated_on' => '2027-03-05', 'reviewer_id' => $berta->id, 'reviewed_on' => '2027-02-27',
            'sources' => [['title' => 'Water in gardens', 'url' => 'https://example.com/water']], 'categories' => [$category->id],
        ];

        $this->from("/admin/pages/$page->id/edit")->put("/admin/articles/pages/$page->id", $sent)->assertSessionHasNoErrors()->assertRedirect("/admin/pages/$page->id/edit");

        $revision = Article::query()->sole()->revision;
        $this->get("/admin/pages/$page->id/edit")->assertInertia(fn (Assert $inertia) => $inertia
            ->where('moduleParts.0.name', 'articles/article')
            ->where('moduleParts.0.props.article', ['page_id' => $page->id, ...$sent, 'published_on' => '2027-03-01', 'template' => 'custom', 'revision' => $revision])
            ->where('moduleParts.0.props.authors', [['id' => $anna->id, 'name' => 'Anna', 'picture' => null], ['id' => $berta->id, 'name' => 'Berta', 'picture' => null]]));
        // The page is as it was: its history, its revision and what the machine says of it.
        $this->assertSame($row, $page->fresh()->getAttributes());

        // Moving a block, or any other save of the page, changes no day.
        $this->travelTo('2027-04-01 10:00:00');
        $page->update(['blocks' => []]);
        $this->assertSame('2027-03-05', Article::query()->findOrFail($page->id)->updated_on);

        $this->put("/admin/articles/pages/$page->id", [...$sent, 'updated_on' => '2027-03-06'])->assertSessionHasErrors('revision');
        $this->delete("/admin/articles/pages/$page->id", ['revision' => $revision])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('articles', 0);
        $this->assertDatabaseCount('article_category_page', 0);
        $this->assertModelExists($page);

        // What was read of the first article does not fit the next one of the same page.
        $this->put("/admin/articles/pages/$page->id", $sent)->assertSessionHasNoErrors();
        $this->put("/admin/articles/pages/$page->id", [...$sent, 'revision' => $revision, 'author_id' => null])->assertSessionHasErrors('revision');
    }

    public function test_what_contradicts_itself_is_refused(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->create(['path' => '/roses', 'published_at' => '2027-03-01 09:00:00']);
        $anna = self::author('Anna');

        foreach ([
            'updated_on' => ['updated_on' => '2027-02-01'],
            'published_on' => ['published_on' => '2027-03-20'],
            'reviewer_id' => ['author_id' => $anna->id, 'reviewer_id' => $anna->id, 'reviewed_on' => '2027-03-02'],
            'reviewed_on' => ['reviewer_id' => $anna->id],
            'sources.0.url' => ['sources' => [['title' => 'A script', 'url' => 'javascript:alert(1)']]],
            'categories.0' => ['categories' => [999]],
        ] as $field => $values) {
            $this->put("/admin/articles/pages/$page->id", ['revision' => 0, ...$values])->assertSessionHasErrors($field);
        }

        $this->put("/admin/articles/pages/$page->id", ['revision' => 0, 'reviewed_on' => '2027-03-02'])->assertSessionHasErrors('reviewer_id');
        $this->assertDatabaseCount('articles', 0);
    }

    public function test_the_day_of_publication_is_filled_once(): void
    {
        $page = Page::factory()->create(['path' => '/roses', 'published_at' => null]);
        Article::write($page, [], 0);
        $this->assertNull(Article::query()->findOrFail($page->id)->published_on);

        $page->update(['published_at' => now()]);
        $this->travelTo('2027-06-01 10:00:00');
        $page->update(['published_at' => null]);
        $page->update(['published_at' => now()]);

        $this->assertSame('2027-03-10', Article::query()->findOrFail($page->id)->published_on);
    }

    public function test_an_article_published_while_the_module_was_off_has_its_day(): void
    {
        $page = Page::factory()->create(['path' => '/roses', 'published_at' => null]);
        Article::write($page, [], 0);
        // As with the module off, whose provider listens to nothing.
        Page::withoutEvents(fn () => $page->update(['published_at' => now()]));
        $this->assertDatabaseHas('articles', ['page_id' => $page->id, 'published_on' => null]);
        $this->assertSame('2027-03-10', Article::query()->findOrFail($page->id)->published_on);

        $this->travelTo('2027-06-01 10:00:00');
        $page->update(['published_at' => null]);
        $page->update(['published_at' => now()]);
        $this->assertDatabaseHas('articles', ['page_id' => $page->id, 'published_on' => '2027-03-10']);
    }

    public function test_a_translation_is_an_article_by_the_same_author_that_nobody_reviewed(): void
    {
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
        $page = Page::factory()->create(['path' => '/roses', 'published_at' => '2027-03-01 09:00:00']);
        [$anna, $berta] = [self::author('Anna'), self::author('Berta')];
        Article::write($page, ['author_id' => $anna->id, 'reviewer_id' => $berta->id, 'reviewed_on' => '2027-03-02', 'sources' => [['title' => 'A', 'url' => 'https://example.com']]], 0);

        $copy = $page->translation('it');
        $copy->save();

        $article = Article::query()->findOrFail($copy->id);
        $this->assertSame([$anna->id, null, null, null], [$article->author_id, $article->reviewer_id, $article->reviewed_on, $article->published_on]);
        $this->assertCount(1, $article->sources);

        // A page on its own, and the translation of one that is not an article.
        Page::factory()->create(['path' => '/plain'])->translation('it')->save();
        $this->assertDatabaseCount('articles', 2);
    }

    public function test_a_translation_continues_the_version_it_starts_from_and_not_another_of_the_group(): void
    {
        Site::current()->save(['languages' => (object) ['it' => (object) [], 'de' => (object) [], 'fr' => (object) []]]);
        $english = Page::factory()->create(['path' => '/roses']);
        $italian = Page::factory()->create(['path' => '/it/rose', 'language' => 'it', 'translation_group' => $english->group()]);
        [$anna, $berta] = [self::author('Anna'), self::author('Berta')];
        Article::write($english, ['author_id' => $anna->id], 0);
        Article::write($italian, ['author_id' => $berta->id], 0);

        $this->tool(TranslatePage::class, ['id' => $italian->id, 'language' => 'de'])->assertOk();
        $this->assertSame($berta->id, Article::query()->findOrFail(Page::query()->where('language', 'de')->sole()->id)->author_id);

        // One that is no longer an article starts none, although the other version is.
        Article::query()->findOrFail($italian->id)->delete();
        $this->tool(TranslatePage::class, ['id' => $italian->id, 'language' => 'fr'])->assertOk();
        $this->assertDatabaseMissing('articles', ['page_id' => Page::query()->where('language', 'fr')->sole()->id]);
    }

    public function test_the_article_goes_with_its_page(): void
    {
        $page = Page::factory()->create(['path' => '/roses']);
        Article::write($page, [], 0);

        $page->delete();
        $this->tool(ListArticles::class)->assertStructuredContent(['articles' => [], 'total' => 0, 'page' => 1, 'next_page' => null]);
        $page->restore();
        $this->assertDatabaseCount('articles', 1);
        $page->forceDelete();
        $this->assertDatabaseCount('articles', 0);
    }

    public function test_a_person_manages_the_authors(): void
    {
        $this->actingAs(User::factory()->create());
        Media::query()->create(['name' => 'anna-rossi.jpg', 'path' => 'media/anna-rossi.jpg', 'alt' => '', 'mime_type' => 'image/jpeg', 'size' => 1, 'width' => 400, 'height' => 400]);
        $about = Page::factory()->create(['path' => '/team/anna']);
        $sent = [
            'kind' => 'person', 'name' => 'Anna Rossi', 'role' => 'Head gardener', 'about' => "Twenty years of roses.\nAnd a garden.", 'qualifications' => ['Degree in agronomy'],
            'subjects' => ['Roses'], 'picture' => '/storage/media/anna-rossi.jpg', 'profiles' => ['https://example.com/anna'], 'page' => '/team/anna',
        ];

        $this->post('/admin/articles/authors', $sent)->assertSessionHasNoErrors()->assertRedirect('/admin/articles/authors');

        $anna = Author::query()->sole();
        $this->assertSame($about->id, $anna->page_id);
        $this->get('/admin/articles/authors')->assertInertia(fn (Assert $inertia) => $inertia->component('modules/articles/authors')->where('authors.data.0.name', 'Anna Rossi')->where('authors.data.0.articles', 0)->where('authors.data.0.missing', []));
        $this->get('/admin/articles/authors/create')->assertOk();
        $this->get("/admin/articles/authors/$anna->id")->assertInertia(fn (Assert $inertia) => $inertia->where('author', ['id' => $anna->id, ...$sent, 'revision' => 1])->where('articles', 0));

        $picture = Media::query()->sole();
        $this->delete("/admin/media/$picture->id")->assertSessionHasErrors(['usages/0' => 'The author "Anna Rossi" uses this image.'])->assertInertiaFlash('usedAt', ['usages/0' => "/admin/articles/authors/$anna->id"]);
        $this->assertModelExists($picture);

        $this->put("/admin/articles/authors/$anna->id", [...$sent, 'revision' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, $anna->refresh()->revision, 'Nothing changed.');
        $this->put("/admin/articles/authors/$anna->id", [...$sent, 'role' => 'Botanist', 'revision' => 1])->assertSessionHasNoErrors();
        $this->put("/admin/articles/authors/$anna->id", [...$sent, 'role' => 'Cook', 'revision' => 1])->assertSessionHasErrors('revision');
        $this->assertSame(['Botanist', 2], [$anna->refresh()->role, $anna->revision]);

        foreach (['name' => '', 'picture' => 'https://example.com/a.jpg', 'page' => '/nowhere', 'kind' => 'robot'] as $field => $value) {
            $this->post('/admin/articles/authors', [...$sent, $field => $value])->assertSessionHasErrors($field);
        }

        $this->post('/admin/articles/authors', [...$sent, 'profiles' => ['javascript:alert(1)']])->assertSessionHasErrors(['profiles.0' => 'Each address must start with https://.']);
    }

    public function test_the_page_of_an_author_stays_theirs_while_it_is_in_the_trash(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->create(['path' => '/team/anna']);
        $anna = self::author('Anna', $page);
        $page->delete();

        $this->put("/admin/articles/authors/$anna->id", ['revision' => 1, 'kind' => 'person', 'name' => 'Anna', 'role' => 'Gardener', 'page' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['Gardener', $page->id], [$anna->refresh()->role, $anna->page_id]);

        // Once it is back, to empty the field is to remove it.
        $page->restore();
        $this->put("/admin/articles/authors/$anna->id", ['revision' => 2, 'kind' => 'person', 'name' => 'Anna', 'page' => ''])->assertSessionHasNoErrors();
        $this->assertNull($anna->refresh()->page_id);
    }

    public function test_an_author_that_an_article_names_is_not_deleted(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->create(['path' => '/roses', 'published_at' => null]);
        $anna = self::author('Anna');
        Article::write($page, ['reviewer_id' => $anna->id, 'reviewed_on' => '2027-03-02'], 0);

        $this->get('/admin/articles/authors')->assertInertia(fn (Assert $inertia) => $inertia->where('authors.data.0.articles', 1)->where('authors.data.0.missing', ['picture', 'role', 'about']));
        $this->delete("/admin/articles/authors/$anna->id")->assertSessionHasErrors('author');
        $page->delete();
        $this->get('/admin/articles/authors')->assertInertia(fn (Assert $inertia) => $inertia->where('authors.data.0.articles', 0));
        $this->delete("/admin/articles/authors/$anna->id")->assertSessionHasNoErrors();

        $this->assertModelMissing($anna);
        $this->assertDatabaseHas('articles', ['page_id' => $page->id, 'reviewer_id' => null, 'reviewed_on' => null]);
    }

    public function test_a_person_manages_the_categories(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post('/admin/articles/categories', ['name' => 'Città d’arte', 'slug' => ''])->assertSessionHasNoErrors();
        $this->post('/admin/articles/categories', ['name' => 'Citta darte', 'slug' => ''])->assertSessionHasErrors('slug');
        $this->post('/admin/articles/categories', ['name' => '???', 'slug' => ''])->assertSessionHasErrors('slug');
        $category = Category::query()->sole();
        $this->assertSame('citta-darte', $category->slug);
        Article::write(Page::factory()->create(['path' => '/rome']), ['categories' => [$category->id]], 0);

        $this->put("/admin/articles/categories/$category->id", ['name' => 'Cities', 'slug' => 'citta-darte', 'revision' => 1])->assertSessionHasNoErrors();
        $this->put("/admin/articles/categories/$category->id", ['name' => 'Towns', 'slug' => 'towns', 'revision' => 1])->assertSessionHasErrors('revision');
        $this->get('/admin/articles/categories')->assertInertia(fn (Assert $inertia) => $inertia
            ->where('categories.data.0', ['id' => $category->id, 'name' => 'Cities', 'slug' => 'citta-darte', 'revision' => 2, 'path' => '/articles/category/citta-darte', 'articles' => 1, 'url' => "/admin/articles/categories/$category->id"]));

        $this->delete("/admin/articles/categories/$category->id")->assertSessionHasNoErrors();
        $this->assertDatabaseCount('articles', 1);
    }

    public function test_only_approved_users_reach_the_panel_of_the_module(): void
    {
        $page = Page::factory()->create(['path' => '/roses']);
        $this->get('/admin/articles/authors')->assertRedirect('/login');
        $this->actingAs(User::factory()->unapproved()->create());

        $this->get('/admin/articles/authors')->assertRedirect(route('approval.pending'));
        $this->put("/admin/articles/pages/$page->id", ['revision' => 0]);
        $this->assertDatabaseCount('articles', 0);
    }

    public function test_an_agent_reads_and_writes_the_same(): void
    {
        $page = Page::factory()->create(['path' => '/roses', 'title' => 'Roses', 'published_at' => '2027-03-01 09:00:00']);

        $this->tool(SaveAuthor::class, ['name' => 'Anna', 'dry_run' => true])->assertOk()->assertSee('"id":null');
        $this->assertDatabaseCount('article_authors', 0);
        $this->tool(SaveAuthor::class, ['role' => 'Gardener'])->assertHasErrors()->assertSee('/name');
        $this->tool(SaveAuthor::class, ['name' => ' Anna ', 'subjects' => ['Roses']])->assertOk();
        $anna = Author::query()->sole();
        // What is left out stays.
        $this->tool(SaveAuthor::class, ['id' => $anna->id, 'revision' => 1, 'role' => 'Gardener'])->assertOk()->assertStructuredContentPaths(['revision' => 2, 'author.revision' => 2]);
        $this->tool(SaveAuthor::class, ['id' => $anna->id, 'revision' => 1, 'role' => 'Cook'])->assertHasErrors()->assertSee('conflict');
        $this->tool(SaveAuthor::class, ['id' => 999, 'revision' => 1])->assertHasErrors()->assertSee('exists');
        $this->tool(ListAuthors::class, ['search' => 'gard'])->assertStructuredContent(['authors' => [[
            'id' => $anna->id, 'kind' => 'person', 'name' => 'Anna', 'role' => 'Gardener', 'about' => null, 'qualifications' => [], 'subjects' => ['Roses'], 'picture' => null, 'profiles' => [], 'page' => null, 'revision' => 2,
        ]], 'total' => 1, 'page' => 1, 'next_page' => null]);

        $this->tool(SaveCategory::class, ['name' => 'Garden'])->assertOk();
        $category = Category::query()->sole();
        $this->tool(SaveCategory::class, ['id' => $category->id, 'revision' => 1, 'name' => 'Gardens'])->assertOk()->assertStructuredContentPaths(['revision' => 2, 'category.revision' => 2]);
        $this->tool(ListCategories::class)->assertStructuredContent(['categories' => [['id' => $category->id, 'name' => 'Gardens', 'slug' => 'garden', 'revision' => 2, 'articles' => 0]], 'total' => 1, 'page' => 1, 'next_page' => null, 'addresses' => ['en' => ['articles' => '/articles', 'category' => '/articles/category/<slug>', 'feed' => '/articles/feed.xml']]]);

        // Without an author, as the proposal asks.
        $this->tool(SaveArticle::class, ['page_id' => $page->id, 'revision' => 0, 'dry_run' => true])->assertOk();
        $this->assertDatabaseCount('articles', 0);
        $this->tool(SaveArticle::class, ['page_id' => $page->id, 'revision' => 0])->assertOk();
        $first = Article::query()->sole()->revision;
        $this->tool(SaveArticle::class, ['page_id' => $page->id, 'revision' => $first, 'author_id' => $anna->id, 'categories' => [$category->id]])->assertOk()->assertStructuredContentPaths(['revision' => $first + 1, 'article.revision' => $first + 1]);
        $this->tool(SaveArticle::class, ['page_id' => $page->id, 'revision' => $first, 'author_id' => null])->assertHasErrors()->assertSee('conflict');
        $this->tool(SaveArticle::class, ['page_id' => $page->id, 'revision' => $first + 1, 'updated_on' => '2027-02-01'])->assertHasErrors()->assertSee('/updated_on');
        $this->tool(SaveArticle::class, ['page_id' => 999, 'revision' => 0])->assertHasErrors()->assertSee('exists');

        $this->tool(ListArticles::class, ['page_id' => $page->id])->assertStructuredContent(['articles' => [[
            'page_id' => $page->id, 'published_on' => '2027-03-01', 'updated_on' => null, 'reviewed_on' => null, 'sources' => [], 'template' => 'custom', 'categories' => [['id' => $category->id, 'name' => 'Gardens']], 'revision' => $first + 1,
            'title' => 'Roses', 'path' => '/roses', 'status' => 'published', 'author' => ['id' => $anna->id, 'name' => 'Anna'], 'reviewer' => null,
        ]], 'total' => 1, 'page' => 1, 'next_page' => null]);
    }

    public function test_where_a_person_publishes_an_agent_changes_nothing_that_visitors_see(): void
    {
        $public = Page::factory()->create(['path' => '/roses', 'published_at' => '2027-03-01 09:00:00']);
        $draft = Page::factory()->create(['path' => '/tulips', 'published_at' => null]);
        $team = Page::factory()->create(['path' => '/team', 'published_at' => '2027-03-01 09:00:00']);
        [$author, $reviewer, $described, $hidden] = [self::author('Anna'), self::author('Berta'), self::author('Carla', $team), self::author('Dora')];
        [$shown, $unused] = [Category::query()->create(['name' => 'A', 'slug' => 'a']), Category::query()->create(['name' => 'B', 'slug' => 'b'])];
        Article::write($public, ['author_id' => $author->id, 'reviewer_id' => $reviewer->id, 'reviewed_on' => '2027-03-01', 'categories' => [$shown->id]], 0);
        Article::write($draft, ['author_id' => $hidden->id, 'categories' => [$unused->id]], 0);
        Site::current()->save(['person_publishes' => true]);

        foreach ([$author, $reviewer, $described] as $seen) {
            $this->tool(SaveAuthor::class, ['id' => $seen->id, 'revision' => 1, 'role' => 'Doctor'])->assertHasErrors()->assertSee('person');
        }

        $this->tool(SaveCategory::class, ['id' => $shown->id, 'revision' => 1, 'name' => 'C'])->assertHasErrors()->assertSee('person');
        $this->tool(SaveArticle::class, ['page_id' => $public->id, 'revision' => 1, 'author_id' => null])->assertHasErrors()->assertSee('person');
        // A public page about somebody shows them at once, a new author too, and so does a draft with a public version.
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
        $copy = $team->translation('it');
        $copy->save();

        foreach ([['name' => 'Elena', 'page' => '/team'], ['name' => 'Elena', 'page' => ' /team '], ['name' => 'Elena', 'page' => $copy->path], ['id' => $hidden->id, 'revision' => 1, 'page' => '/team']] as $arguments) {
            $this->tool(SaveAuthor::class, $arguments)->assertHasErrors()->assertSee('person');
        }

        $this->assertSame([4, 0], [Author::query()->count(), Author::query()->whereNotNull('role')->count()]);

        $this->tool(SaveAuthor::class, ['id' => $hidden->id, 'revision' => 1, 'role' => 'Gardener'])->assertOk();
        $this->tool(SaveAuthor::class, ['name' => 'Elena', 'page' => '/tulips'])->assertOk();
        $this->tool(SaveCategory::class, ['id' => $unused->id, 'revision' => 1, 'name' => 'C'])->assertOk();
        $this->tool(SaveArticle::class, ['page_id' => $draft->id, 'revision' => Article::query()->findOrFail($draft->id)->revision, 'author_id' => null])->assertOk();
    }

    public function test_the_seo_check_asks_who_wrote_an_article(): void
    {
        // Nobody asks while that module is off, and this one works the same.
        $anonymous = Page::factory()->create(['path' => '/roses', 'published_at' => '2027-03-01 09:00:00']);
        $signed = Page::factory()->create(['path' => '/tulips', 'published_at' => '2027-03-01 09:00:00']);
        $draft = Page::factory()->create(['path' => '/lilies', 'published_at' => null]);
        Article::write($anonymous, [], 0);
        Article::write($signed, ['author_id' => self::author('Anna')->id], 0);
        Article::write($draft, [], 0);
        $this->loadModule('seo');

        $found = array_values(array_filter(app(Audit::class)->run(), fn (array $finding): bool => $finding['rule'] === 'author'));

        $this->assertSame([[$anonymous->id, 'page /roses', true]], array_map(fn (array $finding): array => [$finding['page_id'], $finding['file'], $finding['question']], $found));
    }

    private static function author(string $name, ?Page $page = null): Author
    {
        return Author::query()->create(['name' => $name, 'page_id' => $page?->id])->refresh();
    }

    /**
     * @param  class-string<Tool>  $tool
     * @param  array<string, mixed>  $arguments
     */
    private function tool(string $tool, array $arguments = []): TestResponse
    {
        return NarviServer::tool($tool, $arguments);
    }
}
