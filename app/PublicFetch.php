<?php

namespace App;

use Closure;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/**
 * Reads an address that a person typed or an agent sent, and never one inside the network of the server. The name is looked up here, every address it has must be public, and the connection
 * goes only to those: a second answer of the DNS changes nothing. Call it outside a transaction.
 */
final readonly class PublicFetch
{
    private const int REDIRECTS = 3;

    /** For all of it, redirects included. PHP cannot stop a question to the DNS: each waits for as long as the resolver of the server does, by the options "timeout" and "attempts" of its resolv.conf. */
    private const int SECONDS = 15;

    /** IPv4 that is not on the public internet by the registry of IANA, multicast, and the address at which Azure answers its own machines. */
    private const array NOT_PUBLIC_V4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '168.63.129.16/32', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16',
        '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
    ];

    /** All that is public in IPv6. What wraps an IPv4 address (::ffff:0:0/96, 64:ff9b::/96), unique local, link-local and multicast are outside. */
    private const string PUBLIC_V6 = '2000::/3';

    /** Inside of it: special uses with Teredo, documentation, 6to4. */
    private const array NOT_PUBLIC_V6 = ['2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20'];

    /**
     * @param  (Closure(string): list<string>)|null  $lookUp  the addresses of a name, for a test
     */
    public function __construct(private ?Closure $lookUp = null) {}

    /**
     * The address in the form that read() takes, without looking anything up.
     *
     * @throws FetchRefused
     */
    public static function check(string $address): string
    {
        // Strict on purpose: what this lets through, curl reads in the same way. A number such as 2130706433 or 0x7f.1 is an IPv4 address for curl, so the last part of the name begins with a letter.
        if (preg_match('@^https://((?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z](?:[a-z0-9-]*[a-z0-9])?)(?::443)?([/?][!-~]*)?$@iD', $address, $part) !== 1 || strlen($part[1]) > 253 || strlen($address) > 2000) {
            throw new FetchRefused(__('Write an address that begins with https:// and has the name of a site, without a user, a password or a port.'));
        }

        $rest = explode('#', $part[2] ?? '')[0];

        if (str_contains($rest, '\\')) {
            throw new FetchRefused(__('The address has a sign that no address has.'));
        }

        return 'https://'.strtolower($part[1]).(str_starts_with($rest, '/') ? '' : '/').$rest;
    }

    /**
     * What the address answers, as text that nobody trusts.
     *
     * @throws FetchRefused
     */
    public function read(string $address, int $maxBytes): string
    {
        $end = microtime(true) + self::SECONDS;
        $address = self::check($address);

        for ($redirects = 0; $redirects <= self::REDIRECTS; $redirects++) {
            $response = $this->ask($address, $maxBytes, $end);

            if (! in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                if (! $response->successful()) {
                    throw new FetchRefused(__('It answered with the error :status.', ['status' => $response->status()]));
                }

                return strlen($body = $response->body()) <= $maxBytes ? $body : throw self::tooLarge();
            }

            try {
                $next = (string) UriResolver::resolve(new Uri($address), new Uri($response->header('Location')));
            } catch (Throwable) {
                $next = '';
            }

            try {
                $address = self::check($next);
            } catch (FetchRefused) {
                throw new FetchRefused(__('It leads to an address that is not read, such as one without https.'));
            }
        }

        throw new FetchRefused(__('It leads from one address to another too many times.'));
    }

    private function ask(string $address, int $maxBytes, float $end): Response
    {
        $host = (string) parse_url($address, PHP_URL_HOST);
        $ips = $this->publicAddresses($host, $end);
        $left = (int) ceil($end - microtime(true));

        if ($left < 1) {
            throw self::tooSlow();
        }

        try {
            $isTooLarge = false;
            $response = Http::withUserAgent('Narvi')->connectTimeout(min(5, $left))->timeout($left)->withoutRedirecting()->withOptions([
                // A proxy would look the name up again.
                'proxy' => '',
                'protocols' => ['https'],
                // A small answer that unpacks to a huge one.
                'decode_content' => false,
                'progress' => function (int $total, int $received) use ($maxBytes, &$isTooLarge): void {
                    if (max($total, $received) > $maxBytes) {
                        $isTooLarge = true;

                        throw self::tooLarge();
                    }
                },
                'curl' => [CURLOPT_RESOLVE => ["$host:443:".implode(',', array_map(fn (string $ip): string => str_contains($ip, ':') ? "[$ip]" : $ip, $ips))]],
            ])->get($address);
        } catch (Throwable $exception) {
            // What the client says holds the address, so it goes nowhere.
            throw match (true) {
                $isTooLarge => self::tooLarge(),
                ! $exception instanceof ConnectionException => new FetchRefused(__('It could not be read.')),
                preg_match('/cURL error (?:35|51|58|60|77|83|90|91)\b/', $exception->getMessage()) === 1 => new FetchRefused(__('Its certificate is not valid, or the connection is not secure.')),
                preg_match('/cURL error 28\b/', $exception->getMessage()) === 1 => self::tooSlow(),
                default => new FetchRefused(__('Nothing answers there now.')),
            };
        }

        $reached = $response->handlerStats()['primary_ip'] ?? '';

        if ($reached !== '' && ! in_array(inet_pton($reached), array_map(inet_pton(...), $ips), true)) {
            throw self::notPublic();
        }

        return $response;
    }

    /**
     * @return non-empty-list<string>
     */
    private function publicAddresses(string $host, float $end): array
    {
        $ips = $this->lookUp === null ? self::lookUp($host, $end) : ($this->lookUp)($host);

        if ($ips === []) {
            throw new FetchRefused(__('No site has this name.'));
        }

        // One that is not is enough: the name was made to lead inside.
        return array_all($ips, self::isPublic(...)) ? $ips : throw self::notPublic();
    }

    public static function isPublic(string $ip): bool
    {
        return match (true) {
            filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false => ! IpUtils::checkIp($ip, self::NOT_PUBLIC_V4),
            filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false => IpUtils::checkIp($ip, self::PUBLIC_V6) && ! IpUtils::checkIp($ip, self::NOT_PUBLIC_V6),
            default => false,
        };
    }

    /**
     * @return list<string>
     */
    private static function lookUp(string $host, float $end): array
    {
        // The dot at the end: the server adds no domain of its own.
        $records = @dns_get_record("$host.", DNS_A) ?: [];

        if (microtime(true) >= $end) {
            throw self::tooSlow();
        }

        $records = [...$records, ...@dns_get_record("$host.", DNS_AAAA) ?: []];

        return array_values(array_filter(array_map(fn (array $record): mixed => $record['ip'] ?? $record['ipv6'] ?? null, $records), is_string(...)));
    }

    private static function notPublic(): FetchRefused
    {
        return new FetchRefused(__('This address is not on the public internet, so it is not read.'));
    }

    private static function tooLarge(): FetchRefused
    {
        return new FetchRefused(__('It is larger than what is read.'), FetchRefused::TOO_LARGE);
    }

    private static function tooSlow(): FetchRefused
    {
        return new FetchRefused(__('It did not answer in time.'));
    }
}
