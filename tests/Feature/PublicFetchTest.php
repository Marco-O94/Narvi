<?php

namespace Tests\Feature;

use App\FetchRefused;
use App\PublicFetch;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicFetchTest extends TestCase
{
    /** @var list<string> the names that were looked up */
    private array $asked = [];

    /**
     * @param  array<string, list<string>>  $names
     */
    private function read(string $address, array $names = [], int $maxBytes = 1000): string
    {
        return new PublicFetch(function (string $host) use ($names): array {
            $this->asked[] = $host;

            return $names[$host] ?? ['93.184.216.34'];
        })->read($address, $maxBytes);
    }

    private function assertRefused(string $says, Closure $try): void
    {
        try {
            $try();
        } catch (FetchRefused $refused) {
            $this->assertStringContainsString($says, $refused->getMessage());

            return;
        }

        $this->fail("It was not refused with \"$says\".");
    }

    #[DataProvider('wrong')]
    public function test_an_address_that_no_portal_gives_is_not_asked(string $address): void
    {
        Http::fake();
        $this->assertRefused('Write an address', fn () => $this->read($address));
        $this->assertSame([], $this->asked);
        Http::assertNothingSent();
    }

    /**
     * @return list<array{string}>
     */
    public static function wrong(): array
    {
        return array_map(fn (string $address): array => [$address], [
            '', 'example.com', 'http://example.com/a.ics', 'ftp://example.com/', 'file:///etc/passwd', 'gopher://example.com/', 'https://example.com:8443/', 'https://user:pass@example.com/', 'https://user@example.com/',
            'https://example.com@localhost/', 'https://localhost/', 'https://127.0.0.1/', 'https://127.1/', 'https://2130706433/', 'https://0x7f.0.0.1/', 'https://0x7f000001/', 'https://a.0x7f/', 'https://[::1]/',
            'https://[::ffff:127.0.0.1]/', 'https://example.com./', 'https://exam ple.com/', "https://example.com/\n", "https://example.com/\r\nHost: a", 'https://example.com\\@localhost/', 'https://éxample.com/', 'https://example.com/é', 'https://-a.com/',
        ]);
    }

    public function test_only_public_addresses_are_public(): void
    {
        foreach (['8.8.8.8', '1.1.1.1', '100.63.255.255', '172.32.0.1', '2606:4700:4700::1111', '2a00:1450:4002::1'] as $ip) {
            $this->assertTrue(PublicFetch::isPublic($ip), $ip);
        }

        foreach ([
            '0.0.0.0', '10.1.2.3', '100.64.0.1', '100.100.100.200', '127.0.0.1', '127.255.255.255', '168.63.129.16', '169.254.169.254', '172.16.0.1', '172.31.255.255', '192.0.0.192', '192.0.2.1', '192.168.1.1', '198.18.0.1', '224.0.0.1', '239.1.1.1', '255.255.255.255',
            '::', '::1', '::127.0.0.1', '::ffff:127.0.0.1', '::ffff:8.8.8.8', '64:ff9b::a9fe:a9fe', '64:ff9b:1::1', '100::1', '2001::1', '2001:db8::1', '2002:7f00:1::1', '3fff::1', 'fc00::1', 'fd00:ec2::254', 'fe80::1', 'fe80::1%lo0', 'ff02::1', 'x', '',
        ] as $ip) {
            $this->assertFalse(PublicFetch::isPublic($ip), $ip);
        }
    }

    public function test_a_name_that_leads_inside_is_never_connected_to(): void
    {
        Http::fake();

        foreach ([['127.0.0.1'], ['169.254.169.254'], ['93.184.216.34', '10.0.0.5'], ['93.184.216.34', 'fd00:ec2::254'], ['::ffff:10.0.0.1']] as $ips) {
            $this->assertRefused('not on the public internet', fn () => $this->read('https://inside.example.com/a.ics', ['inside.example.com' => $ips]));
        }

        $this->assertRefused('No site has this name', fn () => $this->read('https://nobody.example.com/', ['nobody.example.com' => []]));
        Http::assertNothingSent();
    }

    public function test_the_connection_goes_to_the_address_that_was_checked(): void
    {
        $seen = [];
        Http::fake(function (Request $request, array $options) use (&$seen) {
            $seen = $options;

            return Http::response('text');
        });
        $this->assertSame('text', $this->read('https://Example.com/a.ics?s=1#top', ['example.com' => ['93.184.216.34', '2606:2800:220:1::1']]));
        // No second look, by curl or by a proxy, and nothing that unpacks.
        $this->assertSame(['example.com:443:93.184.216.34,[2606:2800:220:1::1]'], $seen['curl'][CURLOPT_RESOLVE]);
        $this->assertSame(['', ['https'], false, false], [$seen['proxy'], $seen['protocols'], $seen['decode_content'], $seen['allow_redirects']]);
        $this->assertLessThanOrEqual(15, $seen['timeout']);
        $this->assertSame(['example.com'], $this->asked);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://example.com/a.ics?s=1' && ! $request->hasHeader('Authorization') && $request->header('User-Agent') === ['Narvi']);
    }

    public function test_each_redirect_is_checked_the_same_way(): void
    {
        Http::fake([
            'one.example.com/*' => Http::response('', 302, ['Location' => '/next']),
            'two.example.com/*' => Http::response('', 301, ['Location' => 'https://three.example.com/a']),
            'three.example.com/*' => Http::response('there'),
            'plain.example.com/*' => Http::response('', 302, ['Location' => 'http://three.example.com/']),
            'number.example.com/*' => Http::response('', 302, ['Location' => 'https://169.254.169.254/latest/meta-data']),
            'none.example.com/*' => Http::response('', 302),
        ]);
        $this->assertSame('there', $this->read('https://two.example.com/'));
        $this->assertSame(['two.example.com', 'three.example.com'], $this->asked);
        $this->assertRefused('too many times', fn () => $this->read('https://one.example.com/'));
        $this->assertRefused('not on the public internet', fn () => $this->read('https://two.example.com/', ['three.example.com' => ['10.0.0.1']]));
        $this->assertRefused('without https', fn () => $this->read('https://plain.example.com/'));
        $this->assertRefused('without https', fn () => $this->read('https://number.example.com/'));
    }

    public function test_what_goes_wrong_is_said_without_the_address_and_the_answer(): void
    {
        Http::fake([
            'large.example.com/*' => Http::response(str_repeat('a', 1001)),
            'gone.example.com/*' => Http::response('SECRET-BODY', 404),
            'slow.example.com/*' => fn () => throw new ConnectionException('cURL error 28: Operation timed out for https://slow.example.com/SECRET'),
            'bad.example.com/*' => fn () => throw new ConnectionException('cURL error 60: SSL certificate problem for https://bad.example.com/SECRET'),
            'off.example.com/*' => fn () => throw new ConnectionException('cURL error 7: Failed to connect for https://off.example.com/SECRET'),
        ]);

        foreach (['large' => 'It is larger than what is read.', 'gone' => 'It answered with the error 404.', 'slow' => 'It did not answer in time.', 'bad' => 'Its certificate is not valid, or the connection is not secure.', 'off' => 'Nothing answers there now.'] as $name => $says) {
            try {
                $this->read("https://$name.example.com/SECRET");
                $this->fail($name);
            } catch (FetchRefused $refused) {
                $this->assertSame([$says, null], [$refused->getMessage(), $refused->getPrevious()]);
            }
        }
    }
}
