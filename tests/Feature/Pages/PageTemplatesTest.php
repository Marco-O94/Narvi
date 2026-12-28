<?php

namespace Tests\Feature\Pages;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\GetPage;
use App\Mcp\Tools\GetSite;
use App\Mcp\Tools\RestoreSiteRevision;
use App\Mcp\Tools\SavePage;
use App\Mcp\Tools\SaveSite;
use App\MediaUses;
use App\Models\Media;
use App\Models\Page;
use App\Models\Revision;
use App\Models\User;
use App\PublicPage;
use App\RevisionConflict;
use App\Site;
use App\SiteFrame;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\Fluent\AssertableJson;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Mcp\Server\Testing\TestResponse;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Pages\PageValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use stdClass;
use Tests\TestCase;

/**
 * The template of a module around the content of some pages. The module "demo" is only here: it puts one around the pages whose title starts with "Story".
 */
class PageTemplatesTest extends TestCase
{
    use RefreshDatabase;

    /** @var (Closure(array<int, Page>): array<int, Page>)|null */
    private ?Closure $wears = null;

    protected function setUp(): void
    {
        parent::setUp();

        app(Modules::class)->pageTemplate(
            'demo', 'story', 'Template of the stories', 'dashboard',
            fn (string $language): array => [self::section('top', [self::heading('title', "Built in $language")]), self::block('content', 'core/page-content')],
            fn (array $pages): array => ($this->wears ?? fn (array $pages): array => array_filter($pages, fn (Page $page): bool => str_starts_with((string) $page->title, 'Story')))($pages),
            fn (): ?Page => Page::query()->where('title', 'Story')->first(),
        );
    }

    public function test_a_page_is_shown_inside_its_template(): void
    {
        $page = $this->page('/story');
        $this->page('/other', ['title' => 'Other']);

        // Until somebody saves one, the module gives it, in the language of the page.
        $this->assertSame(['Built in en', 'Content'], $this->shown('/story'));
        $this->assertSame(['Content'], $this->shown('/other'));

        $this->template([self::section('top', [self::heading('title', 'Above')]), self::block('content', 'core/page-content'), self::section('end', [self::heading('last', 'Below', 2)])]);

        $this->assertSame(['Above', 'Content', 'Below'], $this->shown('/story'));
        $this->assertSame("# Above\n\n## Content\n\n## Below\n", app(PublicPage::class)->markdown($page)->getContent());
        // The page stores only its content.
        $this->assertEquals([self::section('page', [self::heading('text', 'Content', 2)])], $page->refresh()->blocks);
        $this->assertSame('demo/story', app(SiteFrame::class)->templateOf($page));

        // There the page holds everything.
        $page->update(['layout' => 'blank']);
        $this->assertSame(['Content'], $this->shown('/story'));
    }

    public function test_a_template_and_a_page_with_the_same_ids_do_not_meet(): void
    {
        $window = fn (string $title): array => [
            self::block('open', 'core/button', ['label' => 'Open', 'action' => (object) ['do' => 'open', 'target' => 'window']]),
            self::block('window', 'core/dialog', ['title' => $title], [self::block("text-$title", 'core/text', ['text' => 'Inside.'])]),
        ];
        $this->template([self::section('top', $window('First')), self::block('content', 'core/page-content')]);
        $this->page('/story', ['blocks' => [self::section('top', $window('Second'))]]);

        $sections = $this->get('/story')->assertOk()->inertiaProps('blocks');
        $ids = array_map(fn (array $section): array => [$section['children'][0]['props']['action']['target'], $section['children'][1]['id']], $sections);

        $this->assertSame([['~template/window', '~template/window'], ['window', 'window']], $ids);
    }

    /**
     * @param  list<stdClass>  $blocks
     */
    #[DataProvider('templates')]
    public function test_a_template_has_one_place_for_the_content(array $blocks, bool $isAccepted): void
    {
        $this->assertSame($isAccepted ? [] : ['template'], array_column(app(PageValidator::class)->checkTemplate($blocks), 'rule'));
    }

    /**
     * @return array<string, array{list<stdClass>, bool}>
     */
    public static function templates(): array
    {
        $place = fn (string $id = 'content'): stdClass => self::block($id, 'core/page-content');

        return [
            'once' => [[$place()], true],
            'none' => [[], false],
            'twice' => [[$place(), $place('again')], false],
            'inside another' => [[self::section('a', [$place()])], false],
            'also inside another' => [[$place(), self::section('a', [$place('again')])], false],
        ];
    }

