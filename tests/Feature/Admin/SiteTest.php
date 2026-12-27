<?php

namespace Tests\Feature\Admin;

use App\Models\Page;
use App\Models\Revision;
use App\Models\Setting;
use App\Models\User;
use App\Site;
use App\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Blocks\BlockRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Tests\TestCase;

class SiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_administrators_reach_the_site_settings(): void
    {
        $this->get(route('admin.site.edit'))->assertRedirect(route('login'));
        $this->putJson(route('admin.site.update'), self::site())->assertUnauthorized();
        $this->get(route('admin.site.part.edit', 'header'))->assertRedirect(route('login'));
        $this->putJson(route('admin.site.part.update', 'header'), ['revision' => 0, 'header' => []])->assertUnauthorized();

        $refused = [
            [User::factory()->admin()->unverified()->create(), fn ($response) => $response->assertRedirect(route('verification.notice'))],
            [User::factory()->admin()->unapproved()->create(), fn ($response) => $response->assertRedirect(route('approval.pending'))],
            [User::factory()->create(), fn ($response) => $response->assertForbidden()],
        ];

        foreach ($refused as [$user, $assertRefused]) {
            $this->actingAs($user);
            $assertRefused($this->get(route('admin.site.edit')));
            $assertRefused($this->put(route('admin.site.update'), self::site()));
            $assertRefused($this->get(route('admin.site.revision')));
            $assertRefused($this->get(route('admin.site.part.edit', 'footer')));
            $assertRefused($this->put(route('admin.site.part.update', 'footer'), ['revision' => 0, 'footer' => []]));
            $assertRefused($this->get(route('admin.site.texts.edit', ['language' => 'it'])));
            $assertRefused($this->put(route('admin.site.texts.update', ['language' => 'it']), ['revision' => 0, 'texts' => []]));
            $assertRefused($this->post(route('admin.site.restore', 0), ['revision' => 0]));
            $assertRefused($this->post(route('admin.site.theme')));
        }

        $this->assertDatabaseEmpty('settings');
    }

    public function test_the_screen_receives_the_settings(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.site.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/site')
            ->where('site', ['name' => config('app.name'), 'description' => null, 'language' => 'en', 'share_image' => null, 'discourage_search' => false, 'icon' => null, 'google_verification' => null, 'bing_verification' => null, 'allow_ai_search' => true, 'allow_ai_training' => true, 'person_publishes' => false, 'agents_send_markup' => false, 'agents_send_code' => false, 'runs_code_blocks' => true, 'theme' => json_decode((string) json_encode(Theme::defaults()), true), 'revision' => 0, 'languages' => []])
            ->where('defaultTheme.radius', 'md')
            ->has('themeOptions.font', 17)
            ->where('rendering.status', 'warning')
            ->where('crawlers.allow_ai_training', ['GPTBot', 'ClaudeBot', 'Google-Extended', 'CCBot', 'Applebot-Extended', 'Bytespider', 'meta-externalagent'])
            ->where('history.data', []));
    }

    public function test_an_open_editor_hears_who_changed_the_site(): void
    {
        $this->actingAs(User::factory()->admin()->create(['name' => 'Ada']));
        $this->getJson(route('admin.site.revision', ['revision' => 0]))->assertExactJson(['revision' => 0, 'change' => null]);

        Site::current()->save(['name' => 'Oak']);

        $this->getJson(route('admin.site.revision', ['revision' => 0]))->assertJson(['revision' => 1, 'change' => ['summary' => 'name changed', 'user' => ['name' => 'Ada'], 'token' => null]]);
    }

    public function test_the_builder_receives_the_header_or_the_footer_with_the_other_one_as_visitors_see_it(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $header = [self::node('a', 'core/section')];
        Site::current()->save(['header' => $header, 'footer' => [self::node('b', 'core/divider')]]);

        $response = $this->get(route('admin.site.part.edit', 'header'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/site-part')
            ->where('part', ['name' => 'header', 'language' => null, 'blocks' => json_decode((string) json_encode($header), true), 'revision' => 1])
            ->has('history.data', 1)
            ->has('catalogue', count($this->app->make(BlockRegistry::class)->catalogue()))
            ->where('frame.footer.0.type', 'core/divider')
            ->missing('frame.footer.0.id'));

        // The browser must receive an object, not a list.
        $this->assertStringContainsString('"props":{}', (string) $response->getContent());
        $this->get('/admin/site/sidebar')->assertNotFound();
    }

    public function test_a_part_is_stored_as_it_was_sent_and_nothing_else_changes(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Site::current()->save(['name' => 'Oak', 'header' => [self::node('a', 'core/section')]]);
        // A page would get a section around it.
        $footer = [self::node('b', 'core/text', ['text' => " Kept as typed \n"])];

        $this->putJson(route('admin.site.part.update', 'footer'), ['revision' => 1, 'footer' => $footer, 'header' => [], 'name' => 'Elm'])
            ->assertRedirect(route('admin.site.part.edit', 'footer'))
            ->assertInertiaFlash('revision', 2);

        $site = Site::current();
        $this->assertEquals(['Oak', [self::node('a', 'core/section')], $footer, 2], [$site->name, $site->header, $site->footer, $site->revision]);
        $this->assertSame('footer changed', Revision::entries(null)->value('summary'));

        // An empty list takes it away, as for an agent.
        $this->putJson(route('admin.site.part.update', 'footer'), ['revision' => 2, 'footer' => []])->assertRedirect();
        $this->assertSame([], Site::current()->footer);
    }

    public function test_a_part_that_is_not_valid_or_is_based_on_an_old_revision_is_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $url = route('admin.site.part.update', 'header');

        $this->putJson($url, ['revision' => 0, 'header' => [self::node('a', 'core/section', children: [self::node('b', 'core/heading', ['text' => 'Hello', 'level' => 9])])]])
            ->assertUnprocessable()->assertOnlyJsonValidationErrors(['header/0/children/0/props/level']);
        $this->putJson($url, ['footer' => []])->assertUnprocessable()->assertOnlyJsonValidationErrors(['revision', 'header']);
        $this->assertDatabaseEmpty('settings');

        Site::current()->save(['name' => 'Oak']);
        $this->putJson($url, ['revision' => 0, 'header' => []])
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors(['revision' => 'This site was changed after you opened it.']);
    }

    public function test_a_state_restored_from_the_builder_comes_back_to_it(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Site::current()->save(['header' => [self::node('a', 'core/section')]]);
        Site::current()->save(['header' => []]);

        $this->from(route('admin.site.part.edit', 'header'))->post(route('admin.site.restore', 1), ['revision' => 2])
            ->assertRedirect(route('admin.site.part.edit', 'header'));
        $this->assertCount(1, Site::current()->header);
    }

    public function test_the_blocks_of_a_part_are_checked_without_the_section_that_a_page_would_add(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        // As deep as a page may go: with a section around it, it would be one too deep.
        $block = self::node('text', 'core/text', ['text' => 'Deep']);

        for ($depth = 1; $depth <= BlockRegistry::MAX_DEPTH; $depth++) {
            $block = self::node("box-$depth", 'core/box', children: [$block]);
        }

        $this->postJson(route('admin.pages.check'), ['blocks' => [$block]])->assertOk()->assertJsonCount(1, 'violations');
        $this->postJson(route('admin.pages.check'), ['blocks' => [$block], 'part' => 'header'])->assertOk()->assertJsonCount(0, 'violations');
        $this->putJson(route('admin.site.part.update', 'header'), ['revision' => 0, 'header' => [$block]])->assertRedirect();
    }

    public function test_the_settings_are_stored_with_their_blocks_untouched(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Setting::write(Setting::REGISTRATION_OPEN, false);
        $header = [self::node('a', 'core/section', children: [self::node('b', 'core/image', ['src' => '/logo.png', 'alt' => ''])])];
        $footer = [self::node('a', 'core/text', ['text' => " Kept as typed \n"])];

        $this->putJson(route('admin.site.update'), self::site(['header' => $header, 'footer' => $footer]))
            ->assertRedirect(route('admin.site.edit'));

        $site = Site::current();
        $this->assertSame(['Oak & Co', 'Handmade furniture.', 'pt-BR'], [$site->name, $site->description, $site->language]);
        $this->assertEquals([$header, $footer], [$site->header, $site->footer]);
        $this->assertFalse(Setting::registrationIsOpen());
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('name', 'Oak & Co'));

        $this->putJson(route('admin.site.update'), self::site(['revision' => 1, 'description' => '']))->assertRedirect();
        $this->assertNull(Site::current()->description);
        $this->assertSame([], Site::current()->header);
    }

    public function test_invalid_blocks_are_refused_with_the_list_and_the_path_of_each_violation(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->putJson(route('admin.site.update'), self::site([
            'header' => [self::node('a', 'core/section', children: [self::node('b', 'core/heading', ['text' => 'Hello', 'level' => 9])])],
            'footer' => [self::node('a', 'core/removed')],
        ]))->assertUnprocessable()->assertOnlyJsonValidationErrors(['header/0/children/0/props/level', 'footer/0/type']);

        $this->assertDatabaseEmpty('settings');
    }

    public function test_the_theme_is_saved_with_the_other_settings_and_reaches_the_previews(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        // First: in a test Inertia keeps what an earlier request shared.
        $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->missing('siteTheme'));
        $theme = self::theme(['radius' => 'lg', 'primary' => ['light' => '#1d4ed8', 'dark' => '#93c5fd']]);

        $this->putJson(route('admin.site.update'), self::site(['theme' => $theme]))->assertRedirect(route('admin.site.edit'));
        $this->assertEquals($theme, Site::current()->theme);

        // A form that does not send it leaves it as it is.
        $this->putJson(route('admin.site.update'), self::site(['revision' => 1, 'name' => 'Oak']))->assertRedirect();
        $this->assertEquals($theme, Site::current()->theme);

        $this->get(route('admin.pages.index'))->assertInertia(fn (Assert $page) => $page
            ->where('siteTheme.light', fn ($tokens): bool => $tokens['--primary'] === '#1d4ed8' && $tokens['--corner-lg'] === '1.25rem')
            ->where('siteTheme.dark', fn ($tokens): bool => $tokens['--primary'] === '#93c5fd'));

        $this->putJson(route('admin.site.update'), self::site(['revision' => 2, 'theme' => self::theme(['band' => ['light' => '#dc2626', 'dark' => 'red']])]))
            ->assertUnprocessable()->assertOnlyJsonValidationErrors(['theme/band/dark']);
        $this->putJson(route('admin.site.update'), self::site(['revision' => 2, 'theme' => null]))
            ->assertUnprocessable()->assertOnlyJsonValidationErrors(['theme']);
    }

    public function test_a_theme_names_the_pages_that_no_longer_go_with_it(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Page::factory()->create(['path' => '/night', 'layout' => 'blank', 'theme' => (object) ['background' => (object) ['light' => '#101010', 'dark' => null]]]);

        $this->putJson(route('admin.site.update'), self::site(['theme' => self::theme(['text' => ['light' => '#111111', 'dark' => null]])]))->assertRedirect()
            ->assertInertiaFlash('toast.type', 'warning')->assertInertiaFlash('toast.message', 'Site saved. These pages have colours of their own that no longer go with it, and are hard to read: /night.');
        // Not again with each other setting.
        $this->putJson(route('admin.site.update'), self::site(['revision' => 1, 'name' => 'Oak']))->assertInertiaFlash('toast.type', 'success');

        $this->post(route('admin.site.restore', 0), ['revision' => 2])->assertInertiaFlash('toast.type', 'success');
        $this->post(route('admin.site.restore', 1), ['revision' => 3])->assertInertiaFlash('toast.type', 'warning')
            ->assertInertiaFlash('toast.message', 'Revision 1 restored. These pages have colours of their own that no longer go with the site, and are hard to read: /night.');
    }

    public function test_an_unsaved_theme_is_checked_and_derived_without_storing_it(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson(route('admin.site.theme'), ['theme' => self::theme(['radius' => 'none'])])
            ->assertOk()
            ->assertExactJson(['tokens' => Theme::tokens(self::theme(['radius' => 'none']))]);
        $this->postJson(route('admin.site.theme'), ['theme' => self::theme(['band' => ['light' => '#dc2626', 'dark' => '#1a2a47']])])
            ->assertUnprocessable()->assertOnlyJsonValidationErrors(['theme/band/light']);
        $this->postJson(route('admin.site.theme'))->assertUnprocessable()->assertOnlyJsonValidationErrors(['theme']);

        $this->assertDatabaseEmpty('settings');
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  list<string>  $errors
     */
    #[DataProvider('refusedSettings')]
    public function test_settings_that_are_not_valid_are_refused(array $fields, array $errors): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->putJson(route('admin.site.update'), self::site($fields))->assertUnprocessable()->assertOnlyJsonValidationErrors($errors);

        $this->assertDatabaseEmpty('settings');
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function refusedSettings(): array
    {
        return [
            'nothing' => [['name' => ' ', 'description' => null, 'language' => '', 'header' => null, 'footer' => null], ['name', 'language', 'header', 'footer']],
            'too long' => [['name' => str_repeat('a', 256), 'description' => str_repeat('a', 501)], ['name', 'description']],
            'NUL' => [['name' => "a\0b", 'description' => "a\0b", 'language' => "e\0n"], ['name', 'description', 'language']],
            'not text' => [['name' => ['a'], 'description' => ['a'], 'language' => ['en']], ['name', 'description', 'language']],
            'locale' => [['language' => 'en_US'], ['language']],
            'markup' => [['language' => 'en"><script>'], ['language']],
            'language name' => [['language' => 'English language'], ['language']],
            'one letter' => [['language' => 'e'], ['language']],
            'long tag' => [['language' => 'en-x-'.str_repeat('abcdefgh-', 4).'a'], ['language']],
        ];
    }

    public function test_only_a_language_of_the_list_is_accepted(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach (['en', 'it-IT', 'zh-Hant', 'es-419', 'pt-BR'] as $language) {
            $this->putJson(route('admin.site.update'), self::site(['language' => $language, 'revision' => Site::current()->revision]))->assertRedirect();
            $this->assertSame($language, Site::current()->language);
        }

        // Each is a well-formed tag.
        foreach (['EN', 'xx', 'italiano', 'zh-yue', 'en-x-shop'] as $language) {
            $list = 'must be one of these language tags: aa, ab, ';
            $this->putJson(route('admin.site.update'), self::site(['language' => $language, 'revision' => 5]))->assertOnlyJsonValidationErrors(['language' => $list]);
            $this->putJson(route('admin.site.update'), self::site(['languages' => [$language => (object) []], 'revision' => 5]))->assertOnlyJsonValidationErrors(["languages/$language" => $list]);
        }
    }

    public function test_a_language_from_before_the_list_keeps_working(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Site::current()->save(['language' => 'italiano', 'languages' => (object) ['en-x-shop' => (object) []]]);

        $this->putJson(route('admin.site.update'), self::site(['language' => 'italiano', 'languages' => ['en-x-shop' => (object) [], 'fr' => (object) []], 'revision' => 1]))->assertRedirect();
        $this->assertEqualsCanonicalizing(['italiano', 'en-x-shop', 'fr'], Site::current()->allLanguages());

        // Once it is left it can no longer be chosen, but the history brings it back.
        $this->putJson(route('admin.site.update'), self::site(['language' => 'it', 'languages' => ['en-x-shop' => null], 'revision' => 2]))->assertRedirect();
        $this->putJson(route('admin.site.update'), self::site(['language' => 'italiano', 'languages' => ['en-x-shop' => (object) []], 'revision' => 3]))->assertOnlyJsonValidationErrors(['language', 'languages/en-x-shop']);
        $this->post(route('admin.site.restore', 2), ['revision' => 3])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['italiano', 'en-x-shop', 'fr'], Site::current()->allLanguages());
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private static function site(array $fields = []): array
    {
        return ['revision' => 0, 'name' => 'Oak & Co', 'description' => 'Handmade furniture.', 'language' => 'pt-BR', 'header' => [], 'footer' => [], ...$fields];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private static function theme(array $changes): stdClass
    {
        return json_decode((string) json_encode([...(array) Theme::defaults(), ...$changes]));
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
