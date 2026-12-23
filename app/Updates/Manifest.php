<?php

namespace App\Updates;

use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * The hash of every file of a release, in releases/<version>/manifest.json: the folder of the release and public/.
 *
 * It finds what an administrator changed by hand, not an attacker: whoever can change a file can change the manifest.
 * release/package.php loads this file without Composer.
 */
final class Manifest
{
    /**
     * The hashes of the files of a release, by path relative to the root.
     *
     * @return array<string, string>
     */
    public static function of(string $root, string $version): array
    {
        return [...self::hashes($root, "releases/$version", $version), ...self::hashes($root, 'public', $version)];
    }

    /**
     * What is not as it was shipped. A file that somebody added counts in the folder of the release only: public/ also holds the
     * assets of other releases, the link to the uploaded files and what the site needs, such as .well-known.
     *
     * @return array<string, 'added'|'changed'|'deleted'> by path relative to the root
     */
    public static function changes(string $root, string $version): array
    {
        $file = "$root/releases/$version/manifest.json";
        $shipped = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        if (! is_array($shipped)) {
            throw new RuntimeException("$file is missing or cannot be read.");
        }

        $found = self::hashes($root, "releases/$version", $version);
        $changes = array_fill_keys(array_keys(array_diff_key($found, $shipped)), 'added');

        foreach ($shipped as $path => $hash) {
            $now = $found[$path] ?? (str_starts_with($path, 'public/') ? self::hash("$root/$path") : null);

            if ($now !== $hash) {
                $changes[$path] = $now === null ? 'deleted' : 'changed';
            }
        }

        ksort($changes);

        return $changes;
    }

    /**
     * @return array<string, string>
     */
    private static function hashes(string $root, string $folder, string $version): array
    {
        // Laravel writes in the first. The manifest cannot hold its own hash.
        $left = ["$root/releases/$version/bootstrap/cache", "$root/releases/$version/manifest.json"];

        $files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator("$root/$folder", FilesystemIterator::SKIP_DOTS),
            fn (SplFileInfo $file): bool => ! in_array($file->getPathname(), $left, true),
        ));

        $hashes = [];

        foreach ($files as $file) {
            $hashes[substr($file->getPathname(), strlen($root) + 1)] = (string) self::hash($file->getPathname());
        }

        ksort($hashes);

        return $hashes;
    }

    /**
     * Null when there is no file, and an empty text, which equals no hash, when it cannot be read or is a link.
     */
    private static function hash(string $path): ?string
    {
        return match (true) {
            is_link($path) => '',
            is_file($path) => (string) @hash_file('sha256', $path),
            file_exists($path) => '',
            default => null,
        };
    }
}
