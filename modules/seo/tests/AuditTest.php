<?php

namespace Narvi\Seo\Tests;

use App\Mcp\Servers\NarviServer;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\User;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Blocks\Violation;
use Narvi\Seo\Audit;
use Narvi\Seo\Auditing;
use Narvi\Seo\Business;
use Narvi\Seo\Review;
use Narvi\Seo\SeoAudit;
use RuntimeException;
use stdClass;
use Tests\TestCase;

class AuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadModule('seo');
        config(['app.url' => 'https://oak.example']);

        // A site with nothing to report.
        $this->page('/', [$this->link('/about'), $this->link('/contact#form')]);
        $this->page('/about', [self::block('core/heading', ['text' => 'Team', 'level' => 2]), self::block('core/card', ['title' => 'Ada'])]);
        $this->page('/contact');
        Business::save(['about_page' => '/about', 'contact_page' => '/contact', 'telephone' => '+39 06 1234567'], 0);
    }

    public function test_a_site_in_order_has_nothing_to_report(): void
    {
        // The addresses that a link may have: a redirect, a route, a file, another site, the whole address of a page.
        Redirect::add('/old', '/about');
        Site::current()->save(['footer' => [self::block('core/section', [], [$this->link('/old'), $this->link('/login'), $this->link('/robots.txt'), $this->link('https://example.com/nowhere'), $this->link('https://oak.example/about?a=1'), self::block('core/text', ['text' => '[Call](tel:06-1234567) or [write](mailto:a@example.com)'])])]]);
        Page::factory()->draft()->create(['path' => '/draft', 'title' => 'About', 'blocks' => [$this->link('/nowhere')]]);
        // Search engines are asked to leave it out, and it is reached from a form.
        $this->page('/thanks', [], ['noindex' => true, 'description' => null]);

        $this->assertSame([], app(Audit::class)->run());
        NarviServer::tool(SeoAudit::class)->assertOk()->assertStructuredContentPaths(['findings' => [], 'total' => 0, 'next_page' => null]);
    }

    public function test_the_texts_of_the_pages(): void
    {
        $this->page('/a', values: ['title' => 'Our  work', 'description' => null]);
        $this->page('/b', values: ['title' => 'Our Work', 'description' => 'What we make.']);
        $this->page('/c', values: ['title' => 'Our work', 'seo_title' => 'Another', 'description' => 'what we make.']);
        $this->linkTo('/a', '/b', '/c');

        $this->assertSame(['page /a title', 'page /b title'], $this->found('title'));
        $this->assertSame(['page /a description', 'page /b description', 'page /c description'], $this->found('description'));
    }

    public function test_the_headings(): void
    {
        $heading = fn (int $level) => self::block('core/heading', ['text' => 'x', 'level' => $level]);
        Page::query()->where('path', '/about')->sole()->update(['blocks' => [$heading(1), $heading(3), $heading(2), $heading(3)]]);
        Page::query()->where('path', '/contact')->sole()->update(['blocks' => [$heading(2)]]);
        // One inside a composite counts.
        Page::query()->where('path', '/')->sole()->update(['blocks' => [self::block('core/hero', ['title' => 'Hello', 'text' => 'Hi.', 'buttonLabel' => 'Go', 'buttonHref' => '/about']), $this->link('/contact')]]);

        $this->assertSame(['page /about/1/props/level heading', 'page /contact heading'], $this->found('heading'));
    }

    public function test_a_link_that_leads_nowhere(): void
    {
        Page::factory()->draft()->create(['path' => '/draft']);
        Redirect::add('/gone', null);
        $this->page('/a', [$this->link('/nowhere'), $this->link('/draft'), $this->link('/gone'), self::block('core/text', ['text' => 'See [this](https://oak.example/lost).'])]);
        $this->linkTo('/a', '/missing');

        $this->assertSame(['footer/0/children/1/props/href link', 'page /a/1/props/href link', 'page /a/2/props/href link', 'page /a/3/props/href link', 'page /a/4/props/text link'], $this->found('link'));
    }

    public function test_people_see_links_of_a_page_to_the_same_address_once(): void
    {
        $this->page('/a', [$this->link('/nowhere'), $this->link('/nowhere?from=menu'), $this->link('/lost')]);
        $this->linkTo('/a');

        $this->assertCount(3, $this->found('link'));
        $this->actingAs(User::factory()->create())->get('/admin/seo/audit')->assertInertia(fn (Assert $page) => $page
            ->where('places.data', fn ($places): bool => array_column($places->firstWhere('path', '/a')['findings'], 'links', 'text') === [
                'Nothing of the site is at /nowhere. Correct the link, or publish the page.' => 2,
                'Nothing of the site is at /lost. Correct the link, or publish the page.' => 1,
            ]));
    }

    public function test_a_link_to_the_markdown_of_a_page_leads_there_while_the_site_offers_it(): void
    {
        $this->page('/thanks', [], ['noindex' => true]);
        $this->page('/a', [$this->link('/about.md'), $this->link('/index.md'), $this->link('/thanks.md')]);
        $this->linkTo('/a');
        $this->assertSame(['page /a/3/props/href link'], $this->found('link'));

        Site::current()->save(['allow_ai_search' => false]);
        $this->assertCount(3, $this->found('link'));
    }

    public function test_a_page_that_nothing_links_to(): void
    {
        $this->page('/a', [$this->link('/a')]);
        $this->page('/b');
        Redirect::add('/b-old', '/b');
        $this->assertSame(['page /a orphan', 'page /b orphan'], $this->found('orphan'));

        $this->linkTo('/b-old');
        $this->assertSame(['page /a orphan'], $this->found('orphan'));

        // The change of language leads to a version of a page that visitors find, and not to one of a page that they do not.
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);

        foreach (['/a', '/b'] as $path) {
            $this->page("/it$path", [], ['language' => 'it', 'translation_group' => Page::query()->where('path', $path)->sole()->group()]);
        }

        $this->assertSame(['page /a orphan', 'page /it/a orphan', 'page /it/b orphan'], $this->found('orphan'));
        // Around the pages in Italian the footer leads to its page in Italian.
        $this->linkTo('/b');
        $this->assertSame(['page /a orphan', 'page /it/a orphan'], $this->found('orphan'));
        $this->linkTo('/b-old');
        // In the blocks of one page it says nothing of the others.
        Page::query()->where('path', '/a')->sole()->update(['blocks' => [self::block('core/language-switch')]]);
        $this->assertSame(['page /a orphan', 'page /it/a orphan', 'page /it/b orphan'], $this->found('orphan'));
        Site::current()->save(['header' => [self::block('core/language-switch')]]);
        $this->assertSame(['page /a orphan', 'page /it/a orphan'], $this->found('orphan'));
    }

    public function test_an_empty_alternative_text_is_a_question(): void
    {
        $this->page('/a', [self::block('core/image', ['src' => '/a.png', 'alt' => '']), self::block('core/gallery', ['images' => [['src' => '/a.png', 'alt' => 'A'], ['src' => '/b.png', 'alt' => '']]])]);
        $this->linkTo('/a');

        $this->assertSame(['page /a/1/props/alt alt?', 'page /a/2/props/images/1/alt alt?'], $this->found('alt'));
    }

    public function test_who_runs_the_site_and_how_to_reach_them(): void
    {
        $this->linkTo('/contact');
        Page::query()->where('path', '/about')->sole()->update(['published_at' => null]);
        Business::save(['contact_page' => null], 1);
        $this->assertSame([['site about?'], ['site contact?']], [$this->found('about'), $this->found('contact')]);

        $this->page('/a', [self::block('core/styled-text', ['text' => 'Call', 'href' => 'tel:+39061234567']), self::block('core/styled-text', ['text' => 'Call', 'href' => 'tel:+390999'])]);
        $this->assertSame([[], ['page /a/2/props/href telephone?']], [$this->found('contact'), $this->found('telephone')]);
    }

    public function test_a_contact_form_on_a_published_page_is_a_way_to_write(): void
    {
        Business::save(['contact_page' => null], 1);
        $form = [self::block('core/section', [], [self::block('contact/form')])];
        Page::factory()->draft()->create(['path' => '/write', 'blocks' => $form]);
        $this->assertSame(['site contact?'], $this->found('contact'));

        Page::query()->where('path', '/write')->sole()->update(['published_at' => now()]);
        $this->assertSame([], $this->found('contact'));
    }

    public function test_a_number_with_the_national_zero_in_brackets_is_the_same_number(): void
    {
        Business::save(['telephone' => '+44 (0)20 7946 0000'], 1);
        $this->page('/a', array_map(fn (string $href): stdClass => self::block('core/styled-text', ['text' => 'Call', 'href' => $href]), ['tel:+442079460000', 'tel:02079460000', 'tel:+442079460001']));

        $this->assertSame(['page /a/3/props/href telephone?'], $this->found('telephone'));
    }

    public function test_a_page_past_its_date(): void
    {
        Review::query()->create(['page_id' => Page::query()->where('path', '/about')->value('id'), 'check_by' => now()->subDay()->toDateString()]);

        $this->assertSame(['page /about review?'], $this->found('review'));
    }

    public function test_another_module_adds_a_rule_and_the_links_of_its_blocks(): void
    {
        $this->page('/a');
        Event::listen(function (Auditing $audit): void {
            $audit->linked('/a');
            $audit->add(new Violation('page /a', '', 'author', 'Who wrote it?'), 7, isQuestion: true);
        });
        $this->assertSame([['page /a author?'], []], [$this->found('author'), $this->found('orphan')]);

        Event::listen(fn (Auditing $audit) => throw new RuntimeException('Broken.'));
        $this->assertSame(['site module'], $this->found('module'));
    }

    public function test_people_and_agents_get_the_same_list_in_pages(): void
    {
        foreach (range(1, 51) as $number) {
            $this->page(sprintf('/p-%02d', $number));
        }

        $first = NarviServer::tool(SeoAudit::class)->assertOk()->assertStructuredContentPaths(['total' => 51, 'next_page' => 2, 'findings.0.file' => 'page /p-01', 'findings.0.rule' => 'orphan', 'findings.0.question' => false]);
        $first->assertStructuredContentCount(50, 'findings');
        NarviServer::tool(SeoAudit::class, ['page' => 2])->assertStructuredContentPaths(['findings.0.file' => 'page /p-51', 'next_page' => null]);

        $this->get('/admin/seo/audit')->assertRedirect(route('login'));
        $id = Page::query()->where('path', '/p-51')->value('id');
        $this->actingAs(User::factory()->create())->get('/admin/seo/audit?page=9')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('modules/seo/audit')
            ->where('places.total', 51)
            ->where('places.data.0.action.href', "/admin/pages/$id/edit")
            ->where('places.links.1.url', '/admin/seo/audit?page=1'));
    }

    public function test_people_see_each_page_once_the_one_with_the_most_to_improve_first(): void
    {
        $this->page('/a', [self::block('core/image', ['src' => '/a.png', 'alt' => ''])]);
        $this->page('/b', [self::block('core/heading', ['text' => 'x', 'level' => 4]), $this->link('/nowhere')], ['title' => 'Bowls']);
        Business::save(['about_page' => null], 1);
        Review::query()->create(['page_id' => Page::query()->where('path', '/contact')->value('id'), 'check_by' => now()->subDay()->toDateString()]);
        $this->linkTo('/a');
        $this->actingAs(User::factory()->create());

        $this->get('/admin/seo/audit')->assertInertia(fn (Assert $page) => $page
            ->where('counts', ['all' => 6, 'improve' => 3, 'questions' => 3])
            ->where('places.data', fn ($places): bool => $places->pluck('path')->all() === ['/b', null, '/a', '/contact'])
            ->where('places.data.0.title', 'Bowls')
            ->where('places.data.0.findings', fn ($findings): bool => $findings->pluck('text', 'name')->all() === [
                'A heading skips a level' => 'Level 4 comes after level 1. Use level 2, or add the heading that is missing between the two.',
                'A link leads nowhere' => 'Nothing of the site is at /nowhere. Correct the link, or publish the page.',
                'No page links here' => 'Neither do the header and the footer, so visitors do not find it. Link to it from a page on the same subject.',
            ])
            ->where('places.data.1.title', 'The whole site')
            // Only an administrator changes the facts, and nobody says in the editor that a page is still right.
            ->where('places.data.1.action', null)
            ->where('places.data.2.findings.0.name', 'Is this image only decoration?')
            ->where('places.data.3.action', null)
            ->where('places.data.3.findings.0.reviewsUrl', '/admin/seo/reviews'));

        $this->get('/admin/seo/audit?view=questions')->assertInertia(fn (Assert $page) => $page->where('view', 'questions')->where('places.total', 3));
        $this->get('/admin/seo/audit?view=improve')->assertInertia(fn (Assert $page) => $page->where('places.total', 1)->has('places.data.0.findings', 3));
        $this->get('/admin/seo/audit?view[]=x')->assertInertia(fn (Assert $page) => $page->where('view', 'all'));
    }

    public function test_people_read_it_in_the_language_of_the_panel_and_agents_in_english(): void
    {
        Business::save(['contact_page' => null], 1);
        Site::current()->save(['footer' => [self::block('core/section', [], [$this->link('/nowhere')])]]);
        $page = Page::query()->where('path', '/about')->sole();
        Review::query()->insert(['page_id' => $page->id, 'check_by' => '2020-01-02']);

        $this->actingAs(User::factory()->admin()->create(['language' => 'it']))->get('/admin/seo/audit')->assertInertia(fn (Assert $page) => $page
            ->where('places.data', function (Collection $places): bool {
                $texts = $places->pluck('findings.0', 'title');
                $this->assertSame('Un link non porta da nessuna parte', $texts['Piè di pagina']['name']);
                $this->assertSame('Come può contattarti un visitatore?', $texts['Tutto il sito']['name']);
                $this->assertSame('Era da ricontrollare entro il 2 gen 2020. Se è ancora corretta, indicalo in', $texts->firstWhere('name', 'È ancora corretta?')['text']);

                return true;
            }));

        $this->assertStringStartsWith('How does a visitor reach you? ', collect(app(Audit::class)->run())->firstWhere('rule', 'contact')['message']);
    }

    public function test_the_blocks_that_visitors_do_not_see_are_not_read(): void
    {
        $this->page('/a', [self::block('nowhere/block', ['href' => '/lost']), self::block('core/heading', ['level' => 9])]);
        $this->linkTo('/a');

        $this->assertSame([], app(Audit::class)->run());
    }

    /**
     * @param  list<stdClass>  $blocks  below a title
     * @param  array<string, mixed>  $values
     */
    private function page(string $path, array $blocks = [], array $values = []): void
    {
        Page::factory()->create(['path' => $path, 'title' => "Title of $path", 'description' => "What is at $path.", 'blocks' => [self::block('core/heading', ['text' => 'Hello', 'level' => 1]), ...$blocks], ...$values]);
    }

    private function link(string $href): stdClass
    {
        return self::block('core/button', ['label' => 'Go', 'href' => $href]);
    }

    private function linkTo(string ...$paths): void
    {
        Site::current()->save(['footer' => [self::block('core/section', [], array_map($this->link(...), array_values($paths)))]]);
    }

    /**
     * @return list<string>
     */
    private function found(string $rule): array
    {
        return array_values(array_map(
            fn (array $finding): string => "{$finding['file']}{$finding['path']} $rule".($finding['question'] ? '?' : ''),
            array_filter(app(Audit::class)->run(), fn (array $finding): bool => $finding['rule'] === $rule),
        ));
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  list<stdClass>  $children
     */
    private static function block(string $type, array $props = [], array $children = []): stdClass
    {
        return (object) ['id' => uniqid('b'), 'type' => $type, 'version' => 1, 'props' => json_decode((string) json_encode((object) $props)), 'children' => $children];
    }
}
