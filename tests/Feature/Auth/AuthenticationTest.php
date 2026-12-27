<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered()
    {
        $response = $this->get(route('login'));

        $response->assertOk();
    }

    public function test_users_can_authenticate_using_the_login_screen()
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_with_two_factor_enabled_are_redirected_to_two_factor_challenge()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $user = User::factory()->withTwoFactor()->create();

        $response = $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('two-factor.login'));
        $response->assertSessionHas('login.id', $user->id);
        $this->assertGuest();
    }

    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_signing_out_makes_the_visited_panel_pages_unreadable(): void
    {
        $user = User::factory()->create();
        $https = fn (string $route): string => 'https://localhost'.route($route, absolute: false);

        foreach (['logout' => 'post', 'profile.destroy' => 'delete'] as $route => $method) {
            $this->actingAs($user);
            $this->get($https('profile.edit'))->assertOk()->assertInertia(fn (Assert $page) => $this->assertTrue($page->toArray()['encryptHistory'] ?? false));
            // The browser cannot encrypt without HTTPS.
            $this->get('http://localhost/settings/profile')->assertOk()->assertInertia(fn (Assert $page) => $this->assertArrayNotHasKey('encryptHistory', $page->toArray()));

            $this->$method($https($route), ['password' => 'password'])->assertRedirect()->assertSessionHasNoErrors();

            $this->get($https('home'))->assertInertia(fn (Assert $page) => $this->assertTrue($page->toArray()['clearHistory'] ?? false));
            $this->get($https('home'))->assertInertia(fn (Assert $page) => $this->assertArrayNotHasKey('clearHistory', $page->toArray()));
        }
    }

    public function test_users_are_rate_limited()
    {
        $user = User::factory()->create();

        RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

        // Also with the right password.
        $credentials = ['email' => $user->email, 'password' => 'password'];

        $this->freezeSecond();
        $this->from(route('login'))->post(route('login.store'), $credentials)
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Too many attempts. Try again in 60 seconds.']);
        $this->post(route('login.store'), $credentials, ['Accept-Language' => 'it'])
            ->assertSessionHasErrors(['email' => 'Troppi tentativi. Riprova tra 60 secondi.']);
        $this->postJson(route('login.store'), $credentials)->assertTooManyRequests()->assertHeader('Retry-After', '60');
        $this->assertGuest();
    }

    public function test_the_passkey_sign_in_says_how_long_to_wait(): void
    {
        $this->freezeSecond();
        $try = fn (): TestResponse => $this->postJson(route('passkey.login'), ['credential' => ['id' => 'a']], ['Accept-Language' => 'it']);

        for ($i = 0; $i < 10; $i++) {
            $try()->assertUnprocessable();
        }

        $try()->assertTooManyRequests()->assertHeader('Retry-After', '60')->assertJsonPath('message', 'Troppi tentativi. Riprova tra 60 secondi.');
    }
}
