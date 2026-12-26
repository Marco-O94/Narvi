<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\PanelErrorPage;
use App\Models\Page;
use App\Models\User;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_visitor_gets_a_not_found_page_with_the_header_and_the_footer(): void
    {
        $text = (object) ['id' => 'a', 'type' => 'core/text', 'version' => 1, 'props' => (object) ['text' => 'Oak'], 'children' => []];
        Site::current()->save(['name' => 'Oak', 'language' => 'it', 'header' => [$text], 'footer' => [$text]]);
        Page::factory()->draft()->create(['path' => '/draft']);

        foreach (['/draft', '/unknown/page'] as $path) {
            $this->get($path)->assertNotFound()
                ->assertHeader('X-Robots-Tag', 'noindex')
                ->assertSee('<meta name="robots" content="noindex">', false)
                ->assertSee('<title>Pagina non trovata · Oak</title>', false)
                ->assertSee('<html lang="it"', false)
                ->assertDontSee('rel="canonical"', false)
                ->assertInertia(fn (Assert $page) => $page->component('site/not-found')->has('header', 1)->has('footer', 1));
        }

        $this->getJson('/unknown')->assertNotFound()->assertJsonStructure(['message']);
    }

    public function test_the_panel_shows_errors_in_production_without_their_details(): void
    {
        $this->routesThatFail();
        $this->actingAs(User::factory()->create());

        $this->get('/admin/fail/500')->assertInternalServerError()->assertDontSee('data-page', false);

        $this->app->detectEnvironment(fn (): string => 'production');

        foreach ([403, 404, 410, 419, 429, 500, 503] as $status) {
            $this->get("/admin/fail/$status")->assertStatus($status)->assertDontSee('secret')
                ->assertInertia(fn (Assert $page) => $page->component('error')->where('status', $status)->missing('message'));
        }

        $this->get('/admin/unknown')->assertNotFound()->assertInertia(fn (Assert $page) => $page->component('error'));
        $this->get(route('admin.site.edit'))->assertForbidden()->assertInertia(fn (Assert $page) => $page->component('error'));
        $this->get('/admin/fail/429')->assertHeader('Retry-After', '30');

        // A visitor of the site is not sent to the dashboard.
        $this->get('/fail-in-public')->assertInternalServerError()->assertDontSee(['data-page', 'secret'], false);
        $this->getJson('/admin/fail/500')->assertInternalServerError()->assertExactJson(['message' => 'Server Error']);
    }

    public function test_the_error_page_of_the_panel_needs_no_user(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        // As when the database is down, and the session is somewhere else.
        $request = Request::create('/admin/unknown', server: ['HTTP_ACCEPT_LANGUAGE' => 'it']);
        $request->setUserResolver(fn () => throw new RuntimeException('no database'));

        $page = PanelErrorPage::render(new Response('plain', 500), $request);

        $this->assertSame(500, $page->getStatusCode());
        $this->assertStringContainsString('<html lang="it"', (string) $page->getContent());
    }

    public function test_a_refused_call_of_an_agent_is_answered_in_json_whatever_it_accepts(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        $this->withToken(User::factory()->create()->createToken('Agent', ['read'])->plainTextToken);
        $call = fn () => $this->call('POST', '/mcp', server: $this->transformHeadersToServerVars(['Accept' => 'text/event-stream', 'Content-Type' => 'application/json']), content: '{"jsonrpc":"2.0","id":1,"method":"ping"}');

        for ($i = 0; $i < 120; $i++) {
            $call()->assertOk();
        }

        $call()->assertTooManyRequests()->assertHeader('Content-Type', 'application/json')->assertHeader('Retry-After');
    }

    public function test_the_headers_of_a_screen_fit_in_the_buffer_of_a_proxy(): void
    {
        // The files of the build, also while a dev server runs in this checkout.
        Vite::useHotFile(storage_path('framework/no-hot-file'));
        $links = (string) $this->get('/login')->assertOk()->headers->get('Link');

        // As many as there may be: the sign-in page loads more files.
        $this->assertSame(10, substr_count($links, 'rel="'));
    }

    public function test_a_refused_change_does_not_replace_the_screen_it_was_typed_in(): void
    {
        $this->routesThatFail();
        $this->app->detectEnvironment(fn (): string => 'production');
        $this->actingAs(User::factory()->create());

        // Without the token of the form, as when its session has ended.
        $this->withHeader('X-Inertia', 'true')->put('/admin/fail/500')->assertStatus(419)->assertHeaderMissing('X-Inertia');
        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())])->get('/admin/fail/500')->assertInternalServerError()->assertHeader('X-Inertia');
    }

    public function test_a_change_after_the_session_ended_does_not_open_the_sign_in_page(): void
    {
        $page = Page::factory()->create(['title' => 'Before']);

        foreach (['testing', 'production'] as $environment) {
            $this->app->detectEnvironment(fn (): string => $environment);
            $this->withHeaders(['X-Inertia' => 'true', 'Sec-Fetch-Site' => 'same-origin']);

            $this->put(route('admin.pages.update', $page), ['title' => 'After'])->assertUnauthorized()->assertHeaderMissing('X-Inertia');
            $this->post(route('logout'))->assertRedirect(route('login'));
            $this->flushHeaders();

            $this->put(route('admin.pages.update', $page), [], ['Sec-Fetch-Site' => 'same-origin'])->assertRedirect(route('login'));
            $this->get(route('admin.pages.edit', $page))->assertRedirect(route('login'));
        }

        $this->assertSame('Before', $page->refresh()->title);
    }

    public function test_the_maintenance_page_needs_no_database(): void
    {
        $this->app->maintenanceMode()->activate(['retry' => 60]);

        try {
            DB::shouldReceive('connection')->never();

            foreach (['/', '/admin', '/login', '/sitemap.xml'] as $path) {
                foreach (['testing', 'production'] as $environment) {
                    $this->app->detectEnvironment(fn (): string => $environment);
                    $this->get($path)->assertServiceUnavailable()->assertHeader('Retry-After', '60')->assertSee('Back soon')->assertDontSee(['<script', '/build/'], false);
                }
            }
        } finally {
            $this->app->maintenanceMode()->deactivate();
        }
    }

    private function routesThatFail(): void
    {
        config(['app.debug' => false]);
        $fail = fn (int $status = 500) => $status === 500 ? throw new RuntimeException('secret') : abort($status, 'secret', ['Retry-After' => '30']);

        Route::middleware(['web', 'auth'])->match(['get', 'put'], '/admin/fail/{status}', $fail);
        Route::middleware('web')->get('/fail-in-public', fn () => $fail());
    }
}
