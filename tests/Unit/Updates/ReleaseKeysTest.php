<?php

namespace Tests\Unit\Updates;

use App\Updates\ReleaseKeys;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ReleaseKeysTest extends TestCase
{
    private const string PAYLOAD = '{"format":1,"notes":"Più veloce"}';

    /** @var non-empty-string */
    private string $secret;

    private ReleaseKeys $keys;

    protected function setUp(): void
    {
        parent::setUp();

        $pair = sodium_crypto_sign_keypair();
        $this->secret = sodium_crypto_sign_secretkey($pair);
        $this->keys = new ReleaseKeys([
            'spare' => base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair())),
            'active' => base64_encode(sodium_crypto_sign_publickey($pair)),
        ]);
    }

    public function test_it_gives_the_payload_that_one_of_its_keys_signed(): void
    {
        $signature = $this->sign();

        $this->assertSame(self::PAYLOAD, $this->keys->open($this->index([['key' => 'active', 'signature' => $signature]])));
        $this->assertSame(self::PAYLOAD, $this->keys->open($this->index([
            ['key' => 'unknown', 'signature' => $signature],
            ['key' => 'spare', 'signature' => 'short'],
            ['key' => 'active', 'signature' => $signature],
        ])));
    }

    public function test_it_refuses_a_payload_that_changed_by_one_byte(): void
    {
        $this->expectExceptionMessage('not signed with a key of this version');

        $this->keys->open($this->index([['key' => 'active', 'signature' => $this->sign()]], str_replace('1', '2', self::PAYLOAD)));
    }

    public function test_it_refuses_a_signature_of_the_payload_alone(): void
    {
        $this->expectExceptionMessage('not signed with a key of this version');

        $this->keys->open($this->index([['key' => 'active', 'signature' => base64_encode(sodium_crypto_sign_detached(self::PAYLOAD, $this->secret))]]));
    }

    public function test_it_refuses_a_good_signature_under_the_name_of_another_key(): void
    {
        foreach (['spare', 'unknown', 1, null] as $key) {
            try {
                $this->keys->open($this->index([['key' => $key, 'signature' => $this->sign()]]));
                $this->fail('The signature was accepted.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('not signed with a key of this version', $exception->getMessage());
            }
        }
    }

    #[DataProvider('unusable')]
    public function test_it_refuses_what_is_not_a_signed_index(string $json): void
    {
        $this->expectException(RuntimeException::class);

        $this->keys->open($json);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unusable(): array
    {
        $payload = json_encode(self::PAYLOAD);

        return [
            'empty' => [''],
            'not JSON' => ['<html>'],
            'a text' => ['"payload"'],
            'null' => ['null'],
            'no signatures' => ["{\"payload\":$payload}"],
            'an empty list' => ["{\"payload\":$payload,\"signatures\":[]}"],
            'signatures that are texts' => ["{\"payload\":$payload,\"signatures\":[\"active\"]}"],
            'a payload that is not a text' => ['{"payload":{},"signatures":[]}'],
            'wrong length' => ["{\"payload\":$payload,\"signatures\":[{\"key\":\"active\",\"signature\":\"AAAA\"}]}"],
            'not base64' => ["{\"payload\":$payload,\"signatures\":[{\"key\":\"active\",\"signature\":\"!\"}]}"],
        ];
    }

    public function test_without_keys_everything_is_refused(): void
    {
        $this->expectExceptionMessage('This version has no release key.');

        (new ReleaseKeys([]))->open($this->index([['key' => 'active', 'signature' => $this->sign()]]));
    }

    public function test_every_key_of_the_project_is_a_public_key(): void
    {
        foreach (ReleaseKeys::KEYS as $name => $key) {
            $this->assertMatchesRegularExpression('/\A[0-9a-z-]+\z/', $name);
            $this->assertSame(SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, strlen((string) base64_decode($key, true)));
        }

        $this->assertArrayNotHasKey('try', ReleaseKeys::KEYS, 'release/pretend.php ran in this checkout.');
    }

    private function sign(): string
    {
        return base64_encode(sodium_crypto_sign_detached(ReleaseKeys::message(self::PAYLOAD), $this->secret));
    }

    /**
     * @param  list<array{key: mixed, signature: string}>  $signatures
     */
    private function index(array $signatures, string $payload = self::PAYLOAD): string
    {
        return json_encode(['payload' => $payload, 'signatures' => $signatures], JSON_THROW_ON_ERROR);
    }
}
