<?php

namespace App\Updates;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * The signed list of the official releases: asks for it, keeps the last good answer, and says what is newer.
 *
 * @phpstan-type Release array{version: string, date: string, security: bool, notes: array<string, list<string>>, requires: array{narvi: string, php: string, extensions: list<string>, postgres: int}, database: string, migrations: list<string>, archive: array{size: int, unpacked: int, sha256: string}}
 */
final readonly class Index
{
    /** The official source. Nothing else may give an address: no setting, no variable of .env, no option. */
    private const string SOURCE = 'https://github.com/Marco-O94/Narvi/releases';

    private const int MAX_BYTES = 1024 * 1024;

    public function __construct(private ReleaseKeys $keys) {}

    /**
     * Ask the official source. What was known stays unless the answer is signed and not older.
     *
     * @throws RuntimeException with the reason, which the site also keeps for lastCheck()
     */
    public function fetch(): void
    {
        $error = null;

        try {
            $this->keys->isEmpty() && throw new RuntimeException('This version has no release key.');

            $json = $this->ask();
            $new = $this->read($json);
            $known = $this->known();

            if ($known !== null && strtotime($new['published_at']) < strtotime($known['published_at'])) {
                throw new RuntimeException('The official source gave an older index than the one this site knows, so it was ignored.');
            }

            File::ensureDirectoryExists(storage_path('updates'));
            Installation::replace(storage_path('updates/index.json'), $json);
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();

            throw $exception;
        } finally {
            rescue(fn () => Installation::replace(storage_path('updates/check.json'), (string) json_encode([
                'checked_at' => $error === null ? now()->toIso8601String() : $this->lastCheck()['checked_at'],
                'error' => $error,
            ])), report: false);
        }
    }

    /**
     * When the official source last gave a good answer, and what was wrong the last time, if anything was.
     *
     * @return array{checked_at: string|null, error: string|null}
     */
    public function lastCheck(): array
    {
        $check = json_decode((string) @file_get_contents(storage_path('updates/check.json')), true);

        return ['checked_at' => $check['checked_at'] ?? null, 'error' => $check['error'] ?? null];
    }

    /**
     * The known releases after a version, the newest first. The signature is checked again at each call.
     *
     * @return list<Release>
     */
    public function newerThan(string $version): array
    {
        $releases = array_filter(
            $this->known()['releases'] ?? [],
            fn (array $release): bool => version_compare($release['version'], $version, '>'),
        );
        usort($releases, fn (array $one, array $other): int => version_compare($other['version'], $one['version']));

        return $releases;
    }

    /**
     * What people and agents are told of the releases after a version, the newest first.
     *
     * @return list<array{version: string, date: string, security: bool, notes: array<string, list<string>>}>
     */
    public function news(string $version): array
    {
        return array_map(
            fn (array $release): array => ['version' => $release['version'], 'date' => $release['date'], 'security' => $release['security'], 'notes' => $release['notes']],
            $this->newerThan($version),
        );
    }

    /**
     * Those that a site may install by itself, the newest first. A new first number never is.
     *
     * @param  'off'|'fixes'|'all'  $level
     * @return list<Release>
     */
    public function automatic(string $version, string $level): array
    {
        // 0.2.1 to 0.2.2 is a fix. 0.2 to 0.3, or 1.2 to 1.3, is a release with features.
        $same = ['off' => 3, 'fixes' => 2, 'all' => 1][$level];
        $start = fn (string $version): array => array_slice(explode('.', $version), 0, $same);

        return $level === 'off' ? [] : array_values(array_filter(
            $this->newerThan($version),
            fn (array $release): bool => $start($release['version']) === $start($version),
        ));
    }

    /**
     * Whether the way to a release crosses one after which the version before does not work on the database any more.
     *
     * @param  Release  $release
     */
    public function isOneWay(string $from, array $release): bool
    {
        return array_any($this->newerThan($from), fn (array $crossed): bool => $crossed['database'] !== 'reversible'
            && version_compare($crossed['version'], $release['version'], '<='));
    }

    /**
     * Download the archive of a release. The address comes from the version alone.
     *
     * @param  Release  $release
     */
    public function download(array $release, string $file): void
    {
        $version = $release['version'];

        try {
            retry(2, function () use ($release, $version, $file): void {
                $response = self::client(600, $release['archive']['size'])->sink($file)->get(self::SOURCE."/download/v$version/narvi-$version.zip");

                $response->successful() || throw new RuntimeException("The official source answered {$response->status()}.");
            });
        } catch (Throwable $exception) {
            throw new RuntimeException('The archive could not be downloaded: '.self::reason($exception), previous: $exception);
        }
    }

    private function ask(): string
    {
        try {
            $response = self::client(15, self::MAX_BYTES)->get(self::SOURCE.'/latest/download/releases.json');
        } catch (Throwable $exception) {
            throw new RuntimeException('The official source cannot be reached: '.self::reason($exception), previous: $exception);
        }

        $response->successful() || throw new RuntimeException("The official source answered {$response->status()}.");
        strlen($response->body()) <= self::MAX_BYTES || throw new RuntimeException('The index of the releases is larger than 1 MB.');

        return $response->body();
    }

    /**
     * What went wrong first. The client wraps it in errors that say less.
     */
    private static function reason(Throwable $exception): string
    {
        while ($exception->getPrevious() !== null) {
            $exception = $exception->getPrevious();
        }

        return $exception->getMessage();
    }

    /**
     * Sends nothing about this site: no version, address or name.
     */
    private static function client(int $seconds, int $maxBytes): PendingRequest
    {
        return Http::withUserAgent('Narvi')->connectTimeout(5)->timeout($seconds)->withOptions([
            'allow_redirects' => ['max' => 5, 'protocols' => ['https']],
            'progress' => function (int $total, int $received) use ($maxBytes): void {
                max($total, $received) <= $maxBytes || throw new RuntimeException('The answer is larger than it may be.');
            },
        ]);
    }

    /**
     * @return array{published_at: string, releases: list<Release>}|null
     */
    private function known(): ?array
    {
        $json = @file_get_contents(storage_path('updates/index.json'));

        return $json === false ? null : rescue(fn (): array => $this->read($json), report: false);
    }

    /**
     * @return array{published_at: string, releases: list<Release>}
     */
    private function read(string $json): array
    {
        try {
            $payload = $this->keys->open($json);
        } catch (RuntimeException $exception) {
            throw new RuntimeException("The answer of the official source could not be verified. {$exception->getMessage()}", previous: $exception);
        }

        $index = json_decode($payload, true);

        if (! is_array($index) || ($index['format'] ?? null) !== 1 || strtotime($index['published_at'] ?? '') === false || ! is_array($index['releases'] ?? null)) {
            throw new RuntimeException('This version cannot read the index of the releases. Update by hand: see docs/updates.md.');
        }

        $releases = [];

        foreach ($index['releases'] as $release) {
            // It becomes a path and an address.
            if (preg_match(Installation::VERSION_PATTERN, $release['version'] ?? '') !== 1) {
                throw new RuntimeException('The index of the releases names a version that is not one.');
            }

            $releases[] = $release;
        }

        return ['published_at' => $index['published_at'], 'releases' => $releases];
    }
}
