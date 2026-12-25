<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Str;
use ReflectionClass;
use Symfony\Component\Process\Process;

/**
 * For a test of what several processes do at the same moment, with real locks. Use it in a class whose parent uses RefreshDatabase: what the test writes is then committed,
 * so that the processes see it, and the next test gets a new database.
 */
trait AtOnce
{
    /**
     * In place of the transaction that RefreshDatabase would undo at the end.
     */
    public function beginDatabaseTransaction(): void
    {
        $this->beforeApplicationDestroyed(function (): void {
            RefreshDatabaseState::$migrated = false;
        });
    }

    /**
     * @param  string  $prepare  a public static method of the test. In each process it gets the application and the arguments, and gives the closure that all of them run at once
     * @param  list<list<mixed>>  $arguments  of each process, for JSON
     * @return list<mixed> what the closure gave in each, through JSON
     */
    protected function atOnce(string $prepare, array $arguments): array
    {
        $go = sys_get_temp_dir().'/narvi-at-once-'.Str::random();
        $database = config()->string('database.connections.'.config()->string('database.default').'.database');
        $processes = array_map(fn (array $one): Process => new Process(
            [PHP_BINARY, __DIR__.'/at-once.php', (string) (new ReflectionClass($this))->getFileName(), static::class, $prepare, json_encode($one, JSON_THROW_ON_ERROR), now()->toIso8601String(), $database, $go],
            base_path(),
            ['APP_ENV' => 'testing', 'APP_KEY' => config()->string('app.key'), 'DB_DATABASE' => $database, 'DB_URL' => '', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync'],
            timeout: 60,
        ), $arguments);

        try {
            foreach ($processes as $process) {
                $process->start();
            }

            foreach ($processes as $process) {
                $process->waitUntil(fn (string $type, string $output): bool => str_contains($process->getOutput(), "ready\n"));
                $this->assertStringStartsWith("ready\n", $process->getOutput(), $process->getErrorOutput());
            }

            touch($go);

            return array_map(function (Process $process): mixed {
                $this->assertSame(0, $process->wait(), $process->getOutput().$process->getErrorOutput());

                return json_decode(Str::after($process->getOutput(), "ready\n"), true, flags: JSON_THROW_ON_ERROR);
            }, $processes);
        } finally {
            foreach ($processes as $process) {
                $process->stop(0);
            }

            @unlink($go);
        }
    }
}
