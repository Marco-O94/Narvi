<?php

namespace App\Updates;

use JsonException;
use RuntimeException;
use SodiumException;

/**
 * The keys that a release must be signed with, and the check of a signature.
 *
 * Nothing else may add a key: no setting, no variable of .env, no option. release/sign.php loads this file without Composer.
 */
final readonly class ReleaseKeys
{
    /**
     * The public keys of the project, in base64, by name. release/keys.php prints the line to add. While it is empty, every
     * release is refused.
     *
     * @var array<string, string>
     */
    public const array KEYS = [
        '2026a' => 'n8Y3YjEOrZY6KeYLyKam5DmStonhEArN2iRmx2RXFcw=',
        '2026b' => 'Z/sP69T5kAvFU5bC+I5dW92XYjdbh8Klb6akzOUx4f0=',
    ];

    /**
     * @param  array<string, string>  $keys  only a test gives others
     */
    public function __construct(private array $keys = self::KEYS) {}

    public function isEmpty(): bool
    {
        return $this->keys === [];
    }

    /**
     * The bytes that are signed. The prefix keeps a signature made for something else from counting here.
     */
    public static function message(string $payload): string
    {
        return "narvi-releases-v1\n".$payload;
    }

    /**
     * The payload of releases.json, once one of the keys has signed it. Read nothing in the file before this.
     *
     * @throws RuntimeException when the payload cannot be trusted
     */
    public function open(string $json): string
    {
        if ($this->keys === []) {
            throw new RuntimeException('This version has no release key.');
        }

        try {
            $signed = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException('The index of the releases is not JSON.');
        }

        $payload = $signed['payload'] ?? null;
        $signatures = $signed['signatures'] ?? null;

        if (! is_string($payload) || ! is_array($signatures)) {
            throw new RuntimeException('The index of the releases has no payload or no signatures.');
        }

        foreach ($signatures as $signature) {
            $key = $signature['key'] ?? null;
            $value = $signature['signature'] ?? null;

            if (is_string($key) && is_string($value) && isset($this->keys[$key]) && self::isValid($value, $payload, $this->keys[$key])) {
                return $payload;
            }
        }

        throw new RuntimeException('The index of the releases is not signed with a key of this version.');
    }

    /**
     * The name of a public key, or null when a site would not accept what it signs.
     */
    public function nameOf(string $publicKey): ?string
    {
        return array_search(base64_encode($publicKey), $this->keys, true) ?: null;
    }

    private static function isValid(string $signature, string $payload, string $key): bool
    {
        $signature = base64_decode($signature, true);
        $key = base64_decode($key, true);

        if (in_array($signature, [false, ''], true) || in_array($key, [false, ''], true)) {
            return false;
        }

        try {
            return sodium_crypto_sign_verify_detached($signature, self::message($payload), $key);
        } catch (SodiumException) {
            // A signature or a key of the wrong length.
            return false;
        }
    }
}
