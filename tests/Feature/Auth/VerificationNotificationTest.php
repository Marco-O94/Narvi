<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;
use Tests\TestCase;

class VerificationNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::emailVerification());
    }

    public function test_sends_verification_notification(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect(route('home'));

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_the_link_leads_to_the_site_whatever_host_the_request_names_and_verifies_there(): void
    {
        Notification::fake();
        config(['app.url' => 'https://site.example']);
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->post('http://forged.example/email/verification-notification');

        $url = '';
        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user, &$url): bool {
            $url = $notification->toMail($user)->actionUrl;

            return str_starts_with($url, 'https://site.example/email/verify/');
        });

        $this->get(str_replace('expires=', 'expires=9', $url))->assertForbidden();
        $this->assertFalse($user->refresh()->hasVerifiedEmail());

        // Behind a proxy that ends TLS and is not trusted, the request says http.
        $this->get(str_replace('https://', 'http://', $url))->assertRedirect();
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
    }

    public function test_does_not_send_verification_notification_if_email_is_verified(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect(route('dashboard', absolute: false));

        Notification::assertNothingSent();
    }
}