    public function test_a_module_that_fails_loses_the_template_and_not_the_page(): void
    {
        Exceptions::fake();
        $this->page('/story');
        $this->wears = fn (): array => throw new RuntimeException('Broken.');

        $this->assertSame(['Content'], $this->shown('/story'));
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_a_saved_template_is_translated_and_its_links_lead_to_the_language(): void
    {
        Site::current()->save(['languages' => (object) ['it' => (object) ['header' => [], 'footer' => []]]]);
        $about = $this->page('/about', ['title' => 'About']);
        $this->page('/it/chi-siamo', ['title' => 'Chi siamo', 'language' => 'it', 'translation_group' => (string) $about->id]);
        $this->page('/it/storia', ['language' => 'it']);
        $this->assertSame(['Built in it', 'Content'], $this->shown('/it/storia'));

        $this->template([self::section('top', [self::heading('title', 'Above'), self::heading('module', 'Built in en', 2), self::block('link', 'core/button', ['label' => 'Who we are', 'href' => '/about'])]), self::block('content', 'core/page-content')]);
        // What the module gave is still in the language of the page, and nobody has to translate it.
        $this->assertSame(['Above', 'Built in it', 'Content'], $this->shown('/it/storia'));
        NarviServer::tool(GetSite::class)->assertStructuredContentPaths(['untranslated' => ['it' => ['Above', 'Who we are']]]);
        NarviServer::tool(SaveSite::class, ['revision' => Site::current()->revision, 'texts' => (object) ['it' => (object) ['Above' => 'Sopra', 'Built in en' => 'Fatto in it', 'Under' => 'Sotto']]])
            ->assertOk()->assertStructuredContentPaths(['warnings.0.found' => 'Sotto']);

        $this->assertSame(['Sopra', 'Fatto in it', 'Content'], $this->shown('/it/storia'));
        $this->assertSame('/it/chi-siamo', $this->get('/it/storia')->inertiaProps('blocks.0.children.2.props.href'));
    }

    public function test_an_agent_reads_saves_and_takes_back_a_template(): void
    {
        $this->page('/story');
        $read = NarviServer::tool(GetSite::class)->assertOk();
        $read->assertStructuredContentPaths(['templates.demo/story.title' => 'Template of the stories', 'templates.demo/story.saved' => false, 'templates.demo/story.blocks.0.id' => 'top']);

        $save = fn (mixed $template, array $more = [], string $name = 'demo/story') => NarviServer::tool(SaveSite::class, ['revision' => Site::current()->revision, 'templates' => (object) [$name => $template], ...$more]);
        $blocks = fn (): array => [(object) ['type' => 'core/heading', 'props' => (object) ['text' => 'Above', 'level' => 1]], (object) ['type' => 'core/page-content', 'props' => (object) []]];

        $save($blocks(), ['dry_run' => true])->assertOk();
        $this->assertEquals((object) [], Site::current()->templates);

        $answer = $save($blocks())->assertOk();
        $answer->assertStructuredContentPaths(['changed' => ['templates'], 'filled.0.path' => '/templates/demo~1story/0']);
        [$section, $place] = Site::current()->templates->{'demo/story'};
        $this->assertSame(['core/section', 'core/page-content'], [$section->type, $place->type]);
        $answer->assertStructuredContentPaths(['wrapped' => [$section->id]]);
        $this->assertSame(['Above', 'Content'], $this->shown('/story'));

        $save([])->assertHasErrors()->assertSee('core/page-content');
        $save([(object) ['type' => 'core/heading', 'props' => (object) []]])->assertHasErrors()->assertSee('/demo~1story/0/props');
        $save($blocks(), name: 'demo/other')->assertHasErrors()->assertSee('demo/story');
        NarviServer::tool(SaveSite::class, ['revision' => 0, 'templates' => (object) ['demo/story' => $blocks()]])->assertHasErrors()->assertSee('conflict');

        $save(null)->assertOk();
        $this->assertSame(['Built in en', 'Content'], $this->shown('/story'));
    }

    public function test_the_history_brings_a_template_back(): void
    {
        $this->page('/story');
        $this->template([self::section('top', [self::heading('title', 'First')]), self::block('content', 'core/page-content')]);
        $this->template([self::section('top', [self::heading('title', 'Second')]), self::block('content', 'core/page-content')]);
        $this->actingAs(User::factory()->admin()->create());

        $this->assertSame('templates', Site::changedAfter(1));
        $this->post('/admin/site/revisions/1', ['revision' => 2])->assertSessionHasNoErrors()->assertRedirect('/admin/site/templates/demo/story');
        $this->assertSame(['First', 'Content'], $this->shown('/story'));

        // The first state had none.
        NarviServer::tool(RestoreSiteRevision::class, ['restore' => 0, 'revision' => 3])->assertOk();
        $this->assertSame(['Built in en', 'Content'], $this->shown('/story'));
    }

    public function test_the_history_can_be_restored_by_another_release(): void
    {
        Site::current()->save(['name' => 'Oak']);
        // The releases before the templates know no such name.
        $first = Revision::query()->whereNull('page_id')->where('revision', 0)->sole();
        $this->assertObjectNotHasProperty('templates', $first->content);

        // As a later one writes it.
        $first->update(['content' => (object) [...(array) $first->content, 'mirrors' => new stdClass]]);
        NarviServer::tool(RestoreSiteRevision::class, ['restore' => 0, 'revision' => 1])->assertOk();
        $this->assertNotSame('Oak', Site::current()->name);
    }

    public function test_a_template_of_a_module_that_is_off_stays_as_it_is(): void
    {
        // Nobody knows "gone/post", nor the block in it.
        $gone = [self::block('a', 'gone/title'), self::block('content', 'core/page-content')];
        Site::current()->save(['templates' => (object) ['gone/post' => $gone]]);
        Site::current()->save(['name' => 'Oak']);

        NarviServer::tool(RestoreSiteRevision::class, ['restore' => 1, 'revision' => 2])->assertOk();
        NarviServer::tool(SaveSite::class, ['revision' => 3, 'templates' => (object) ['demo/story' => [self::block('content', 'core/page-content')]]])->assertOk();

        $this->assertEquals(['gone/post' => $gone, 'demo/story' => [self::block('content', 'core/page-content')]], (array) Site::current()->templates);
        $this->assertSame(['demo/story'], array_keys($this->answered(NarviServer::tool(GetSite::class))['templates']));
        $this->assertSame(['name' => 'template "gone/post"', 'href' => null], Site::place('template gone/post'));
    }

    public function test_an_image_of_a_template_is_in_use(): void
    {
        $image = Media::query()->create(['path' => 'media/oak.png', 'name' => 'oak.png', 'mime_type' => 'image/png', 'size' => 1, 'width' => 1, 'height' => 1]);
        $this->template([self::section('top', [self::block('image', 'core/image', ['src' => $image->src(), 'alt' => ''])]), self::block('content', 'core/page-content')]);

        $this->assertSame(['template "Template of the stories"'], array_column(app(MediaUses::class)->of($image), 'name'));
    }

    public function test_the_warnings_of_a_page_know_what_is_around_it(): void
    {
        $this->template([
            self::section('top', [self::heading('title', 'Above'), self::block('box', 'core/box', ['anchor' => 'signature'], [self::block('switch', 'core/language-switch')])]),
            self::block('content', 'core/page-content'),
        ]);
        $blocks = [self::section('page', [
            self::heading('mine', 'Again'),
            self::block('switch', 'core/language-switch'),
            self::block('text', 'core/text', ['text' => 'See [who wrote it](/story#signature) and [nothing](/story#nothing).']),
        ])];
        $save = fn (array $page): array => array_map(
            fn (array $warning): array => [$warning['path'], $warning['rule']],
            $this->answered(NarviServer::tool(SavePage::class, ['path' => '/story', 'title' => 'Story', 'blocks' => $blocks, 'dry_run' => true, ...$page]))['warnings'],
        );

        $this->assertSame([['/0/children/0/props/level', 'heading'], ['/0/children/1', 'template'], ['/0/children/2/props/text', 'anchor']], $save([]));
        $this->assertSame([['/0/children/2/props/text', 'anchor'], ['/0/children/2/props/text', 'anchor']], $save(['layout' => 'blank']));

        // From another page, a link finds the anchor of the template.
        $this->page('/story');
        $this->assertSame([['/0/children/2/props/text', 'anchor']], $save(['path' => '/other', 'title' => 'Other']));

        NarviServer::tool(GetPage::class, ['path' => '/story'])->assertStructuredContentPaths(['template' => 'demo/story']);
    }

    public function test_a_person_changes_the_template_in_the_builder(): void
    {
        $page = $this->page('/story');
        $blocks = [self::heading('title', 'Mine'), self::block('content', 'core/page-content')];

        $this->actingAs(User::factory()->create())->get('/admin/site/templates/demo/story')->assertForbidden();
        $this->get("/admin/pages/$page->id/edit")->assertInertia(fn (Assert $inertia) => $inertia
            ->where('frame.template.before.0.children.0.props.text', 'Built in en')->where('frame.template.after', [])
            ->where('frame.template.title', 'Template of the stories')->where('frame.template.href', null));

        $this->actingAs(User::factory()->admin()->create());
        $this->get('/admin/site/templates/demo/none')->assertNotFound();
        $this->putJson('/admin/site/templates/demo/none', ['revision' => 0, 'template' => $blocks])->assertNotFound();
        $this->get('/admin/site/templates/demo/story')->assertInertia(fn (Assert $inertia) => $inertia
            ->component('admin/site-part')
            ->where('part.name', 'template')
            ->where('part.template', ['module' => 'demo', 'name' => 'story', 'title' => 'Template of the stories', 'back' => ['href' => '/admin', 'title' => 'demo'], 'example' => $page->id])
            ->where('part.blocks.0.id', 'top')
            ->where('part.revision', 0));

        $this->putJson('/admin/site/templates/demo/story', ['revision' => 0, 'template' => [$blocks[0]]])->assertJsonValidationErrors('template');
        $this->putJson('/admin/site/templates/demo/story', ['revision' => 0, 'template' => $blocks])->assertSessionHasNoErrors()->assertRedirect('/admin/site/templates/demo/story');
        $this->assertSame(['section-title', 'content'], array_column(Site::current()->templates->{'demo/story'}, 'id'));
        $this->get("/admin/pages/$page->id/edit")->assertInertia(fn (Assert $inertia) => $inertia->where('frame.template.href', '/admin/site/templates/demo/story'));

        $check = fn (array $sent) => $this->postJson('/admin/pages/check', $sent)->assertOk();
        $check(['blocks' => [$blocks[0]], 'part' => 'template'])->assertJsonPath('violations.0.rule', 'template');
        $check(['blocks' => $blocks, 'part' => 'template'])->assertJsonPath('violations', [])->assertJsonPath('warnings', []);
        $check(['blocks' => [$blocks[0]], 'id' => $page->id])->assertJsonPath('warnings.0.rule', 'heading');
        $check(['blocks' => [$blocks[0]], 'id' => $page->id, 'layout' => 'blank'])->assertJsonPath('warnings', []);
    }

    public function test_a_template_based_on_an_older_state_is_refused(): void
    {
        $old = Site::current();
        $this->template([self::block('content', 'core/page-content')]);

        $this->expectException(RevisionConflict::class);
        $old->save(['templates' => new stdClass]);
    }

    /**
     * @return list<string> the titles that a visitor reads, from top to bottom
     */
    private function shown(string $path): array
    {
        $texts = [];
        $read = function (array $blocks) use (&$read, &$texts): void {
            foreach ($blocks as $block) {
                array_push($texts, ...$block['type'] === 'core/heading' ? [$block['props']['text']] : []);
                $read($block['children']);
            }
        };
        $read($this->get($path)->assertOk()->inertiaProps('blocks'));

        return $texts;
    }

    /**
     * @return array<string, mixed>
     */
    private function answered(TestResponse $response): array
    {
        $answer = [];
        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use (&$answer): void {
            $answer = $json->etc()->toArray();
        });

        return $answer;
    }

    /**
     * @param  list<stdClass>  $blocks
     */
    private function template(array $blocks): void
    {
        Site::current()->save(['templates' => (object) ['demo/story' => $blocks]]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function page(string $path, array $values = []): Page
    {
        return Page::factory()->create(['path' => $path, 'title' => 'Story', 'published_at' => now(), 'blocks' => [self::section('page', [self::heading('text', 'Content', 2)])], ...$values]);
    }

    /**
     * @param  list<stdClass>  $children
     */
    private static function section(string $id, array $children): stdClass
    {
        return self::block($id, 'core/section', [], $children);
    }

    private static function heading(string $id, string $text, int $level = 1): stdClass
    {
        return self::block($id, 'core/heading', ['text' => $text, 'level' => $level]);
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  list<stdClass>  $children
     */
    private static function block(string $id, string $type, array $props = [], array $children = []): stdClass
    {
        return (object) ['id' => $id, 'type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => $children];
    }
}
