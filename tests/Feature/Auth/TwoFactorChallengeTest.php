<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Tests\TestCase;

class TwoFactorChallengeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
    }

    public function test_two_factor_challenge_redirects_to_login_when_not_authenticated(): void
    {
        $response = $this->get(route('two-factor.login'));

        $response->assertRedirect(route('login'));
    }

    public function test_two_factor_challenge_can_be_rendered(): void
    {
        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $user = User::factory()->withTwoFactor()->create();

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->get(route('two-factor.login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/two-factor-challenge'),
            );
    }

    public function test_a_wrong_code_and_too_many_of_them_are_told_in_the_language_of_the_panel(): void
    {
        $user = User::factory()->withTwoFactor()->create(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP')]);
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
        $this->freezeSecond();
        $try = fn (array $code): TestResponse => $this->from(route('two-factor.login'))->post(route('two-factor.login.store'), $code, ['Accept-Language' => 'it'])->assertRedirect(route('two-factor.login'));

        $try(['recovery_code' => 'wrong'])->assertSessionHasErrors(['recovery_code' => 'Il codice di recupero non è corretto.']);

        for ($i = 0; $i < 4; $i++) {
            $try(['code' => 'wrong'])->assertSessionHasErrors(['code' => 'Il codice di autenticazione non è corretto.']);
        }

        $try(['code' => 'wrong'])->assertSessionHasErrors(['code' => 'Troppi tentativi. Riprova tra 60 secondi.']);
        $try(['recovery_code' => 'recovery-code-1'])->assertSessionHasErrors(['recovery_code' => 'Troppi tentativi. Riprova tra 60 secondi.']);
        $this->assertGuest();
    }
}
