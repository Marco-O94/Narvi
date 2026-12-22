<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    use RefreshDatabase;

    private const array FORWARDED = [
        'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'forged.example', 'X-Forwarded-Port' => '443', 'X-Forwarded-For' => '203.0.113.9', 'X-Forwarded-Prefix' => '/forged',
    ];

    #[DataProvider('untrusted')]
    public function test_nobody_else_chooses_the_scheme_the_host_or_the_address(string $proxies): void
    {
        $this->trust($proxies);
        $this->actingAs(User::factory()->create());

        $this->from10001('/.well-known/passkey-endpoints')->assertJsonPath('enroll', 'http://real.example/settings/security');
        $response = $this->from10001('/admin')->assertOk();

        $this->assertStringNotContainsString('forged.example', (string) $response->getContent());
        $this->assertFalse((bool) $response->getCookie((string) config('session.cookie'), false)?->isSecure());
        $this->assertArrayNotHasKey('encryptHistory', $response->inertiaPage());
        $this->assertSame('10.0.0.1', request()->ip());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function untrusted(): array
    {
        return ['nobody is trusted' => [''], 'only another address is' => ['10.0.0.2, 192.168.0.0/16']];
    }

    #[DataProvider('trusted')]
    public function test_a_listed_proxy_says_who_asks_and_how(string $proxies): void
    {
        $this->trust($proxies);
        $this->actingAs(User::factory()->create());

        $headers = ['X-Forwarded-Host' => 'site.example', 'X-Forwarded-Prefix' => ''] + self::FORWARDED;
        $this->from10001('/.well-known/passkey-endpoints', $headers)->assertJsonPath('enroll', 'https://site.example/settings/security');
        $response = $this->from10001('/admin', $headers)->assertOk();

        $this->assertTrue($response->getCookie((string) config('session.cookie'), false)?->isSecure());
        $this->assertTrue($response->inertiaPage()['encryptHistory']);
        $this->assertSame('203.0.113.9', request()->ip());
    }

    /**
     * @return list<array{string}>
     */
    public static function trusted(): array
    {
        return [['10.0.0.1'], ['192.168.0.1, 10.0.0.0/8'], ['*']];
    }

    public function test_the_limit_on_signing_in_cannot_be_escaped_with_a_forged_address(): void
    {
        $signIn = fn (string $client): TestResponse => $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->postJson('/login', ['email' => 'ada@example.com', 'password' => 'wrong'], ['X-Forwarded-For' => $client]);

        for ($i = 1; $i <= 5; $i++) {
            $signIn("203.0.113.$i")->assertUnprocessable();
        }

        $signIn('203.0.113.6')->assertTooManyRequests();

        // Behind a trusted proxy each visitor has a limit of their own. What a visitor adds before the proxy does is not believed.
        $this->trust('10.0.0.1');
        $signIn('203.0.113.6')->assertUnprocessable();

        for ($i = 1; $i <= 4; $i++) {
            $signIn("198.51.100.$i, 203.0.113.6")->assertUnprocessable();
        }

        $signIn('198.51.100.5, 203.0.113.6')->assertTooManyRequests();
    }

    public function test_what_search_engines_read_never_depends_on_the_request(): void
    {
        config(['app.url' => 'https://site.example']);
        $this->trust('*');
        Page::factory()->create(['path' => '/about']);

        $this->assertStringContainsString('<link rel="canonical" href="https://site.example/about">', (string) $this->from10001('/about')->getContent());
        $this->assertStringContainsString('<loc>https://site.example/about</loc>', (string) $this->from10001('/sitemap.xml')->getContent());
        $this->assertStringContainsString('Sitemap: https://site.example/sitemap.xml', (string) $this->from10001('/robots.txt')->getContent());
    }

    private function trust(string $proxies): void
    {
        $_ENV['TRUSTED_PROXIES'] = $proxies;

        try {
            config(['trustedproxy' => require config_path('trustedproxy.php')]);
        } finally {
            unset($_ENV['TRUSTED_PROXIES']);
        }
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function from10001(string $path, array $headers = self::FORWARDED): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->get("http://real.example$path", $headers);
    }
}
