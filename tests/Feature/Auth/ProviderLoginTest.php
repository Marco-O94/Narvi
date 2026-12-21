<?php

namespace Tests\Feature\Auth;

use App\Models\AuthProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as ProviderUser;
use RuntimeException;
use Tests\TestCase;

class ProviderLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_login_page_lists_only_enabled_providers(): void
    {
        $this->provider('google');
        $this->provider('github', ['enabled' => false]);

        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page
            ->where('providers', [['driver' => 'google', 'label' => 'Google']])
        );
    }

    public function test_unknown_and_disabled_providers_do_not_exist(): void
    {
        $this->provider('github', ['enabled' => false]);

        foreach (['github', 'google', 'facebook'] as $driver) {
            $this->get(route('auth.provider.redirect', $driver))->assertNotFound();
            $this->get(route('auth.provider.callback', $driver))->assertNotFound();
        }
    }

    public function test_an_enabled_provider_redirects_to_its_consent_screen_with_the_stored_credentials(): void
    {
        $this->provider('google');

        $location = $this->get(route('auth.provider.redirect', 'google'))->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith('https://accounts.google.com/', (string) $location);
        $this->assertStringContainsString('client_id=client-id', (string) $location);
        $this->assertStringContainsString(urlencode(route('auth.provider.callback', 'google')), (string) $location);
    }

    public function test_a_new_person_from_an_allowed_domain_gets_a_verified_account(): void
    {
        $this->provider('google');
        $this->fake('google', ['email' => 'Ada@Acme.com', 'name' => 'Ada Lovelace', 'email_verified' => true]);

        $this->get(route('auth.provider.callback', 'google'))->assertRedirect(route('dashboard'));

        $user = User::query()->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('ada@acme.com', $user->email);
        $this->assertSame('Ada Lovelace', $user->name);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertFalse($user->refresh()->is_admin, 'Signing in with a provider never grants administration.');
    }

    public function test_an_existing_user_is_signed_in_without_a_duplicate(): void
    {
        $this->provider('github');
        $user = User::factory()->create(['email' => 'ada@acme.com']);
        $this->fake('github', ['email' => 'ada@acme.com']);

        $this->get(route('auth.provider.callback', 'github'))->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::query()->count());
        $this->assertTrue(Hash::check('password', $user->refresh()->password), 'A verified user keeps their password.');
        $this->assertFalse($user->is_admin);
    }

    public function test_other_domains_are_refused(): void
    {
        $this->provider('google');

        foreach (['ada@other.com', 'ada@mail.acme.com', 'ada@acme.com.evil.org', ''] as $email) {
            $this->fake('google', ['email' => $email, 'email_verified' => true]);

            $this->get(route('auth.provider.callback', 'google'))
                ->assertRedirect(route('login'))
                ->assertSessionHasErrors('email');
        }

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    public function test_an_unverified_google_email_is_refused(): void
    {
        $this->provider('google');

        foreach ([['email_verified' => false], ['email_verified' => 'true'], []] as $claim) {
            $this->fake('google', ['email' => 'ada@acme.com', ...$claim]);

            $this->get(route('auth.provider.callback', 'google'))->assertRedirect(route('login'));
        }

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    public function test_a_failed_exchange_with_the_provider_is_refused(): void
    {
        $this->provider('google');
        Socialite::fake('google', fn () => throw new RuntimeException('invalid state'));

        $this->get(route('auth.provider.callback', 'google'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_two_factor_still_applies(): void
    {
        $this->provider('google');
        $user = User::factory()->withTwoFactor()->create(['email' => 'ada@acme.com']);
        $this->fake('google', ['email' => 'ada@acme.com', 'email_verified' => true]);

        $this->get(route('auth.provider.callback', 'google'))
            ->assertRedirect(route('two-factor.login'))
            ->assertSessionHas('login.id', $user->id);

        $this->assertGuest();
    }

    public function test_an_account_nobody_verified_loses_its_password_when_the_real_owner_signs_in(): void
    {
        $this->provider('google');
        $squatted = User::factory()->unverified()->withTwoFactor()->create(['email' => 'ada@acme.com', 'remember_token' => 'known-token']);
        $squatted->passkeys()->forceCreate(['name' => 'Squatter key', 'credential_id' => 'abc', 'credential' => []]);
        $this->fake('google', ['email' => 'ada@acme.com', 'email_verified' => true]);

        // Signed in directly: the squatter's second factor must not stand in the owner's way.
        $this->get(route('auth.provider.callback', 'google'))->assertRedirect(route('dashboard'));

        $squatted->refresh();
        $this->assertAuthenticatedAs($squatted);
        $this->assertTrue($squatted->hasVerifiedEmail());
        $this->assertFalse(Hash::check('password', $squatted->password));
        $this->assertNotSame('known-token', $squatted->remember_token);
        $this->assertFalse($squatted->hasEnabledTwoFactorAuthentication());
        $this->assertNull($squatted->two_factor_recovery_codes);
        $this->assertSame(0, $squatted->passkeys()->count());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function provider(string $driver, array $attributes = []): AuthProvider
    {
        return AuthProvider::create([
            'driver' => $driver,
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'allowed_domains' => ['acme.com'],
            'enabled' => true,
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function fake(string $driver, array $attributes): void
    {
        Socialite::fake($driver, ProviderUser::fake($attributes));
    }
}
