<?php

namespace Narvi\Articles\Tests;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\GetPage;
use App\Mcp\Tools\SavePage;
use App\Mcp\Tools\TranslatePage;
use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use App\ModuleSwitch;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Articles\Article;
use Narvi\Articles\Author;
use Narvi\Articles\CreateArticle;
use Narvi\Articles\SaveArticle;
use Narvi\Articles\Template;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Pages\PageValidator;
use Narvi\Seo\Audit;
use PHPUnit\Framework\Attributes\TestWith;
use stdClass;
use Tests\TestCase;

class TemplateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadModule('articles');
        $this->travelTo('2027-03-10 10:00:00');
        Site::current()->save(['language' => 'en', 'languages' => (object) ['it' => (object) []]]);
    }

    public function test_an_article_from_before_shows_only_its_own_blocks(): void
    {
        $page = $this->page('/roses');
        // As the previous release writes one.
        DB::table('articles')->insert(['page_id' => $page->id, 'published_on' => '2027-03-01']);

        $this->assertSame('custom', Article::query()->sole()->template);
        $this->assertSame(['core/text'], $this->types('/roses'));
        $this->get('/roses')->assertDontSee('article:published_time');
    }

    #[TestWith(['en', 'By', 'Sources'])]
    #[TestWith(['it', 'Di', 'Fonti'])]
    #[TestWith(['de', 'By', 'Sources'])]
    public function test_the_template_of_a_site_that_saved_none_speaks_the_language_of_the_page(string $language, string $by, string $sources): void
    {
        $blocks = Template::blocks($language);

        $this->assertSame([], app(PageValidator::class)->checkTemplate($blocks));
        $this->assertSame([$by, $sources], [$blocks[0]->children[2]->props->authorLabel, $blocks[2]->children[0]->props->title]);
    }

    public function test_the_template_shows_what_the_article_says_to_people_and_to_machines(): void
    {
        $image = Media::query()->create(['path' => 'media/rose.jpg', 'name' => 'rose.jpg', 'mime_type' => 'image/jpeg', 'size' => 1, 'width' => 1200, 'height' => 630, 'alt' => 'A red rose']);
        $page = $this->article('/roses', ['author_id' => Author::query()->create(['name' => 'Anna', 'picture' => '/storage/media/face.jpg'])->id, 'published_on' => '2027-03-01', 'sources' => [['title' => 'Water', 'url' => 'https://example.org/water']]], ['share_image' => $image->src()]);

        // Without categories there is no line for them, and no band without anything in it.
        $response = $this->get('/roses')->assertOk()->assertSee('article:published_time');
        $response->assertInertia(fn (Assert $inertia) => $inertia
            // Not the small picture of the author, which comes first.
            ->where('blocks.0.children.2.data.picture', '/storage/media/face.jpg')
            ->where('lead', $image->src())
            ->where('blocks.0.children.1.data', ['level' => 1, 'text' => 'Roses'])
            ->where('blocks.0.children.3.data', ['src' => $image->src(), 'alt' => 'A red rose'])
            ->where('blocks.1.type', 'core/text')
            ->where('blocks.2.children.0.data.sources.0.title', 'Water'));
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', (string) $response->getContent(), $json);
        $article = array_find(json_decode($json[1] ?? '', true)['@graph'], fn (array $node): bool => $node['@type'] === 'Article');
        $this->assertSame(['Anna', '2027-03-01', 'Water'], [$article['author']['name'], $article['datePublished'], $article['citation'][0]['name']]);
        $this->assertSame(Site::url($image->src()), $article['image']);

        $markdown = (string) $this->get('/roses.md')->assertOk()->getContent();
        $this->assertStringStartsWith('# Roses', $markdown);
        $this->assertSame(1, substr_count($markdown, '# Roses'));

        // An article without anything to show at the end has no band there.
        Article::query()->sole()->update(['author_id' => null, 'sources' => []]);
        $this->get('/roses')->assertInertia(fn (Assert $inertia) => $inertia->has('blocks', 2));
        // The page stores only its content.
        $this->assertEquals([self::text()], $page->refresh()->blocks);
    }

    public function test_one_save_changes_every_article_that_uses_the_template(): void
    {
        $this->article('/roses');
        $this->article('/tulips');
        $this->article('/own', ['template' => 'custom']);
        $this->article('/blank', page: ['layout' => 'blank']);

        Site::current()->save(['templates' => (object) [Template::NAME => [
            (object) ['id' => 'content', 'type' => 'core/page-content', 'version' => 1, 'props' => new stdClass, 'children' => []],
            (object) ['id' => 'title', 'type' => 'articles/title', 'version' => 1, 'props' => new stdClass, 'children' => []],
        ]]]);

        $this->assertSame([['core/text', 'articles/title'], ['core/text', 'articles/title'], ['core/text'], ['core/text']], array_map($this->types(...), ['/roses', '/tulips', '/own', '/blank']));
    }

    public function test_an_agent_makes_an_article_inside_the_template(): void
    {
        $create = fn (string $title, array $more = []) => NarviServer::tool(CreateArticle::class, ['title' => $title, 'blocks' => [(object) ['type' => 'core/heading', 'props' => (object) ['text' => $title, 'level' => 1]]], ...$more])->assertOk();

        $create('Roses', ['dry_run' => true])->assertStructuredContentPaths(['article.template' => 'default', 'warnings.0.rule' => 'heading']);
        $create('Roses')->assertStructuredContentPaths(['article.template' => 'default', 'warnings.0.rule' => 'heading']);
        $create('Tulips', ['template' => 'custom'])->assertStructuredContentPaths(['article.template' => 'custom', 'warnings' => []]);
        $create('Lilies', ['layout' => 'blank'])->assertStructuredContentPaths(['article.template' => 'custom', 'warnings' => []]);
        NarviServer::tool(CreateArticle::class, ['title' => 'Daisies', 'blocks' => [], 'template' => 'site'])->assertHasErrors()->assertSee('/template');

        $roses = Page::query()->where('title', 'Roses')->sole();
        NarviServer::tool(GetPage::class, ['id' => $roses->id])->assertStructuredContentPaths(['template' => Template::NAME]);
        NarviServer::tool(SavePage::class, ['id' => $roses->id, 'revision' => 1, 'path' => $roses->path, 'title' => 'Roses', 'blocks' => $roses->blocks])->assertOk()->assertStructuredContentPaths(['warnings.0.rule' => 'heading']);
    }

    public function test_a_page_that_becomes_an_article_keeps_its_look_until_somebody_chooses(): void
    {
        $page = $this->page('/roses', ['blocks' => [self::heading()]]);
        $save = fn (array $sent) => NarviServer::tool(SaveArticle::class, ['page_id' => $page->id, 'revision' => Article::query()->find($page->id)->revision ?? 0, ...$sent])->assertOk();

        $save([])->assertStructuredContentPaths(['article.template' => 'custom', 'warnings' => []]);
        $save(['template' => 'default', 'dry_run' => true])->assertStructuredContentPaths(['article.template' => 'default', 'warnings.0.rule' => 'heading']);
        $this->assertSame(['core/heading'], $this->types('/roses'));
        $save(['template' => 'default'])->assertStructuredContentPaths(['warnings.0.rule' => 'heading']);
        $this->assertCount(2, $this->types('/roses'));

        $save(['template' => 'custom', 'dry_run' => true])->assertStructuredContentPaths(['warnings' => []]);

        // Without the template nothing of this one says its title.
        $page->update(['blocks' => [self::text()]]);
        $save(['template' => 'custom', 'dry_run' => true])->assertStructuredContentPaths(['warnings.0.rule' => 'heading', 'warnings.0.path' => '']);

        // What visitors see is for a person where a person publishes.
        Site::current()->save(['person_publishes' => true]);
        NarviServer::tool(SaveArticle::class, ['page_id' => $page->id, 'revision' => Article::query()->sole()->revision, 'template' => 'custom'])->assertHasErrors()->assertSee('person');
    }

    public function test_a_translation_keeps_the_choice(): void
    {
        $page = $this->article('/roses', page: ['blocks' => [self::heading()]]);

        NarviServer::tool(TranslatePage::class, ['id' => $page->id, 'language' => 'it', 'title' => 'Rose', 'dry_run' => true])->assertOk()->assertStructuredContentPaths(['warnings.0.rule' => 'heading']);
        NarviServer::tool(TranslatePage::class, ['id' => $page->id, 'language' => 'it', 'title' => 'Rose'])->assertOk();

        $copy = Page::query()->where('language', 'it')->sole();
        $this->assertSame('default', Article::query()->findOrFail($copy->id)->template);
        $copy->update(['published_at' => now()]);
        $this->assertSame('Pubblicato il', $this->get($copy->path)->inertiaProps('blocks.0.children.2.data.facts.0.label'));
    }

    public function test_a_saved_template_keeps_the_words_of_the_module_in_the_other_languages(): void
    {
        $this->article('/it/rose', ['published_on' => '2027-03-01', 'sources' => [['title' => 'Acqua', 'url' => 'https://example.org/water']]], ['language' => 'it']);

        foreach ([[], [Template::NAME => Template::blocks('en')]] as $templates) {
            Site::current()->save(['templates' => (object) $templates]);

            $this->get('/it/rose')->assertInertia(fn (Assert $inertia) => $inertia
                ->where('blocks.0.children.2.data.facts.0.label', 'Pubblicato il')
                ->where('blocks.2.children.0.props.title', 'Fonti'));
        }
    }

    public function test_a_proposed_version_is_shown_inside_the_template(): void
    {
        $page = $this->article('/roses');
        NarviServer::tool(SavePage::class, ['id' => $page->id, 'revision' => 1, 'path' => '/roses', 'title' => 'New roses', 'blocks' => [self::text()], 'propose' => true])->assertOk();

        $this->actingAs(User::factory()->create())->get("/admin/pages/$page->id/proposal/preview")->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia->where('blocks.0.children.1.data.text', 'New roses'));
    }

    public function test_a_person_chooses_in_the_panel(): void
    {
        $this->actingAs(User::factory()->create());
        $this->postJson('/admin/articles', ['title' => 'Roses', 'language' => 'en', 'path' => '/roses', 'blocks' => []])->assertSessionHasNoErrors();
        $article = Article::query()->sole();
        $this->assertSame('default', $article->template);

        $edit = "/admin/pages/$article->page_id/edit";
        $this->get($edit)->assertInertia(fn (Assert $inertia) => $inertia->where('moduleParts.0.props.article.template', 'default')->where('moduleParts.0.props.templateUrl', null)->has('frame.template.before', 1));
        $this->put("/admin/articles/pages/$article->page_id", ['revision' => $article->revision, 'template' => 'mine'])->assertSessionHasErrors('template');
        $this->put("/admin/articles/pages/$article->page_id", ['revision' => $article->revision, 'template' => 'custom'])->assertSessionHasNoErrors();
        $this->get($edit)->assertInertia(fn (Assert $inertia) => $inertia->where('frame.template', null));
        $this->get('/admin/articles/template')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())->get('/admin/articles/template')->assertRedirect('/admin/site/templates/articles/article');
        $this->get('/admin/site/templates/articles/article')->assertInertia(fn (Assert $inertia) => $inertia->where('part.template.back', ['href' => '/admin/articles', 'title' => 'Articles'])->has('part.blocks', 3));
    }

    public function test_the_seo_check_reads_the_title_of_the_template(): void
    {
        $this->loadModule('seo');
        $this->article('/roses');
        $this->article('/own', ['template' => 'custom']);
        $headings = fn (): array => array_column(array_filter(app(Audit::class)->run(), fn (array $finding): bool => $finding['rule'] === 'heading'), 'file');

        $this->assertSame(['page /own'], $headings());
    }

    public function test_the_seo_check_reads_a_template_only_around_the_pages_inside_it(): void
    {
        $this->loadModule('seo');
        $block = fn (string $type, array $props = []): stdClass => (object) ['id' => uniqid('b'), 'type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => []];
        $about = $this->page('/about', ['blocks' => [self::heading()]]);
        $this->page('/it/chi', ['language' => 'it', 'translation_group' => (string) $about->id, 'blocks' => [self::heading()]]);
        Site::current()->save([
            'footer' => [$block('core/button', ['label' => 'About', 'href' => '/about'])],
            // With a footer of its own, nothing leads to the version in Italian.
            'languages' => (object) ['it' => (object) ['footer' => []]],
            'templates' => (object) [Template::NAME => [$block('articles/title'), $block('core/language-switch'), $block('core/button', ['label' => 'Gone', 'href' => '/gone']), $block('core/page-content'), $block('core/heading', ['text' => 'Read on', 'level' => 4])]],
        ]);
        $found = fn (string $rule): array => array_values(array_map(fn (array $finding): array => [$finding['file'], $finding['path'], $finding['page_id']], array_filter(app(Audit::class)->run(), fn (array $finding): bool => $finding['rule'] === $rule)));
        $orphan = ['page /it/chi', '', Page::query()->where('path', '/it/chi')->sole()->id];

        $this->assertSame([[], [$orphan]], [$found('link'), $found('orphan')]);

        $this->article('/roses');
        $this->article('/tulips');

        $this->assertSame([['template articles/article', '/2/props/href', null]], $found('link'));
        // Once, where it can be corrected.
        $this->assertSame([['template articles/article', '/4/props/level', null]], $found('heading'));
        // The change of language in the template is not around every page.
        $this->assertContains($orphan, $found('orphan'));
    }

    public function test_the_module_says_what_is_missing_while_it_is_off(): void
    {
        Site::current()->save(['templates' => (object) [Template::NAME => Template::blocks('en')]]);

        // Around no page it is no loss.
        $this->assertSame([], app(ModuleSwitch::class)->usages('articles'));
        $this->article('/roses');
        $this->article('/own', ['template' => 'custom']);

        // Also inside the one that no site saved.
        foreach ([Site::current()->templates, new stdClass] as $templates) {
            Site::current()->save(['templates' => $templates]);
            $this->assertSame(['page /roses'], app(ModuleSwitch::class)->usages('articles'));
        }

        $this->assertCount(1, app(Modules::class)->turningOff['articles']['says']['notes'] ?? []);
    }

    /**
     * @return list<string> the types of the blocks at the top level that visitors get
     */
    private function types(string $path): array
    {
        return array_column($this->get($path)->assertOk()->inertiaProps('blocks'), 'type');
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $page
     */
    private function article(string $path, array $values = [], array $page = []): Page
    {
        $page = $this->page($path, $page);
        Article::write($page, ['template' => 'default', ...$values], 0);

        return $page;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function page(string $path, array $values = []): Page
    {
        return Page::factory()->create(['path' => $path, 'title' => 'Roses', 'published_at' => '2027-03-01 09:00:00', 'noindex' => false, 'share_image' => null, 'blocks' => [self::text()], ...$values]);
    }

    private static function text(): stdClass
    {
        return (object) ['id' => 'text', 'type' => 'core/text', 'version' => 1, 'props' => (object) ['text' => 'Prune them in March.'], 'children' => []];
    }

    private static function heading(): stdClass
    {
        return (object) ['id' => 'heading', 'type' => 'core/heading', 'version' => 1, 'props' => (object) ['text' => 'Roses', 'level' => 1], 'children' => []];
    }
}
