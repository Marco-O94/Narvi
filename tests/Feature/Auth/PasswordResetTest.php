<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::resetPasswords());
    }

    public function test_reset_password_link_screen_can_be_rendered()
    {
        $response = $this->get(route('password.request'));

        $response->assertOk();
    }

    public function test_reset_password_link_can_be_requested()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_the_link_leads_to_the_site_whatever_host_the_request_names()
    {
        Notification::fake();
        config(['app.url' => 'https://site.example']);
        $user = User::factory()->create();

        $this->post('http://forged.example/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, fn ($notification) => str_starts_with($notification->toMail($user)->actionUrl, 'https://site.example/reset-password/'));
    }

    public function test_reset_password_screen_can_be_rendered()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get(route('password.reset', $notification->token));

            $response->assertOk();

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token()
    {
        Notification::fake();

        $user = User::factory()->create();
        $user->createToken('Issued before the reset');

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post(route('password.update'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_password_cannot_be_reset_with_invalid_token(): void
    {
        $user = User::factory()->create();

        $response = $this->post(route('password.update'), [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ]);

        $response->assertSessionHasErrors('email');
    }

    public function test_no_answer_tells_who_has_an_account(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        // The second time within a minute no link is sent.
        foreach ([$user->email, $user->email, 'nobody@example.com'] as $email) {
            $this->from(route('password.request'))->post(route('password.email'), ['email' => $email])
                ->assertRedirect(route('password.request'))
                ->assertSessionHasNoErrors()
                ->assertSessionHas('status', __('passwords.sent'));
            $this->postJson(route('password.email'), ['email' => $email])->assertOk()->assertExactJson(['message' => __('passwords.sent')]);

            $this->post(route('password.update'), ['token' => 'wrong', 'email' => $email, 'password' => 'a-long-password-1A!', 'password_confirmation' => 'a-long-password-1A!'])
                ->assertSessionHasErrors(['email' => __('passwords.token')]);
            $this->flushSession();
        }

        Notification::assertCount(1);
    }

    public function test_a_mail_that_cannot_be_sent_does_not_tell_who_has_an_account(): void
    {
        Exceptions::fake();
        config(['mail.default' => 'broken', 'mail.mailers.broken' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1]]);
        $user = User::factory()->create();

        foreach (['nobody@example.com' => 0, $user->email => 1] as $email => $failures) {
            $this->from(route('password.request'))->post(route('password.email'), ['email' => $email])
                ->assertRedirect(route('password.request'))
                ->assertSessionHasNoErrors()
                ->assertSessionHas('status', __('passwords.sent'));
            Exceptions::assertReportedCount($failures);
            $this->flushSession();
        }

        Exceptions::assertReported(TransportException::class);
    }

    public function test_the_mail_is_in_the_language_of_the_page_for_an_account_that_chose_none(): void
    {
        config(['mail.default' => 'array']);
        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email], ['Accept-Language' => 'it']);

        $this->assertSame('Reimposta la tua password', Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage()->getSubject());
    }
}
