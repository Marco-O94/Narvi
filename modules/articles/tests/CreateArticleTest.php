<?php

namespace Narvi\Articles\Tests;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\TranslatePage;
use App\Models\Page;
use App\Models\User;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\Testing\TestResponse;
use Narvi\Articles\Article;
use Narvi\Articles\Author;
use Narvi\Articles\Category;
use Narvi\Articles\CreateArticle;
use Tests\InstallsBlocks;
use Tests\TestCase;

class CreateArticleTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadModule('articles');
        $this->travelTo('2027-03-10 10:00:00');
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
    }

    public function test_an_agent_makes_the_page_and_the_article_in_one_call(): void
    {
        $anna = Author::query()->create(['name' => 'Anna']);
        $category = Category::query()->create(['name' => 'Garden', 'slug' => 'garden']);
        $sent = [
            'title' => 'Spring roses', 'description' => 'How to grow them.', 'author_id' => $anna->id, 'categories' => [$category->id], 'published_on' => '2027-03-01',
            'sources' => [['title' => 'Water in gardens', 'url' => 'https://example.com/water']],
            'blocks' => [(object) ['type' => 'core/heading', 'props' => (object) ['text' => 'Spring roses', 'level' => 1]]],
        ];

        $this->create([...$sent, 'dry_run' => true])->assertOk()->assertStructuredContentPaths(['dry_run' => true, 'page.id' => null, 'page.path' => '/articles/spring-roses', 'article.page_id' => null, 'article.author.name' => 'Anna', 'article.path' => '/articles/spring-roses']);
        $this->assertSame([0, 0], [Page::query()->count(), Article::query()->count()]);

        $answer = $this->create($sent)->assertOk();
        $page = Page::query()->sole();
        $article = Article::query()->sole();
        $answer->assertStructuredContentPaths([
            'action' => 'create', 'revision' => 1, 'page.id' => $page->id, 'page.status' => 'draft', 'publishable' => true,
            'article.page_id' => $page->id, 'article.revision' => $article->revision, 'article.categories.0.name' => 'Garden',
        ]);
        $this->assertSame(['/articles/spring-roses', 'How to grow them.', null, 'core/section'], [$page->path, $page->description, $page->published_at, $page->blocks[0]->type]);
        $this->assertSame([$page->id, $anna->id, '2027-03-01'], [$article->page_id, $article->author_id, $article->published_on]);
        $this->assertCount(1, $article->sources);

        // The path is taken now.
        $this->create($sent)->assertHasErrors()->assertStructuredContentPath('violations.0.path', '/path');
        $this->assertSame([1, 1], [Page::query()->count(), Article::query()->count()]);
    }

    public function test_either_both_are_saved_or_neither(): void
    {
        $refused = fn (array $arguments, string $path) => $this->create(['title' => 'Roses', ...$arguments])->assertHasErrors()->assertStructuredContentPath('violations.0.path', $path);
        $composite = (object) ['block' => json_decode(self::composite('site/title')['block.json'])];
        $use = [(object) ['type' => 'site/title', 'props' => (object) ['text' => 'Roses']]];

        $refused(['author_id' => 999], '/author_id');
        $refused(['blocks' => 'no'], '');
        $refused(['titel' => 'Roses'], '/titel');
        // Known only once the page is written, and the blocks installed with it go too.
        $refused(['published_on' => '2027-03-01', 'updated_on' => '2027-02-01', 'blocks' => $use, 'composites' => [$composite]], '/updated_on');
        $refused(['updated_on' => '2027-02-01', 'dry_run' => true], '/updated_on');

        $this->assertSame([0, 0, []], [Page::query()->count(), Article::query()->count(), $this->installedFiles()]);

        $this->create(['title' => 'Roses', 'blocks' => $use, 'composites' => [$composite]])->assertOk();
        $this->assertCount(2, $this->installedFiles());
    }

    public function test_the_path_follows_the_title_and_the_language(): void
    {
        $path = fn (array $arguments) => $this->create([...$arguments, 'dry_run' => true]);

        $path(['title' => 'Città d’arte', 'language' => 'it'])->assertStructuredContentPaths(['page.path' => '/it/articles/citta-d-arte', 'page.language' => 'it']);
        $path(['title' => str_repeat('a', 199).' b'])->assertStructuredContentPath('page.path', '/articles/'.str_repeat('a', 199));
        $path(['title' => 'Roses', 'path' => '/guides/roses'])->assertStructuredContentPath('page.path', '/guides/roses');
        $path(['title' => '???'])->assertHasErrors()->assertStructuredContentPath('violations.0.path', '/path')->assertSee('No path can be made from this title');
        $path(['title' => '???', 'noindex' => 'no', 'blocks' => 'no'])->assertStructuredContentPath('violations.0.message', fn (string $message): bool => str_starts_with($message, 'No path can be made'))
            ->assertStructuredContentPath('violations.1.path', '/noindex')->assertStructuredContentPath('violations.2.path', '');
        $path(['title' => 'Roses', 'language' => 'fr'])->assertHasErrors()->assertStructuredContentPath('violations.0.path', '/language');
    }

    public function test_the_translation_of_an_article_is_one_too(): void
    {
        $anna = Author::query()->create(['name' => 'Anna']);
        $berta = Author::query()->create(['name' => 'Berta']);
        $category = Category::query()->create(['name' => 'Garden', 'slug' => 'garden']);
        $page = Page::factory()->create(['path' => '/articles/roses']);
        Article::write($page, ['author_id' => $anna->id, 'reviewer_id' => $berta->id, 'reviewed_on' => '2027-03-02', 'categories' => [$category->id], 'sources' => [['title' => 'A', 'url' => 'https://example.com']]], 0);

        NarviServer::tool(TranslatePage::class, ['id' => $page->id, 'language' => 'it', 'dry_run' => true])->assertOk();
        $this->assertDatabaseCount('articles', 1);
        NarviServer::tool(TranslatePage::class, ['id' => $page->id, 'language' => 'it'])->assertOk();

        $article = Article::query()->findOrFail(Page::query()->where('language', 'it')->sole()->id);
        // Nobody reviewed the translation, and its day is that on which it becomes public.
        $this->assertSame([$anna->id, null, null, [$category->id], 1], [$article->author_id, $article->reviewer_id, $article->published_on, $article->categories->modelKeys(), count($article->sources)]);
    }

    public function test_a_token_that_only_reads_creates_no_article_and_one_that_writes_installs_no_block(): void
    {
        $user = User::factory()->create();
        $call = fn (array $scopes, array $arguments) => $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'create_article', 'arguments' => ['title' => 'Roses', 'blocks' => [], ...$arguments]]], ['Authorization' => 'Bearer '.$user->createToken('Agent', $scopes)->plainTextToken]);

        $call(['read'], [])->assertJsonPath('result.structuredContent.violations.0.rule', 'forbidden');
        $this->app->make('auth')->forgetGuards();
        $call(['read', 'write'], ['composites' => [['block' => ['type' => 'site/title']]]])->assertJsonPath('result.structuredContent.violations.0.rule', 'forbidden');
        $this->assertDatabaseCount('pages', 0);
        $call(['read', 'write'], [])->assertJsonPath('result.structuredContent.ok', true);
        $this->assertDatabaseCount('articles', 1);
    }

    public function test_where_a_person_publishes_an_agent_still_writes_drafts(): void
    {
        Site::current()->save(['person_publishes' => true]);

        $this->create(['title' => 'Roses'])->assertOk();
        $this->assertDatabaseCount('articles', 1);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function create(array $arguments): TestResponse
    {
        return NarviServer::tool(CreateArticle::class, ['blocks' => [], ...$arguments]);
    }
}
