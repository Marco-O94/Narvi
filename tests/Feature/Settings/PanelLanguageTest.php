<?php

namespace Tests\Feature\Settings;

use App\Models\Page;
use App\Models\User;
use App\PanelLanguage;
use App\Site;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

class PanelLanguageTest extends TestCase
{
    use RefreshDatabase;

    private const array IN_ITALIAN = ['Accept-Language' => 'de-DE,it-IT;q=0.8,en;q=0.5'];

    public function test_the_panel_is_in_the_language_of_the_account_or_else_in_that_of_the_browser(): void
    {
        $user = User::factory()->create();
        $open = fn (array $headers = []) => $this->actingAs($user)->get(route('appearance.edit'), $headers)->assertOk();

        $open()->assertSee('<html lang="en"', false)->assertInertia(fn ($page) => $page->where('panelLanguage', 'en')->where('languages', ['en' => 'English', 'it' => 'Italiano']));
        $open(self::IN_ITALIAN)->assertSee('<html lang="it"', false)->assertInertia(fn ($page) => $page->where('panelLanguage', 'it'));
        $open(['Accept-Language' => 'de'])->assertInertia(fn ($page) => $page->where('panelLanguage', 'en'));

        $user->forceFill(['language' => 'en'])->save();
        $open(self::IN_ITALIAN)->assertInertia(fn ($page) => $page->where('panelLanguage', 'en'));

        // One that the panel had once.
        $user->forceFill(['language' => 'xx'])->save();
        $open()->assertInertia(fn ($page) => $page->where('panelLanguage', 'en'));
    }

    public function test_a_person_chooses_the_language_of_their_account(): void
    {
        $user = User::factory()->create();
        $choose = fn (?string $language) => $this->actingAs($user)->put(route('appearance.update'), ['language' => $language]);

        $choose('it')->assertRedirect(route('appearance.edit'));
        $this->assertSame('it', $user->refresh()->language);

        // The errors of the server follow it.
        $choose('fr')->assertSessionHasErrors(['language' => "Scegli una voce dall'elenco."]);
        $this->assertSame('it', $user->refresh()->language);

        // The browser loads the screen again: it was drawn in the old language.
        $this->actingAs($user)->put(route('appearance.update'), ['language' => ''], ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location', route('appearance.edit'));
        $this->assertNull($user->refresh()->language);
    }

    public function test_the_sign_in_pages_follow_the_browser(): void
    {
        $this->get(route('login'), self::IN_ITALIAN)->assertSee('<html lang="it"', false);
        $this->post(route('login.store'), ['email' => 'nobody@example.com', 'password' => 'wrong'], self::IN_ITALIAN)
            ->assertSessionHasErrors(['email' => 'Queste credenziali non sono corrette.']);
        $this->assertSame('en', app()->getLocale());
    }

    public function test_the_errors_of_the_panel_are_in_its_language_also_before_its_middleware(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['language' => 'it', 'approved_at' => now()])->save();
        $this->app['env'] = 'production';

        foreach (['/admin/pages/999999/edit', '/admin/nothing'] as $path) {
            $this->actingAs($user)->get($path)->assertNotFound()->assertSee('<html lang="it"', false)
                ->assertInertia(fn ($page) => $page->component('error')->where('panelLanguage', 'it'));
        }
    }

    public function test_the_renderer_of_the_server_gets_no_page_in_another_language_and_still_draws_the_public_ones(): void
    {
        Vite::useHotFile(storage_path('framework/no-hot-file'));
        config(['inertia.ssr.enabled' => true, 'inertia.ssr.ensure_bundle_exists' => false]);
        Http::fake(['*' => Http::response(['head' => [], 'body' => '<div id="app">Drawn</div>'])]);
        $user = User::factory()->create();
        $user->forceFill(['language' => 'it', 'approved_at' => now()])->save();
        $page = Page::factory()->create(['path' => '/about']);
        $page->forceFill(['published_at' => now()])->save();
        $this->app['env'] = 'production';

        // The last one fails before the middleware that sets the language.
        $this->actingAs($user)->get(route('appearance.edit'))->assertOk();
        $this->actingAs($user)->get('/admin/nothing')->assertNotFound()->assertSee('<html lang="it"', false);
        Http::assertNothingSent();

        $this->actingAs($user)->get('/about')->assertOk()->assertSee('Drawn');
        Http::assertSentCount(1);

        // The setting still turns it off, also after a page of the panel.
        config(['inertia.ssr.enabled' => false]);
        $user->forceFill(['language' => 'en'])->save();
        $this->actingAs($user)->get(route('appearance.edit'))->assertOk();
        Http::assertSentCount(1);
    }

    public function test_nothing_but_the_panel_changes_language(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['language' => 'it', 'approved_at' => now()])->save();
        Route::get('test-of-visitors', fn (): string => __('Save'))->middleware('web');
        Route::get('admin/test-of-panel', fn (): string => __('Save').' '.Site::current()->language)->middleware('web');

        $page = Page::factory()->create(['path' => '/about']);
        $page->forceFill(['published_at' => now()])->save();
        $this->actingAs($user)->get('/about', self::IN_ITALIAN)->assertOk()->assertSee('<html lang="en"', false)
            ->assertInertia(fn ($page) => $page->missing('panelLanguage'));

        // The site keeps its own language when nobody has chosen one.
        $this->actingAs($user)->get('admin/test-of-panel')->assertSee('Salva en');
        $this->actingAs($user)->get('test-of-visitors', self::IN_ITALIAN)->assertSee('Save');

        $token = $user->createToken('test', ['read'])->plainTextToken;
        $this->app['auth']->forgetGuards();
        $asked = $this->withToken($token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_page', 'arguments' => ['id' => 'x']]], self::IN_ITALIAN);
        $this->assertStringContainsString(' field must be ', $asked->getContent());
    }

    public function test_the_mail_for_a_new_password_is_in_the_language_of_its_account(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['language' => 'it'])->save();
        config(['mail.default' => 'array']);

        $user->notify(new ResetPassword('token'));

        $sent = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame('Reimposta la tua password', $sent->getSubject());
        $this->assertStringContainsString('Cordiali saluti', $sent->getTextBody());
        $this->assertSame('en', app()->getLocale());
    }

    public function test_each_language_has_the_messages_of_laravel(): void
    {
        foreach (array_diff(PanelLanguage::ALL, ['en']) as $language) {
            $this->assertFileExists(lang_path("$language.json"));

            foreach (['auth', 'pagination', 'passwords', 'validation'] as $file) {
                $keys = fn (string $path): array => array_keys(Arr::dot(require $path));

                $this->assertSame($keys(base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/$file.php")), $keys(lang_path("$language/$file.php")), "$language/$file.php");
            }

            // Those of App\Rules. A value that the English does not have would show as ":name".
            [$english, $translated] = [require lang_path('en/rules.php'), require lang_path("$language/rules.php")];
            $values = fn (string $message): array => preg_match_all('/:[a-z]\w*/', $message, $found) > 0 ? $found[0] : [];

            $this->assertSame(array_keys($english), array_keys($translated), "$language/rules.php");
            foreach ($translated as $rule => $message) {
                $this->assertSame([], array_diff($values($message), $values($english[$rule])), "$language/rules.php: $rule");
            }
        }
    }
}
