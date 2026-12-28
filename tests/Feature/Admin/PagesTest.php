<?php

namespace Tests\Feature\Admin;

use App\Models\Page;
use App\Models\User;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Pages\PageValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->assertNoRouteAnswers(route('login'));
    }

    public function test_unverified_accounts_cannot_reach_any_page_route(): void
    {
        $this->actingAs(User::factory()->unverified()->create());

        $this->assertNoRouteAnswers(route('verification.notice'));
    }

    public function test_unapproved_accounts_cannot_reach_any_page_route(): void
    {
        $this->actingAs(User::factory()->unapproved()->create());

        $this->assertNoRouteAnswers(route('approval.pending'));
    }

    public function test_the_list_shows_drafts_and_published_pages(): void
    {
        $this->actingAs(User::factory()->create());
        Page::factory()->create(['path' => '/b', 'title' => 'B']);
        Page::factory()->draft()->create(['path' => '/a', 'title' => 'A']);

        $this->get(route('admin.pages.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/pages/index')
            ->has('pages.data', 2)
            ->where('pages.data.0.path', '/a')
            ->where('pages.data.0.published', false)
            ->where('pages.data.1.title', 'B')
            ->where('pages.data.1.published', true)
            ->has('pages.data.1.updatedAt')
            ->missing('pages.data.0.blocks'));
        $this->get(route('admin.pages.index', ['view' => 'published']))->assertInertia(fn (Assert $page) => $page
            ->where('view', 'published')->has('pages.data', 1)->where('pages.data.0.path', '/b')->where('counts.published', 1));
    }

    public function test_the_list_shows_each_page_once_with_its_languages(): void
    {
        $this->actingAs(User::factory()->create());
        Site::current()->save(['languages' => (object) ['it' => (object) [], 'de' => (object) []]]);
        $about = Page::factory()->create(['path' => '/about', 'title' => 'About']);
        $chi = Page::factory()->draft()->create(['path' => '/it/chi', 'title' => 'Chi siamo', 'language' => 'it', 'translation_group' => (string) $about->id]);
        // Nobody wrote it in the language of the site.
        Page::factory()->create(['path' => '/it/solo', 'title' => 'Solo', 'language' => 'it']);
        Page::factory()->create(['path' => '/team', 'title' => 'Team']);
        Page::factory()->create(['path' => '/gone', 'title' => 'Gone'])->delete();

        $list = fn (string $query = ''): array => $this->get("/admin/pages$query")->assertOk()->viewData('page')['props'];
        $paths = fn (string $query): array => array_column($list($query)['pages']['data'], 'path');

        $all = $list();
        $this->assertSame(['en', 'de', 'it'], $all['languages']);
        $this->assertSame(['all' => 3, 'check' => 0, 'published' => 3, 'drafts' => 1, 'without-de' => 3, 'without-it' => 1], $all['counts']);
        $this->assertSame(['/about', '/it/solo', '/team'], array_column($all['pages']['data'], 'path'));
        $this->assertSame([3, 'it'], [$all['pages']['total'], $all['pages']['data'][1]['language']]);
        $this->assertSame([], $all['pages']['data'][1]['versions']);
        $other = $all['pages']['data'][0]['versions'][0];
        $this->assertSame([$chi->id, 'Chi siamo', 'it', false, 1], [$other['id'], $other['title'], $other['language'], $other['published'], $other['revision']]);

        // A version is found by its own title, and brings its page.
        $this->assertSame(['/about'], $paths('?search=SIAMO'));
        $this->assertSame(['/about'], $paths('?view=drafts'));
        $this->assertSame(['/team'], $paths('?view=without-it'));
        $this->assertSame([], $paths('?view=drafts&search=team'));
        $this->assertSame('all', $list('?view[]=drafts')['view']);
        $this->assertCount(3, $paths('?view=nothing'));
    }

    public function test_the_editor_receives_the_page_and_the_catalogue(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->create(['blocks' => [self::node('a', 'core/section')]]);

        $this->get(route('admin.pages.create'))->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->component('admin/pages/edit')
            ->where('page', null));

        $response = $this->get(route('admin.pages.edit', $page))->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->component('admin/pages/edit')
            ->where('page.id', $page->id)
            ->where('page.blocks.0.type', 'core/section')
            ->has('catalogue', count($this->app->make(BlockRegistry::class)->catalogue()))
            ->has('catalogue.0', fn (Assert $block) => $block
                ->hasAll(['type', 'version', 'kind', 'title', 'description', 'props', 'children', 'tree']))
            ->has('frame', fn (Assert $frame) => $frame->hasAll(['header', 'footer', 'template']))
            ->where('canEditSite', false));

        // The browser must receive an object, not a list.
        $this->assertStringContainsString('"props":{}', (string) $response->getContent());
        $this->get('/admin/pages/nope/edit')->assertNotFound();
    }

    public function test_a_page_is_created_as_a_draft_with_its_blocks_untouched(): void
    {
        $this->actingAs(User::factory()->create());
        $blocks = [
            self::node('a', 'core/section', children: [
                self::node('b', 'core/image', ['src' => '/photo.jpg', 'alt' => '']),
                self::node('c', 'core/text', ['text' => " Kept as typed \n"]),
            ]),
        ];

        $response = $this->postJson(route('admin.pages.store'), self::page(['blocks' => $blocks, 'published_at' => now()]));

        $page = Page::query()->sole();
        $response->assertRedirect(route('admin.pages.edit', $page));
        $this->assertSame(['About', '/about', 'Who we are.'], [$page->title, $page->path, $page->description]);
        $this->assertNull($page->published_at);
        $this->assertEquals($blocks, $page->blocks);
    }

    public function test_a_page_is_updated_and_stays_published(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->create(['path' => '/about']);

        $this->putJson(route('admin.pages.update', $page), self::page(['revision' => 1, 'title' => 'New title', 'description' => '', 'blocks' => []]))
            ->assertRedirect(route('admin.pages.edit', $page));

        $page->refresh();
        $this->assertSame('New title', $page->title);
        $this->assertNull($page->description);
        $this->assertSame([], $page->blocks);
        $this->assertNotNull($page->published_at);
    }

    public function test_a_page_is_moved_to_the_trash(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->create();

        $this->delete(route('admin.pages.destroy', $page), ['revision' => 1])->assertRedirect(route('admin.pages.index'));

        $this->assertSoftDeleted($page);
    }

    public function test_the_check_says_what_validate_page_says(): void
    {
        $blocks = [
            self::node('a', 'core/heading', ['text' => 'Hello', 'level' => 1]),
            self::node('b', 'core/text', ['text' => 'See <b>[the prices](/about#prices)</b>.']),
        ];
        $broken = [self::node('a', 'core/heading', ['level' => 1])];

        $this->postJson(route('admin.pages.check'), ['blocks' => []])->assertUnauthorized();
        $this->actingAs(User::factory()->create());

        $this->postJson(route('admin.pages.check'), ['path' => '/about', 'blocks' => $blocks])
            ->assertOk()
            ->assertJsonPath('violations', [])
            ->assertJsonPath('warnings.*.rule', ['html', 'anchor']);
        $this->postJson(route('admin.pages.check'), ['path' => '/about', 'blocks' => $broken])
            ->assertOk()
            ->assertExactJson(['violations' => json_decode((string) json_encode($this->app->make(PageValidator::class)->check($broken)), true), 'warnings' => []]);
        $this->postJson(route('admin.pages.check'), [])->assertOk()->assertJsonCount(1, 'violations');
    }

    public function test_a_blank_page_is_saved_with_its_own_colours(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->create(['path' => '/haru', 'layout' => 'blank']);
        $sent = ['title' => 'Haru', 'path' => '/haru', 'blocks' => [], 'revision' => 1, 'layout' => 'blank'];
        $paper = ['background' => ['light' => '#fcf1e2', 'dark' => null]];
        $faint = ['text' => ['light' => '#eeeeee', 'dark' => null]];

        $this->postJson(route('admin.pages.check'), ['blocks' => [], 'fields' => [], 'layout' => 'blank', 'theme' => $paper])->assertOk()->assertJsonPath('tokens.light.--background', '#fcf1e2');
        $this->postJson(route('admin.pages.check'), ['blocks' => [], 'fields' => [], 'layout' => 'blank', 'theme' => $faint])->assertOk()->assertJsonMissingPath('tokens')->assertJsonStructure(['fields' => ['theme/text/light']]);

        $this->putJson(route('admin.pages.update', $page), [...$sent, 'theme' => $faint])->assertUnprocessable()->assertJsonStructure(['errors' => ['theme/text/light']]);
        $this->putJson(route('admin.pages.update', $page), [...$sent, 'layout' => 'template', 'theme' => $paper])->assertUnprocessable()->assertJsonStructure(['errors' => ['theme']]);
        // All that is wrong at once.
        $this->putJson(route('admin.pages.update', $page), [...$sent, 'title' => '', 'language' => 'zz', 'theme' => $faint])->assertUnprocessable()->assertJsonStructure(['errors' => ['title', 'language', 'theme/text/light']]);
        $this->putJson(route('admin.pages.update', $page), [...$sent, 'theme' => $paper])->assertRedirect();
        $this->assertEquals($paper, json_decode((string) json_encode($page->refresh()->theme), true));
    }

    public function test_the_check_says_why_a_save_would_refuse_what_is_written_about_a_page(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->create(['path' => '/about']);
        Page::factory()->create(['path' => '/taken']);
        $check = fn (array $sent) => $this->postJson(route('admin.pages.check'), ['blocks' => [], ...$sent])->assertOk();

        $check([])->assertJsonMissingPath('fields');
        $this->assertSame('{}', json_encode(json_decode((string) $check(['id' => $page->id, 'fields' => ['title' => 'About', 'path' => '/about', 'description' => '', 'share_image' => '']])->getContent())->fields));

        // The same words as a save, and only about what was sent.
        foreach ([['path' => 'About us'], ['path' => '/taken'], ['path' => '/login'], ['title' => ' '], ['share_image' => '/none.png']] as $fields) {
            $refused = $this->putJson(route('admin.pages.update', $page), ['title' => 'About', 'path' => '/about', 'blocks' => [], 'revision' => 1, ...$fields])
                ->assertUnprocessable();
            $check(['id' => $page->id, 'fields' => $fields])
                ->assertJsonPath('fields', array_map(fn (array $messages): string => $messages[0], $refused->json('errors')));
        }

        $check(['fields' => ['path' => '/about']])->assertJsonCount(1, 'fields');
        $check(['id' => 'x', 'fields' => ['path' => ['a']]])->assertJsonCount(1, 'fields');
    }

    public function test_a_page_is_published_and_unpublished(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->draft()->create(['path' => '/about']);

        $this->put(route('admin.pages.publish', $page), ['revision' => 1])->assertRedirect()->assertInertiaFlash('revision', 2);
        $this->get('/about')->assertOk();

        $this->delete(route('admin.pages.unpublish', $page), ['revision' => 2])->assertRedirect()->assertInertiaFlash('revision', 3);
        $this->get('/about')->assertNotFound();
    }

    public function test_a_saved_page_that_is_no_longer_valid_is_not_published(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->draft()->create(['path' => '/login', 'blocks' => [
            self::node('a', 'core/removed'),
            self::node('b', 'core/heading', ['text' => 'Hello', 'level' => 9]),
        ]]);

        $this->from(route('admin.pages.index'))
            ->put(route('admin.pages.publish', $page), ['revision' => 1])
            ->assertRedirect(route('admin.pages.index'))
            ->assertSessionHasErrors(['path', 'blocks/0/type', 'blocks/1/props/level']);

        $this->assertNull($page->refresh()->published_at);
    }

    public function test_an_id_too_large_for_the_database_is_not_found(): void
    {
        $this->actingAs(User::factory()->create());
        $url = '/admin/pages/99999999999999999999';

        $this->get("$url/edit")->assertNotFound();
        $this->putJson($url, self::page())->assertNotFound();
        $this->delete($url)->assertNotFound();
        $this->put("$url/publication")->assertNotFound();
        $this->delete("$url/publication")->assertNotFound();
        $this->post("$url/revisions/1")->assertNotFound();
    }

    public function test_invalid_blocks_are_refused_with_the_path_of_each_violation(): void
    {
        $this->actingAs(User::factory()->create());
        $page = Page::factory()->published()->create(['path' => '/about', 'title' => 'Before']);
        $blocks = [self::node('a', 'core/section', children: [
            self::node('b', 'core/heading', ['text' => 'Hello', 'level' => 9]),
            self::node('b', 'core/removed'),
        ])];
        $paths = ['blocks/0/children/0/props/level', 'blocks/0/children/1/id', 'blocks/0/children/1/type'];

        // As Inertia sends it: the errors come back to the editor as page props.
        $this->from(route('admin.pages.edit', $page))
            ->withHeader('X-Inertia', 'true')
            ->call('PUT', route('admin.pages.update', $page), server: ['CONTENT_TYPE' => 'application/json'], content: (string) json_encode(self::page(['revision' => 1, 'blocks' => $blocks])))
            ->assertRedirect(route('admin.pages.edit', $page))
            ->assertSessionHasErrors([...$paths, 'blocks']);

        // In a draft only what could not be opened again.
        $this->flushHeaders()->postJson(route('admin.pages.store'), self::page(['path' => '/new', 'blocks' => $blocks]))
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors(['blocks/0/children/1/id']);

        $this->assertSame('Before', Page::query()->sole()->title);
    }

    public function test_missing_blocks_are_refused(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson(route('admin.pages.store'), ['title' => 'About', 'path' => '/about'])
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors(['blocks']);

        $this->assertDatabaseEmpty('pages');
    }

    public function test_text_the_database_cannot_store_is_refused(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson(route('admin.pages.store'), self::page(['title' => "a\0b", 'description' => "a\0b", 'path' => ['/about']]))
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors(['title', 'description', 'path']);
    }

    #[DataProvider('refusedPaths')]
    public function test_a_path_that_cannot_be_used_is_refused(string $path): void
    {
        $this->actingAs(User::factory()->create());
        Page::factory()->create(['path' => '/taken']);

        $this->postJson(route('admin.pages.store'), self::page(['path' => $path]))
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors(['path']);

        $this->assertDatabaseCount('pages', 1);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function refusedPaths(): array
    {
        return [
            'used by another page' => ['/taken'],
            'used by the application' => ['/login'],
            'used by the panel' => ['/admin'],
            'malformed' => ['About us'],
        ];
    }

    public function test_the_link_picker_finds_the_pages_of_the_site(): void
    {
        $this->getJson(route('admin.pages.links'))->assertUnauthorized();

        $this->actingAs(User::factory()->create());
        // An unfinished draft: a list where a box takes a text, a box without an anchor, and one anchor twice.
        Page::factory()->create(['title' => 'About us', 'path' => '/about', 'published_at' => null, 'blocks' => [
            self::node('a', 'core/section', children: [
                self::node('b', 'core/box', ['anchor' => 'team'], [self::node('c', 'core/box', ['anchor' => 'jobs'])]),
                self::node('d', 'core/box', ['anchor' => 'team']),
                self::node('e', 'core/box', ['anchor' => '']),
                self::node('f', 'core/box', ['anchor' => ['no']]),
                self::node('g', 'core/box'),
            ]),
        ]]);
        Page::factory()->create(['title' => 'Prices', 'path' => '/prices', 'published_at' => now()]);

        $this->getJson(route('admin.pages.links'))
            ->assertJsonPath('data.*.path', ['/about', '/prices'])
            ->assertJsonPath('data.0.anchors', ['team', 'jobs']);
        $this->getJson(route('admin.pages.links', ['search' => 'price']))
            ->assertJsonPath('data', [['title' => 'Prices', 'path' => '/prices', 'published' => true, 'anchors' => []]]);
    }

    public function test_an_open_editor_hears_who_changed_the_page(): void
    {
        $this->actingAs($user = User::factory()->create(['name' => 'Ada']));
        $page = Page::factory()->create();
        $ask = fn (int $revision): TestResponse => $this->getJson(route('admin.pages.revision', ['id' => $page->id, 'revision' => $revision]))->assertOk();

        $ask(1)->assertExactJson(['revision' => 1, 'change' => null]);

        $page->update(['title' => 'New']);
        $ask(1)->assertJson(['revision' => 2, 'change' => ['summary' => 'title changed', 'user' => ['id' => $user->id, 'name' => 'Ada'], 'token' => null]]);
        // The one who made the change knows it.
        $ask(2)->assertExactJson(['revision' => 2, 'change' => null]);

        $page->delete();
        $ask(2)->assertExactJson(['revision' => null, 'change' => null]);
    }

    public function test_what_the_panel_asks_for_in_the_background_does_not_take_what_a_save_left_for_the_next_screen(): void
    {
        config(['session.driver' => 'database']);
        $this->actingAs(User::factory()->admin()->create())->withCredentials();
        $page = Page::factory()->create();

        $refused = $this->put(route('admin.pages.update', $page), ['title' => 'A', 'path' => '/a', 'blocks' => 'none', 'revision' => 1])->assertRedirect();
        $id = (string) $refused->getCookie(config('session.cookie'))?->getValue();
        $this->withCookie(config('session.cookie'), $id);
        DB::table('sessions')->where('id', $id)->update(['last_activity' => $before = now()->subHour()->getTimestamp()]);
        $payload = DB::table('sessions')->where('id', $id)->value('payload');

        // An editor asks this by itself for as long as it is open, so it is no sign that somebody is there.
        $this->getJson(route('admin.pages.revision', $page))->assertOk();
        $this->getJson(route('admin.site.revision'))->assertOk();
        $this->assertSame([$payload, $before], array_values((array) DB::table('sessions')->where('id', $id)->sole(['payload', 'last_activity'])));

        $this->postJson(route('admin.pages.check'), ['blocks' => []])->assertOk();
        $this->postJson(route('admin.site.theme'))->assertUnprocessable();
        $this->getJson(route('admin.media.library'))->assertOk();
        $this->getJson(route('admin.pages.links'))->assertOk();
        // A link of the menu under the pointer.
        $this->get(route('admin.media.index'), ['Purpose' => 'prefetch'])->assertOk();

        $session = DB::table('sessions')->where('id', $id)->sole();
        $this->assertSame($payload, $session->payload);
        $this->assertGreaterThan($before, $session->last_activity);

        $this->get(route('admin.pages.edit', $page))->assertInertia(fn (Assert $page) => $page->has('errors.blocks'));
    }

    public function test_a_screen_loaded_ahead_comes_back_to_itself_after_the_password(): void
    {
        config(['session.driver' => 'database']);
        $this->actingAs(User::factory()->admin()->create());

        $ahead = $this->get(route('authentication.edit'), ['Purpose' => 'prefetch'])->assertRedirect(route('password.confirm'));

        $payload = DB::table('sessions')->where('id', $ahead->getCookie(config('session.cookie'))?->getValue())->value('payload');
        $this->assertSame(route('authentication.edit'), json_decode((string) base64_decode((string) $payload), true)['url']['intended'] ?? null);
    }

    private function assertNoRouteAnswers(string $redirect): void
    {
        $page = Page::factory()->draft()->create(['path' => '/about', 'title' => 'Before']);

        $this->get(route('admin.pages.index'))->assertRedirect($redirect);
        $this->get(route('admin.pages.create'))->assertRedirect($redirect);
        $this->get(route('admin.pages.edit', $page))->assertRedirect($redirect);
        $this->post(route('admin.pages.store'), self::page())->assertRedirect($redirect);
        $this->put(route('admin.pages.update', $page), self::page())->assertRedirect($redirect);
        $this->put(route('admin.pages.publish', $page))->assertRedirect($redirect);
        $this->delete(route('admin.pages.unpublish', $page))->assertRedirect($redirect);
        $this->post(route('admin.pages.check'), ['blocks' => []])->assertRedirect($redirect);
        $this->get(route('admin.pages.revision', $page))->assertRedirect($redirect);
        $this->post(route('admin.pages.restore', [$page, 1]))->assertRedirect($redirect);
        $this->delete(route('admin.pages.destroy', $page))->assertRedirect($redirect);

        $this->assertSame('Before', Page::query()->sole()->title);
        $this->assertNull($page->refresh()->published_at);
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private static function page(array $fields = []): array
    {
        return ['title' => 'About', 'path' => '/about', 'description' => 'Who we are.', 'blocks' => [], ...$fields];
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  list<stdClass>  $children
     */
    private static function node(string $id, string $type, array $props = [], array $children = []): stdClass
    {
        return (object) ['id' => $id, 'type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => $children];
    }
}
