<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UsersTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_unapproved_account_is_sent_to_the_401_page(): void
    {
        $this->actingAs(User::factory()->unapproved()->create());

        foreach (['dashboard', 'profile.edit', 'security.edit', 'appearance.edit'] as $route) {
            $this->get(route($route))->assertRedirect(route('approval.pending'));
        }

        $this->get(route('approval.pending'))
            ->assertUnauthorized()
            ->assertInertia(fn (Assert $page) => $page->component('auth/approval-pending'));
    }

    public function test_an_unapproved_account_cannot_change_anything_in_the_panel(): void
    {
        $user = User::factory()->unapproved()->create(['name' => 'Before']);

        $this->actingAs($user)
            ->patch(route('profile.update'), ['name' => 'After', 'email' => $user->email])
            ->assertRedirect(route('approval.pending'));

        $this->assertSame('Before', $user->refresh()->name);
    }

    public function test_the_401_page_is_only_for_accounts_that_are_waiting(): void
    {
        $this->get(route('approval.pending'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->get(route('approval.pending'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_only_administrators_manage_users(): void
    {
        $user = User::factory()->unapproved()->create();
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);

        $this->get(route('users.index'))->assertForbidden();
        $this->put(route('users.approve', $user))->assertForbidden();
        $this->delete(route('users.revoke', $user))->assertForbidden();
        $this->put(route('users.registration'), ['open' => false])->assertForbidden();

        $this->assertFalse($user->refresh()->isApproved());
        $this->post(route('logout'));
        $this->get(route('register'))->assertOk();
    }

    public function test_an_administrator_approves_and_revokes_accounts(): void
    {
        $this->admin();
        $user = User::factory()->unapproved()->create();

        $this->get(route('users.index'))->assertInertia(fn (Assert $page) => $page
            ->component('settings/users')
            ->where('registrationOpen', true)
            ->has('users.data', 2)
            ->where('users.data.0.id', $user->id)
            ->where('users.data.0.approved', false)
        );

        $this->put(route('users.approve', $user))->assertRedirect();
        $this->assertTrue($user->refresh()->isApproved());

        $this->delete(route('users.revoke', $user))->assertRedirect();
        $this->assertFalse($user->refresh()->isApproved());
    }

    public function test_an_account_with_an_unverified_email_cannot_be_approved(): void
    {
        $this->admin();
        $user = User::factory()->unverified()->unapproved()->create();

        $this->put(route('users.approve', $user))->assertUnprocessable();

        $this->assertFalse($user->refresh()->isApproved());
    }

    public function test_an_administrator_cannot_be_revoked(): void
    {
        $admin = $this->admin();

        $this->delete(route('users.revoke', $admin))->assertForbidden();

        $this->assertTrue($admin->refresh()->isApproved());
    }

    public function test_a_new_registration_waits_for_approval(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Ada',
            'email' => 'ada@example.com',
            'password' => 'a-long-password-1A!',
            'password_confirmation' => 'a-long-password-1A!',
        ]);

        $this->assertFalse(User::query()->sole()->isApproved());
    }

    public function test_closing_registration_removes_the_registration_pages(): void
    {
        $this->admin();
        $this->put(route('users.registration'), ['open' => false])->assertRedirect();
        $this->post(route('logout'));

        $this->get(route('register'))->assertNotFound();
        $this->post(route('register.store'), [
            'name' => 'Ada',
            'email' => 'ada@example.com',
            'password' => 'a-long-password-1A!',
            'password_confirmation' => 'a-long-password-1A!',
        ])->assertNotFound();
        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('canRegister', false));

        $this->assertSame(1, User::query()->count());
    }

    public function test_registration_can_be_opened_again(): void
    {
        $this->admin();
        $this->put(route('users.registration'), ['open' => false]);
        $this->put(route('users.registration'), ['open' => true]);
        $this->post(route('logout'));

        $this->get(route('register'))->assertOk();
        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('canRegister', true));
    }

    private function admin(): User
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

        return $admin;
    }
}
