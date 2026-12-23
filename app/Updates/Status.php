<?php

namespace App\Updates;

/**
 * What the panel shows of the updates of this site, read from the files that the engine leaves.
 *
 * @phpstan-import-type Result from Updater
 */
final readonly class Status
{
    /** The scheduler comes by every minute. */
    private const int SCHEDULER_SECONDS = 300;

    public function __construct(private Installation $site) {}

    /**
     * The updates that ended, the newest first.
     *
     * @return list<Result>
     */
    public function runs(int $limit = 10): array
    {
        $runs = [];

        // The name of a run starts with its time.
        foreach (array_reverse(glob(storage_path('updates/runs/*/result.json')) ?: []) as $file) {
            $run = self::read($file);

            if ($run !== null && count($runs) < $limit) {
                $runs[] = $run;
            }
        }

        /** @var list<Result> */
        return $runs;
    }

    /**
     * The last update, when it failed and the site is still on the version it had.
     *
     * @return Result|null
     */
    public function failure(): ?array
    {
        $last = $this->runs(1)[0] ?? null;

        return $last !== null && in_array($last['state'], ['failed', 'broken'], true) && $last['from'] === $this->site->version ? $last : null;
    }

    /**
     * The update that was asked for or that runs now. "late" is a request that nobody answered, which counts no more, and "stuck"
     * an update that waits for a person at the command line.
     *
     * @return array{state: 'waiting'|'late'|'running'|'stuck', version: string, progress: string|null}|null
     */
    public function open(): ?array
    {
        if (($journal = self::read($this->site->engine('journal.json'))) !== null) {
            return ['state' => $journal['stuck'] ? 'stuck' : 'running', 'version' => $journal['to'], 'progress' => $journal['progress']];
        }

        if (($request = self::read(storage_path('updates/request.json'))) !== null) {
            return [
                'state' => $request['at'] < time() - Updater::REQUEST_MINUTES * 60 ? 'late' : 'waiting',
                'version' => $request['version'],
                'progress' => $request['progress'],
            ];
        }

        return null;
    }

    /**
     * Whether cron runs the scheduler of Laravel, without which nobody would start what the panel asks for.
     */
    public function hasScheduler(): bool
    {
        return (int) @filemtime(storage_path('updates/heartbeat')) > time() - self::SCHEDULER_SECONDS;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function read(string $file): ?array
    {
        $content = json_decode((string) @file_get_contents($file), true);

        return is_array($content) ? $content : null;
    }
}
