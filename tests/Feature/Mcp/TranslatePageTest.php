<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\TranslatePage;
use App\Models\Page;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\Testing\TestResponse;
use Narvi\Core\Blocks\Installer;
use Tests\InstallsBlocks;
use Tests\TestCase;

class TranslatePageTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    private Page $page;

    protected function setUp(): void
    {
        parent::setUp();

        Site::current()->save(['language' => 'it', 'languages' => (object) ['en' => (object) [], 'de' => (object) []]]);
        $this->page = Page::factory()->create([
            'path' => '/chi-siamo', 'title' => 'Chi siamo', 'seo_title' => 'Chi siamo, in breve', 'description' => 'Una bottega.', 'layout' => 'blank',
            'blocks' => [self::block('section', 'core/section', [], [
                self::block('title', 'core/heading', ['text' => 'Chi siamo', 'level' => 1]),
                self::block('years', 'core/heading', ['text' => '24', 'level' => 2]),
                self::block('text', 'core/text', ['text' => 'Vedi i [prezzi](/prezzi#oggi).']),
            ])],
        ]);
    }

    public function test_a_dry_run_reads_the_texts_and_creates_nothing(): void
    {
        $this->translate(['dry_run' => true])->assertOk()->assertStructuredContent(fn ($json) => $json
            ->where('ok', true)->where('dry_run', true)->where('action', 'create')->where('revision', null)
            ->where('page.id', null)->where('page.path', '/en/chi-siamo')->where('page.language', 'en')->where('page.status', 'draft')
            ->where('original', ['id' => $this->page->id, 'path' => '/chi-siamo', 'title' => 'Chi siamo', 'seo_title' => 'Chi siamo, in breve', 'description' => 'Una bottega.'])
            ->where('untranslated', ['Chi siamo', '24', 'Vedi i [prezzi](/prezzi#oggi).'])
            ->where('publishable', true)->where('violations', [])->where('warnings', [])
            ->etc());

        $this->assertDatabaseCount('pages', 1);
    }

    public function test_the_texts_become_a_draft_of_the_same_group_and_the_original_does_not_change(): void
    {
        $prices = Page::factory()->create(['path' => '/prezzi']);
        Page::factory()->create(['path' => '/en/prices', 'language' => 'en', 'translation_group' => $prices->group()]);

        $this->translate([
            'texts' => (object) ['Chi siamo' => 'About us', '24' => ' ', 'Vedi i [prezzi](/prezzi#oggi).' => 'See the [prices](/prezzi#oggi).', 'CHI SIAMO' => 'ABOUT US'],
            'title' => ' About us ', 'seo_title' => null, 'path' => '/en/about',
        ])->assertOk()->assertStructuredContentPaths([
            // The first is about the page at /en/prices, which has no such anchor.
            'dry_run' => false, 'revision' => 1, 'page.path' => '/en/about', 'untranslated' => ['24'], 'publishable' => true,
            'warnings.1.path' => '/texts/CHI SIAMO', 'warnings.1.rule' => 'texts',
        ]);

        $copy = Page::query()->where('path', '/en/about')->sole();
        $this->assertSame(['About us', null, 'Una bottega.', 'blank', 'en', null, $this->page->group()], [$copy->title, $copy->seo_title, $copy->description, $copy->layout, $copy->language, $copy->published_at, $copy->group()]);
        $this->assertSame(['About us', '24', 'See the [prices](/en/prices#oggi).'], array_map(fn (object $block): string => $block->props->text, $copy->blocks[0]->children));
        $this->assertSame(['title', 'years', 'text'], array_column($copy->blocks[0]->children, 'id'));
        $this->assertSame([1, 'Chi siamo'], [$this->page->refresh()->revision, $this->page->blocks[0]->children[0]->props->text]);
    }

    public function test_into_the_language_of_the_site_the_links_lead_to_its_pages(): void
    {
        $prices = Page::factory()->create(['path' => '/prezzi']);
        Page::factory()->create(['path' => '/en/prices', 'language' => 'en', 'translation_group' => $prices->group()]);
        $page = Page::factory()->create(['path' => '/en/news', 'language' => 'en', 'blocks' => [self::block('section', 'core/section', [], [self::block('text', 'core/text', ['text' => '[Prices](/en/prices)'])])]]);

        $this->translate(['id' => $page->id, 'language' => 'it', 'texts' => (object) ['[Prices](/en/prices)' => '[Prezzi](/en/prices)']])->assertOk()->assertStructuredContentPaths(['page.path' => '/news', 'page.language' => 'it']);

        $this->assertSame('[Prezzi](/prezzi)', Page::query()->where('path', '/news')->sole()->blocks[0]->children[0]->props->text);
    }

    public function test_a_text_in_the_tree_of_a_composite_is_translated_too(): void
    {
        $tree = fn (array $props): array => ['type' => 'core/heading', 'version' => 1, 'props' => [...$props, 'level' => 2], 'children' => []];
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/open' => self::composite('site/open', ['tree' => [
            'type' => 'core/section', 'version' => 1, 'props' => (object) [], 'children' => [$tree(['text' => 'Aperti sempre']), $tree(['text' => ['$bind' => 'text']])],
        ]])]));
        $this->page->update(['blocks' => [self::block('open', 'site/open', ['text' => 'Chi siamo'])]]);

        $this->translate(['texts' => (object) ['Chi siamo' => 'About us']])->assertOk()->assertStructuredContentPath('untranslated', ['Aperti sempre']);
        $this->assertSame('site/open', Page::query()->where('language', 'en')->sole()->blocks[0]->type);

        $this->translate(['language' => 'de', 'texts' => (object) ['Chi siamo' => 'Über uns', 'Aperti sempre' => 'Immer offen']])->assertOk()->assertStructuredContentPath('publishable', true);
        $this->assertSame(['Immer offen', 'Über uns'], array_map(fn (object $block): string => $block->props->text, Page::query()->where('language', 'de')->sole()->blocks[0]->children));
    }

    public function test_the_blocks_of_a_composite_go_in_the_place_that_it_had(): void
    {
        $this->assertSame([], $this->app->make(Installer::class)->install([
            'site/open' => self::composite('site/open', ['tree' => ['type' => 'core/heading', 'version' => 1, 'props' => ['text' => 'Aperti sempre', 'level' => 2], 'children' => []]]),
            'site/growth-ring' => self::markup(),
            'site/photo-cover' => self::cover(),
        ]));
        $open = self::block('open', 'site/open', ['text' => 'x']);
        $open->slot = 'menu';
        $props = json_decode(self::cover()['fixtures.json'])[0]->props;
        $props->open->target = 'open';
        $this->page->update(['published_at' => null, 'blocks' => [self::block('cover', 'site/photo-cover', (array) $props, [$open])]]);

        $this->translate(['texts' => (object) ['Aperti sempre' => 'Always open']])->assertOk();
        $moved = Page::query()->where('language', 'en')->sole()->blocks[0]->children[0];
        $this->assertSame(['core/heading', 'menu', 'Always open'], [$moved->type, $moved->slot ?? null, $moved->props->text]);
    }

    public function test_an_unfinished_draft_is_translated_and_says_what_is_missing(): void
    {
        $this->page->update(['published_at' => null, 'blocks' => [self::block('section', 'core/section', [], [self::block('title', 'core/heading', ['text' => 'Chi siamo'])])]]);

        $this->translate(['texts' => (object) ['Chi siamo' => 'About us']])->assertOk()->assertStructuredContentPaths(['publishable' => false, 'untranslated' => []]);
        $this->assertDatabaseHas('pages', ['language' => 'en']);
    }

    public function test_a_translation_too_long_for_its_block_is_saved_and_named(): void
    {
        $this->page->update(['blocks' => [self::block('section', 'core/section', [], [self::block('text', 'core/styled-text', ['text' => 'Chi siamo'])])]]);

        $this->translate(['texts' => (object) ['Chi siamo' => str_repeat('a', 301)]])->assertOk()
            ->assertStructuredContentPaths(['ok' => true, 'publishable' => false, 'violations.0.path' => '/0/children/0/props/text']);
        $this->assertDatabaseHas('pages', ['language' => 'en', 'published_at' => null]);
    }

    public function test_what_cannot_be_translated_is_refused_and_creates_nothing(): void
    {
        $refused = fn (array $arguments, string $path, string $message) => $this->translate($arguments)->assertHasErrors([$message])
            ->assertStructuredContentPaths(['ok' => false, 'violations.0.file' => 'arguments', 'violations.0.path' => $path]);
        $refused(['id' => 999], '/id', 'No page has this id');
        $refused(['language' => 'fr'], '/language', 'The languages of the site are');
        $refused(['language' => 'it'], '/language', 'already has a version in this language');
        $refused(['path' => '/admin'], '/path', 'path');
        $refused(['path' => '/chi-siamo'], '/path', 'Another page uses this path now');
        $refused(['title' => ''], '/title', 'title');
        $refused(['texts' => ['About us']], '/texts', 'must be an object');
        $refused(['texts' => (object) ['Chi siamo' => 1]], '/texts', 'must be an object');
        $this->assertDatabaseCount('pages', 1);

        // The usual path is checked as one that is sent.
        $other = Page::factory()->create(['path' => '/en/chi-siamo']);
        $refused([], '/path', 'Another page uses this path now');
        $other->update(['path' => '/en/altro', 'language' => 'en', 'translation_group' => $this->page->group()]);
        $refused([], '/language', "call save_page with its id, $other->id.");
        $this->assertDatabaseCount('pages', 2);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function translate(array $arguments): TestResponse
    {
        return NarviServer::tool(TranslatePage::class, ['id' => $this->page->id, 'language' => 'en', ...$arguments]);
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  list<object>  $children
     */
    private static function block(string $id, string $type, array $props = [], array $children = []): object
    {
        return (object) ['id' => $id, 'type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => $children];
    }
}
