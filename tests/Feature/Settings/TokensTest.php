<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TokensTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_creates_a_token_and_sees_its_secret_once(): void
    {
        $this->signIn($user = User::factory()->create());
        $day = now()->addDay()->toDateString();

        $response = $this->post(route('tokens.store'), ['name' => 'Agent', 'scope' => 'write', 'expires_on' => $day])
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/tokens')
                ->has('tokens.data', 1)
                ->where('tokens.data.0.name', 'Agent')
                ->where('tokens.data.0.scope', 'write')
                ->where('tokens.data.0.lastUsedAt', null)
                ->where('tokens.data.0.expiresAt', $day)
                ->where('tokens.data.0.expired', false));

        $token = PersonalAccessToken::query()->sole();
        $secret = $response->inertiaPage()['flash']['secret'];
        $this->assertTrue($token->tokenable->is($user));
        $this->assertSame(['read', 'write'], $token->abilities);
        $this->assertTrue($token->is(PersonalAccessToken::findToken($secret)));
        $this->assertStringNotContainsString($secret, (string) json_encode(session()->all()));

        $again = $this->get(route('tokens.index'))->assertInertia(fn (Assert $page) => $page->has('tokens.data', 1)->missing('auth.user.tokens'));

        foreach ([$secret, $token->token] as $hidden) {
            $this->assertStringNotContainsString($hidden, $again->getContent());
        }
    }

    public function test_a_token_needs_a_confirmed_password(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('tokens.index'))->assertRedirect(route('password.confirm'));
        $this->post(route('tokens.store'), ['name' => 'Agent', 'scope' => 'read'])->assertRedirect(route('password.confirm'));

        $this->assertDatabaseEmpty('personal_access_tokens');
    }

    public function test_only_users_of_the_panel_reach_the_page(): void
    {
        $this->post(route('tokens.store'))->assertRedirect(route('login'));

        $this->signIn(User::factory()->unapproved()->create());
        $this->post(route('tokens.store'), ['name' => 'Agent', 'scope' => 'read'])->assertRedirect(route('approval.pending'));

        $this->signIn(User::factory()->unverified()->create());
        $this->post(route('tokens.store'), ['name' => 'Agent', 'scope' => 'read'])->assertRedirect(route('verification.notice'));

        $this->assertDatabaseEmpty('personal_access_tokens');
    }

    /**
     * @param  array<string, mixed>  $values
     */
    #[DataProvider('refused')]
    public function test_values_that_are_not_valid_are_refused(array $values, string $field): void
    {
        $this->signIn(User::factory()->create());

        $this->post(route('tokens.store'), ['name' => 'Agent', 'scope' => 'read', ...$values])->assertSessionHasErrors($field);

        $this->assertDatabaseEmpty('personal_access_tokens');
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function refused(): array
    {
        return [
            'no name' => [['name' => ''], 'name'],
            'NUL in the name' => [['name' => "a\0b"], 'name'],
            'unknown scope' => [['scope' => '*'], 'scope'],
            'list as scope' => [['scope' => ['read']], 'scope'],
            'admin scope for an ordinary user' => [['scope' => 'admin'], 'scope'],
            'a day in the past' => [['expires_on' => '2020-01-01'], 'expires_on'],
            'not a day' => [['expires_on' => 'tomorrow'], 'expires_on'],
        ];
    }

    public function test_a_last_day_in_the_past_says_which_day_is_the_first(): void
    {
        $this->signIn(User::factory()->create());

        $this->post(route('tokens.store'), ['name' => 'Agent', 'scope' => 'read', 'expires_on' => '2020-01-01'], ['Accept-Language' => 'it'])
            ->assertSessionHasErrors(['expires_on' => 'Scegli oggi o un giorno successivo.']);
    }

    public function test_an_administrator_can_grant_the_admin_scope_to_their_own_token(): void
    {
        $this->signIn($admin = User::factory()->admin()->create());

        $this->post(route('tokens.store'), ['name' => 'Agent', 'scope' => 'admin'])->assertOk();

        $token = $admin->tokens()->sole();
        $this->assertSame(['read', 'write', 'admin'], $token->abilities);
        $this->assertNull($token->expires_at);
    }

    public function test_a_user_revokes_only_their_own_tokens(): void
    {
        $this->signIn($user = User::factory()->create());
        $own = $user->createToken('Own', ['read'])->accessToken;
        $other = User::factory()->create()->createToken('Other', ['read'])->accessToken;

        $this->delete(route('tokens.destroy', $other))->assertNotFound();
        $this->delete(route('users.tokens.revoke', $other))->assertForbidden();
        $this->assertModelExists($other);

        $this->delete(route('tokens.destroy', $own))->assertRedirect();
        $this->assertModelMissing($own);
    }

    public function test_an_administrator_sees_and_revokes_the_tokens_of_every_user(): void
    {
        $user = User::factory()->unapproved()->create();
        $token = $user->createToken('Agent', ['read', 'write'])->accessToken;
        $this->signIn(User::factory()->admin()->create());

        $response = $this->get(route('users.index'))->assertInertia(fn (Assert $page) => $page
            ->has('tokens.data', 1)
            ->where('tokens.data.0.id', $token->id)
            ->where('tokens.data.0.scope', 'write')
            ->where('tokens.data.0.owner', "$user->name ($user->email)"));
        $this->assertStringNotContainsString($token->token, $response->getContent());

        $this->delete(route('users.tokens.revoke', $token))->assertRedirect();
        $this->assertModelMissing($token);
    }

    public function test_expired_tokens_are_pruned_every_day(): void
    {
        $events = array_filter(
            app(Schedule::class)->events(),
            fn ($event): bool => str_contains((string) $event->command, 'sanctum:prune-expired') && $event->expression === '0 0 * * *',
        );

        $this->assertCount(1, $events);
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }
}
