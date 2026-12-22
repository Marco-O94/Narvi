<?php

namespace Tests\Feature\Admin;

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

        $refused = [
            [User::factory()->admin()->unverified()->create(), fn ($response) => $response->assertRedirect(route('verification.notice'))],
            [User::factory()->admin()->unapproved()->create(), fn ($response) => $response->assertRedirect(route('approval.pending'))],
            [User::factory()->create(), fn ($response) => $response->assertForbidden()],
        ];

        foreach ($refused as [$user, $assertRefused]) {
            $this->actingAs($user);
            $assertRefused($this->get(route('admin.site.edit')));
            $assertRefused($this->put(route('admin.site.update'), self::site()));
            $assertRefused($this->post(route('admin.site.restore', 0), ['revision' => 0]));
            $assertRefused($this->post(route('admin.site.theme')));
        }

        $this->assertDatabaseEmpty('settings');
    }

    public function test_the_editor_receives_the_settings_and_the_catalogue(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.site.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/site')
            ->where('site', ['name' => config('app.name'), 'description' => null, 'language' => 'en', 'share_image' => null, 'discourage_search' => false, 'header' => [], 'footer' => [], 'theme' => json_decode((string) json_encode(Theme::defaults()), true), 'revision' => 0])
            ->where('defaultTheme.radius', 'md')
            ->has('themeOptions.font', 8)
            ->where('history', [])
            ->has('catalogue', count($this->app->make(BlockRegistry::class)->blocks)));

        Site::current()->save(['header' => [self::node('a', 'core/section')]]);

        // The browser must receive an object, not a list.
        $this->assertStringContainsString('"props":{}', (string) $this->get(route('admin.site.edit'))->getContent());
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

    public function test_language_tags_of_every_shape_are_accepted(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach (['en', 'it-IT', 'zh-Hant-TW', 'es-419', 'de-CH-1996', 'zh-yue', 'en-u-ca-gregory', 'en-x-shop'] as $language) {
            $this->putJson(route('admin.site.update'), self::site(['language' => $language, 'revision' => Site::current()->revision]))->assertRedirect();
            $this->assertSame($language, Site::current()->language);
        }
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
