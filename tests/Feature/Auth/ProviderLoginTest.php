<?php

namespace Tests\Feature\Auth;

use App\Models\AuthProvider;
use App\Models\Setting;
use App\Models\User;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GithubProvider;
use Laravel\Socialite\Two\User as ProviderUser;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_an_enabled_provider_that_is_not_complete_does_not_exist(): void
    {
        foreach (['client_id' => null, 'client_secret' => null, 'allowed_domains' => []] as $attribute => $value) {
            $provider = $this->provider('google', [$attribute => $value]);

            $this->get(route('auth.provider.redirect', 'google'))->assertNotFound();
            $this->get(route('auth.provider.callback', 'google'))->assertNotFound();
            $provider->delete();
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
        $this->fake('google', ['email' => 'Ada@Acme.com', 'name' => 'Ada Lovelace', 'email_verified' => true, 'hd' => 'acme.com']);

        $this->get(route('auth.provider.callback', 'google'))->assertRedirect(route('dashboard'));

        $user = User::query()->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('ada@acme.com', $user->email);
        $this->assertSame('Ada Lovelace', $user->name);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertFalse($user->refresh()->is_admin, 'Signing in with a provider never grants administration.');
        $this->assertFalse($user->isApproved(), 'A new account waits for an administrator.');
    }

    public function test_a_new_account_is_stopped_at_the_door_of_the_panel(): void
    {
        $this->provider('github');
        $this->fake('github', ['email' => 'ada@acme.com']);

        $this->get(route('auth.provider.callback', 'github'))->assertRedirect(route('dashboard'));

        $this->get(route('dashboard'))->assertRedirect(route('approval.pending'));
        $this->get(route('approval.pending'))->assertUnauthorized();
    }

    public function test_closed_registration_does_not_stop_people_from_an_allowed_domain(): void
    {
        Setting::write(Setting::REGISTRATION_OPEN, false);
        $this->provider('github');
        $this->fake('github', ['email' => 'ada@acme.com']);

        $this->get(route('auth.provider.callback', 'github'))->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs(User::query()->sole());
    }

    public function test_signing_in_changes_the_session_id_and_returns_to_the_page_that_was_asked_for(): void
    {
        $this->provider('github');
        $this->get(route('admin.pages.index'))->assertRedirect(route('login'));
        $id = session()->getId();
        $this->withCookie(config('session.cookie'), $id);

        // Proof that the cookie counts: a refusal keeps the session.
        $this->fake('github', ['email' => 'ada@other.com']);
        $this->get(route('auth.provider.callback', 'github'))->assertRedirect(route('login'));
        $this->assertSame($id, session()->getId());

        $this->fake('github', ['email' => 'ada@acme.com']);
        $this->get(route('auth.provider.callback', 'github'))->assertRedirect(route('admin.pages.index'));
        $this->assertNotSame($id, session()->getId());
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
            $this->fake('google', ['email' => $email, 'email_verified' => true, 'hd' => str($email)->afterLast('@')->toString()]);

            $this->get(route('auth.provider.callback', 'google'))
                ->assertRedirect(route('login'))
                ->assertSessionHasErrors('email');
        }

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    public function test_github_addresses_of_other_domains_are_refused(): void
    {
        $this->provider('github');
        $this->fake('github', ['email' => 'ada@other.com']);

        $this->get(route('auth.provider.callback', 'github'))->assertRedirect(route('login'))->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    public function test_a_known_account_whose_address_left_the_allowed_domains_is_refused(): void
    {
        $this->provider('github');
        $user = User::factory()->create(['email' => 'ada@acme.com']);
        $user->identities()->create(['driver' => 'github', 'subject' => 'gh-1']);
        $this->fake('github', ['id' => 'gh-1', 'email' => 'ada@other.com']);

        $this->get(route('auth.provider.callback', 'github'))->assertRedirect(route('login'))->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_an_unverified_google_email_is_refused(): void
    {
        $this->provider('google');

        foreach ([['email_verified' => false], ['email_verified' => 'true'], []] as $claim) {
            $this->fake('google', ['email' => 'ada@acme.com', 'hd' => 'acme.com', ...$claim]);

            $this->get(route('auth.provider.callback', 'google'))->assertRedirect(route('login'));
        }

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    public function test_google_must_state_that_it_manages_the_domain(): void
    {
        $this->provider('google');

        foreach ([[], ['hd' => 'other.com']] as $claim) {
            $this->fake('google', ['email' => 'ada@acme.com', 'email_verified' => true, ...$claim]);

            $this->get(route('auth.provider.callback', 'google'))->assertRedirect(route('login'));
        }

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    public function test_personal_gmail_addresses_need_no_hosted_domain(): void
    {
        $this->provider('google', ['allowed_domains' => ['gmail.com']]);
        $this->fake('google', ['email' => 'ada@gmail.com', 'email_verified' => true]);

        $this->get(route('auth.provider.callback', 'google'))->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
    }

    public function test_sign_in_follows_the_provider_account_not_the_address(): void
    {
        $this->provider('github');

        $this->fake('github', ['id' => 'gh-1', 'email' => 'ada@acme.com']);
        $this->get(route('auth.provider.callback', 'github'));
        $ada = User::query()->sole();
        $this->post(route('logout'));

        // The same GitHub account, after changing its address, is still Ada.
        $this->fake('github', ['id' => 'gh-1', 'email' => 'ada.lovelace@acme.com']);
        $this->get(route('auth.provider.callback', 'github'));
        $this->assertAuthenticatedAs($ada);
        $this->assertSame('ada@acme.com', $ada->refresh()->email);
        $this->post(route('logout'));

        // A different GitHub account that now holds Ada's old address is not Ada.
        $this->fake('github', ['id' => 'gh-2', 'email' => 'ada@acme.com']);
        $this->get(route('auth.provider.callback', 'github'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame(1, User::query()->count());
    }

    public function test_a_known_account_that_takes_the_address_of_another_user_is_still_itself(): void
    {
        $this->provider('github');
        $ada = User::factory()->create(['email' => 'ada@acme.com']);
        $ada->identities()->create(['driver' => 'github', 'subject' => 'gh-ada']);
        $grace = User::factory()->create(['email' => 'grace@acme.com']);

        $this->fake('github', ['id' => 'gh-ada', 'email' => 'grace@acme.com']);
        $this->get(route('auth.provider.callback', 'github'));

        $this->assertAuthenticatedAs($ada);
        $this->assertSame('ada@acme.com', $ada->refresh()->email);
        $this->assertSame(0, $grace->identities()->count());
    }

    public function test_a_known_account_does_not_verify_the_address_its_user_chose_here(): void
    {
        $this->provider('github');
        $user = User::factory()->unverified()->create(['email' => 'grace@acme.com']);
        $user->identities()->create(['driver' => 'github', 'subject' => 'gh-ada']);

        $this->fake('github', ['id' => 'gh-ada', 'email' => 'ada@acme.com']);
        $this->get(route('auth.provider.callback', 'github'));

        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->refresh()->hasVerifiedEmail());
        $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
    }

    public function test_reclaiming_an_account_cuts_off_the_provider_accounts_of_whoever_held_it(): void
    {
        $this->provider('github');
        $this->provider('google');

        // Mallory signs in with GitHub, is made an administrator, then points the account at Ada's address.
        $this->fake('github', ['id' => 'gh-mallory', 'email' => 'mallory@acme.com']);
        $this->get(route('auth.provider.callback', 'github'));
        $account = User::query()->sole();
        $account->forceFill(['email' => 'ada@acme.com', 'email_verified_at' => null, 'is_admin' => true, 'approved_at' => now()])->save();
        $this->post(route('logout'));

        // Ada, the owner of that address, signs in with Google and gets the account.
        $this->fake('google', ['id' => 'g-ada', 'email' => 'ada@acme.com', 'email_verified' => true, 'hd' => 'acme.com']);
        $this->get(route('auth.provider.callback', 'google'));
        $this->assertAuthenticatedAs($account);
        $account->refresh();
        $this->assertFalse($account->is_admin);
        $this->assertFalse($account->isApproved());
        $this->assertSame(['google'], $account->identities()->pluck('driver')->all());
        $this->post(route('logout'));

        // Mallory's GitHub account no longer opens it.
        $this->fake('github', ['id' => 'gh-mallory', 'email' => 'mallory@acme.com']);
        $this->get(route('auth.provider.callback', 'github'));
        $this->assertNotSame($account->id, auth()->id());
    }

    public function test_an_unverified_account_cannot_keep_the_owner_out_with_the_same_provider(): void
    {
        $this->provider('github');
        $squatted = User::factory()->unverified()->create(['email' => 'ada@acme.com']);
        $squatted->identities()->create(['driver' => 'github', 'subject' => 'gh-mallory']);

        $this->fake('github', ['id' => 'gh-ada', 'email' => 'ada@acme.com']);
        $this->get(route('auth.provider.callback', 'github'));

        $this->assertAuthenticatedAs($squatted);
        $this->assertSame(['gh-ada'], $squatted->identities()->pluck('subject')->all());
    }

    public function test_a_provider_account_without_an_id_is_refused(): void
    {
        $this->provider('github');
        $this->fake('github', ['id' => '', 'email' => 'ada@acme.com']);

        $this->get(route('auth.provider.callback', 'github'))->assertRedirect(route('login'));

        $this->assertGuest();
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

    /**
     * @param  array<string, string>  $session
     * @param  array<string, string>  $query
     */
    #[DataProvider('states')]
    public function test_only_the_state_of_this_session_is_accepted(array $session, array $query, bool $isAccepted): void
    {
        $this->provider('github');
        $this->answerAsGithub([['email' => 'ada@acme.com', 'primary' => true, 'verified' => true]]);

        $this->withSession($session)
            ->get(route('auth.provider.callback', ['driver' => 'github', 'code' => 'code', ...$query]))
            ->assertRedirect(route($isAccepted ? 'dashboard' : 'login'));

        $this->assertSame($isAccepted, auth()->check());
        $this->assertSame($isAccepted ? 1 : 0, User::query()->count());
    }

    /**
     * @return array<string, array{array<string, string>, array<string, string>, bool}>
     */
    public static function states(): array
    {
        return [
            'the same' => [['state' => 'mine'], ['state' => 'mine'], true],
            'another' => [['state' => 'mine'], ['state' => 'forged'], false],
            'none in the request' => [['state' => 'mine'], [], false],
            'none in the session' => [[], ['state' => 'forged'], false],
        ];
    }

    public function test_a_github_account_without_a_verified_primary_address_is_refused(): void
    {
        $this->provider('github');
        $this->answerAsGithub([
            ['email' => 'ada@acme.com', 'primary' => true, 'verified' => false],
            ['email' => 'grace@acme.com', 'primary' => false, 'verified' => true],
        ]);

        $this->withSession(['state' => 'mine'])
            ->get(route('auth.provider.callback', ['driver' => 'github', 'code' => 'code', 'state' => 'mine']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    public function test_a_person_who_denies_consent_goes_back_to_the_sign_in_page(): void
    {
        $this->provider('github');
        $this->answerAsGithub(null);

        $this->withSession(['state' => 'mine'])
            ->get(route('auth.provider.callback', ['driver' => 'github', 'error' => 'access_denied', 'state' => 'mine']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_two_factor_still_applies(): void
    {
        $this->provider('google');
        $user = User::factory()->withTwoFactor()->create(['email' => 'ada@acme.com']);
        $this->fake('google', ['email' => 'ada@acme.com', 'email_verified' => true, 'hd' => 'acme.com']);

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
        $squatted->createToken('Squatter token');
        $this->fake('google', ['email' => 'ada@acme.com', 'email_verified' => true, 'hd' => 'acme.com']);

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
        $this->assertSame(0, $squatted->tokens()->count());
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

    /**
     * The real driver, with its checks, and the answers of GitHub made here.
     *
     * @param  list<array{email: string, primary: bool, verified: bool}>|null  $emails  null when GitHub refuses the code
     */
    private function answerAsGithub(?array $emails): void
    {
        $answers = $emails === null ? [new Response(400)] : array_map(fn (array $body): Response => new Response(200, [], (string) json_encode($body)), [
            ['access_token' => 'token'],
            ['id' => 1, 'node_id' => 'node', 'login' => 'ada', 'name' => 'Ada', 'email' => 'public@acme.com', 'avatar_url' => ''],
            $emails,
        ]);
        $manager = Socialite::getFacadeRoot();

        Socialite::fake('github', function () use ($manager, $answers) {
            /** @var GithubProvider $driver */
            $driver = $manager->driver('github');

            return $driver->setHttpClient(new Client(['handler' => HandlerStack::create(new MockHandler($answers))]))->user();
        });
    }
}
