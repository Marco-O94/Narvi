<?php

namespace Tests\Feature\Settings;

use App\Models\AuthProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_and_unconfirmed_sessions_cannot_reach_the_settings(): void
    {
        $this->get(route('authentication.edit'))->assertRedirect(route('login'));
        $this->put(route('authentication.update', 'google'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('authentication.edit'))->assertRedirect(route('password.confirm'));
        $this->put(route('authentication.update', 'google'), $this->payload())->assertRedirect(route('password.confirm'));

        $this->assertSame(0, AuthProvider::query()->count());
    }

    public function test_only_administrators_can_reach_the_settings(): void
    {
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);

        $this->get(route('authentication.edit'))->assertForbidden();
        $this->put(route('authentication.update', 'google'), $this->payload())->assertForbidden();

        $this->assertSame(0, AuthProvider::query()->count());
    }

    public function test_nobody_can_make_themselves_an_administrator(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Eve', 'email' => $user->email, 'is_admin' => true, 'approved_at' => now()]);
        $this->post(route('logout'));
        $this->post(route('register.store'), ['name' => 'Eve', 'email' => 'eve@example.com', 'password' => 'a-long-password-1A!', 'password_confirmation' => 'a-long-password-1A!', 'is_admin' => true, 'approved_at' => now()]);

        $this->assertSame(0, User::query()->where('is_admin', true)->count());
        $this->assertSame(2, User::query()->count());
        $this->assertFalse(User::query()->where('email', 'eve@example.com')->sole()->isApproved());
    }

    public function test_the_console_command_makes_an_administrator(): void
    {
        $user = User::factory()->create();

        $this->artisan('narvi:admin', ['email' => 'nobody@example.com'])->assertExitCode(1);

        $this->artisan('narvi:admin', ['email' => $user->email])
            ->expectsConfirmation('Make this user an administrator?', 'no')
            ->assertExitCode(1);
        $this->assertFalse($user->refresh()->is_admin);

        $this->artisan('narvi:admin', ['email' => $user->email])
            ->expectsConfirmation('Make this user an administrator?', 'yes')
            ->assertExitCode(0);
        $this->assertTrue($user->refresh()->is_admin);
    }

    public function test_the_console_command_refuses_an_unverified_account_unless_told_to_vouch_for_it(): void
    {
        $user = User::factory()->unverified()->unapproved()->create();

        $this->artisan('narvi:admin', ['email' => $user->email])->assertExitCode(1);
        $this->assertFalse($user->refresh()->is_admin);

        $this->artisan('narvi:admin', ['email' => $user->email, '--mark-verified' => true])
            ->expectsConfirmation('Make this user an administrator?', 'yes')
            ->assertExitCode(0);

        $user->refresh();
        $this->assertTrue($user->is_admin);
        $this->assertTrue($user->isApproved());
        $this->assertTrue($user->hasVerifiedEmail());
    }

    public function test_a_provider_can_be_configured_and_its_secret_never_comes_back(): void
    {
        $this->admin();

        $this->put(route('authentication.update', 'google'), $this->payload([
            'allowed_domains' => ' @Acme.com, example.org  acme.com ',
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $provider = AuthProvider::query()->sole();
        $this->assertTrue($provider->enabled);
        $this->assertSame(['acme.com', 'example.org'], $provider->allowed_domains);
        $this->assertSame('s3cret', $provider->client_secret);
        $this->assertStringNotContainsString('s3cret', (string) DB::table('auth_providers')->value('client_secret'), 'Stored encrypted.');

        $this->get(route('authentication.edit'))
            ->assertDontSee('s3cret')
            ->assertInertia(fn (Assert $page) => $page
                ->has('providers', count(AuthProvider::DRIVERS))
                ->where('providers.0', [
                    'driver' => 'google',
                    'label' => 'Google',
                    'enabled' => true,
                    'clientId' => 'id-123',
                    'hasSecret' => true,
                    'allowedDomains' => ['acme.com', 'example.org'],
                    'callbackUrl' => route('auth.provider.callback', 'google'),
                ])
                ->where('providers.1.enabled', false)
                ->where('providers.1.hasSecret', false)
            );
    }

    public function test_an_empty_secret_keeps_the_stored_one(): void
    {
        $this->admin();
        $this->put(route('authentication.update', 'google'), $this->payload());

        $this->put(route('authentication.update', 'google'), $this->payload(['client_secret' => '', 'client_id' => 'id-456']))
            ->assertSessionHasNoErrors();

        $provider = AuthProvider::query()->sole();
        $this->assertSame('s3cret', $provider->client_secret);
        $this->assertSame('id-456', $provider->client_id);
    }

    public function test_a_provider_cannot_be_enabled_while_incomplete(): void
    {
        $this->admin();

        foreach (['client_id', 'client_secret', 'allowed_domains'] as $field) {
            $this->put(route('authentication.update', 'google'), $this->payload([$field => '']))
                ->assertSessionHasErrors($field);
        }

        $this->assertSame(0, AuthProvider::query()->count());
    }

    public function test_it_can_be_saved_disabled_and_incomplete(): void
    {
        $this->admin();

        $this->put(route('authentication.update', 'github'), ['enabled' => false, 'client_id' => 'draft'])
            ->assertSessionHasNoErrors();

        $this->assertFalse(AuthProvider::query()->sole()->enabled);
    }

    public function test_domains_must_be_plain_domains(): void
    {
        $this->admin();

        foreach (['acme', '*.acme.com', 'ada@acme.com', 'http://acme.com', 'acme..com', '-acme.com'] as $domain) {
            $this->put(route('authentication.update', 'google'), $this->payload(['allowed_domains' => $domain]))
                ->assertSessionHasErrors();
        }

        $this->assertSame(0, AuthProvider::query()->count());
    }

    public function test_unsupported_drivers_do_not_exist(): void
    {
        $this->admin();

        // Not 404: the fallback route makes any unknown path a possible page of the site, which only answers GET.
        $this->put('/settings/authentication/facebook', $this->payload())->assertMethodNotAllowed();

        $this->assertSame(0, AuthProvider::query()->count());
    }

    private function admin(): void
    {
        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => time()]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'enabled' => true,
            'client_id' => 'id-123',
            'client_secret' => 's3cret',
            'allowed_domains' => 'acme.com',
            ...$overrides,
        ];
    }
}
