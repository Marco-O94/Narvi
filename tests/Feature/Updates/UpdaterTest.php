<?php

namespace Tests\Feature\Updates;

use App\Updates\Installation;
use App\Updates\Preflight;
use App\Updates\ReleaseKeys;
use App\Updates\Updater;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;
use Throwable;
use ZipArchive;

class UpdaterTest extends TestCase
{
    use FakesASite, RefreshDatabase;

    private const string PROGRESS = 'update-0123456789abcdef0123456789abcdef.json';

    public function test_it_installs_a_release_beside_the_old_one_and_switches_to_it(): void
    {
        $this->write('releases/0.9.0/artisan', 'older');
        $this->write('public/build/0.9.0/manifest.json', 'older');
        $this->write('releases/1.0.0/blocks/site/mine/block.json', '{"type":"site/mine"}');
        $this->publish();
        $before = $this->snapshot();
        $lines = [];

        $result = $this->updater()->run('1.1.0', say: function (string $line) use (&$lines): void {
            $lines[] = $line;
        }, progress: self::PROGRESS, by: 7);

        $this->assertSame(['done', 'finish', [], 7, null], [$result['state'], $result['step'], $result['warnings'], $result['by'], $result['copy']]);
        $this->assertSame(array_map(ucfirst(...), Updater::STEPS), array_values(array_intersect($lines, array_map(ucfirst(...), Updater::STEPS))));

        $after = $this->snapshot();
        // The way back by hand stays, and what is older goes.
        $this->assertSame(["1.1.0\n", 'code of 1.0.0', 'code of 1.1.0', 'icon of 1.1.0', 'assets of 1.0.0', 'assets of 1.1.0', '{"type":"site/mine"}'], array_map(fn (string $file): ?string => $after[$file] ?? null, [
            'current', 'releases/1.0.0/app/Code.php', 'releases/1.1.0/app/Code.php', 'public/favicon.ico', 'public/build/1.0.0/manifest.json', 'public/build/1.1.0/manifest.json', 'releases/1.1.0/blocks/site/mine/block.json',
        ]));
        $this->assertDirectoryDoesNotExist("$this->site/releases/0.9.0");
        $this->assertDirectoryDoesNotExist("$this->site/public/build/0.9.0");
        $this->assertDirectoryExists("$this->site/releases/1.1.0/bootstrap/cache");
        // The launchers are not replaced, nor anything that belongs to the site.
        $this->assertFileDoesNotExist("$this->site/artisan");

        foreach (['.env', 'storage/app/public/photo.jpg', 'public/.well-known/token', 'public/index.php', 'down'] as $file) {
            $this->assertSame($before[$file], $after[$file]);
        }

        $this->assertSame('{"step":11,"steps":11,"state":"done"}', $this->read('public/'.self::PROGRESS));
        $this->assertSame($result, array_replace($result, json_decode($this->read("storage/updates/runs/{$result['run']}/result.json"), true)));
        $this->assertStringContainsString('Nothing to migrate.', $this->read("storage/updates/runs/{$result['run']}/log.txt"));
        $this->assertSame('0700 0600', substr(sprintf('%o', fileperms("$this->site/storage/updates/runs/{$result['run']}")), -4).' '.substr(sprintf('%o', fileperms("$this->site/storage/updates/runs/{$result['run']}/log.txt")), -4));
        $this->assertFileDoesNotExist("$this->site/releases/.update/journal.json");
        $this->assertSame(["1.1.0 narvi:update:prepare $this->site/storage/updates/runs/{$result['run']}/before.json"], explode("\n", trim($this->read('storage/logs/calls'))));
    }

    /**
     * One failure for each step. Whatever it is, the site is as before and visitors get the old release.
     */
    #[DataProvider('failures')]
    public function test_a_step_that_fails_leaves_the_site_as_it_was(string $case, string $step, string $reason, string $state = 'failed'): void
    {
        match ($case) {
            'another hash' => $this->publish(about: ['archive' => ['sha256' => hash('sha256', '')]]),
            'another size' => $this->publish(about: ['archive' => ['size' => 100_000]]),
            'a name with ..' => $this->publish(files: ['narvi/releases/1.1.0/../../../escaped' => 'x']),
            'a name outside' => $this->publish(files: ['/etc/escaped' => 'x']),
            'a file not in the manifest' => $this->publish(files: ['narvi/releases/1.1.0/app/Extra.php' => 'x']),
            'a public file not in the manifest' => $this->publish(files: ['narvi/public/extra.php' => 'x']),
            'a file missing' => $this->publish(files: ['narvi/releases/1.1.0/app/Code.php' => null]),
            'a file changed' => $this->publish(files: ['narvi/releases/1.1.0/app/Code.php' => 'evil']),
            'no manifest' => $this->publish(files: ['narvi/releases/1.1.0/manifest.json' => null]),
            'prepare' => $this->publish(artisan: self::REFUSES),
            'prepare without an answer' => $this->publish(artisan: 'throw new Exception("Out of memory");'),
            'prepare that ends too early' => $this->publish(artisan: 'exit(0);'),
            'prepare that does not say yes' => $this->publish(artisan: 'echo json_encode(["ok" => false, "message" => "No.", "output" => ""]);'),
            'dump' => $this->publish(about: ['migrations' => ['2099_01_01_000000_new']]),
            'low PHP' => $this->publish(about: ['requires' => ['php' => '99.0.0']]),
            default => $this->publish(),
        };

        match ($case) {
            'no answer' => $this->answers[self::SOURCE.'/download/v1.1.0/narvi-1.1.0.zip'] = Http::failedConnection(),
            '404' => $this->answers[self::SOURCE.'/download/v1.1.0/narvi-1.1.0.zip'] = Http::response('', 404),
            'dump' => $this->fakePostgres('exit 1'),
            'full disk' => config(['testing.free_bytes' => 50 * 1024 * 1024]),
            'probe 500' => $this->answers['https://site.example/up'] = fn () => Http::response('', str_starts_with($this->read('current'), '1.1.0') ? 500 : 200),
            'unwritable releases' => chmod("$this->site/releases", 0555),
            'unwritable build' => chmod("$this->site/public/build", 0555),
            default => null,
        };

        $before = $this->snapshot();
        $result = $this->updater()->run('1.1.0', progress: self::PROGRESS);
        chmod("$this->site/releases", 0755);
        chmod("$this->site/public/build", 0755);

        $this->assertSame([$state, $step], [$result['state'], $result['step']], $result['message']);
        $this->assertStringContainsString($reason, $result['message']);
        $this->assertStringContainsString('"state":"failed"', $this->read('public/'.self::PROGRESS));
        File::delete("$this->site/public/".self::PROGRESS);
        $this->assertSame($before, $this->snapshot());
        $this->assertFileDoesNotExist("$this->site/releases/.update/journal.json");
        $this->assertDirectoryDoesNotExist("$this->site/releases/.update/work");
        $this->assertFileDoesNotExist(dirname($this->site).'/escaped');

        // And nothing is left that stops the next one.
        $this->publish('1.2.0');
        config(['testing.free_bytes' => null, 'narvi.pg_dump' => null]);
        $this->answers['https://site.example/up'] = Http::response('up');
        $this->assertSame('done', $this->updater()->run('1.2.0')['state']);
    }

    /**
     * @return array<string, list<string>>
     */
    public static function failures(): array
    {
        return array_map(fn (array $expected, string $case): array => [$case, ...$expected], $cases = [
            'low PHP' => ['preflight', 'needs PHP 99.0.0', 'refused'],
            'full disk' => ['preflight', 'MB are free', 'refused'],
            'unwritable releases' => ['preflight', 'not writable', 'refused'],
            'unwritable build' => ['preflight', 'not writable', 'refused'],
            'no answer' => ['download', 'could not be downloaded'],
            '404' => ['download', 'answered 404'],
            'another hash' => ['verify', 'not the one that the project signed'],
            'another size' => ['verify', 'not the one that the project signed'],
            'a name with ..' => ['stage', 'outside its folder'],
            'a name outside' => ['stage', 'outside its folder'],
            'a file not in the manifest' => ['stage', 'not those of its manifest'],
            'a public file not in the manifest' => ['stage', 'not those of its manifest'],
            'a file missing' => ['stage', 'not those of its manifest'],
            'a file changed' => ['stage', 'not those of its manifest'],
            'no manifest' => ['stage', 'not those of its manifest'],
            'dump' => ['copy', 'pg_dump failed'],
            'prepare' => ['prepare', 'The page / is not valid.'],
            'prepare without an answer' => ['prepare', 'stopped without an answer'],
            'prepare that ends too early' => ['prepare', 'stopped without an answer'],
            'prepare that does not say yes' => ['prepare', 'did not accept this site: No.'],
            'probe 500' => ['probe', 'answered 500'],
        ], array_keys($cases));
    }

    public function test_a_site_that_cannot_reach_itself_gets_a_warning(): void
    {
        $this->publish();
        $this->answers['https://site.example/up'] = Http::failedConnection();

        $result = $this->updater()->run('1.1.0');

        $this->assertSame('done', $result['state']);
        $this->assertStringContainsString('could not be asked', $result['warnings'][0]);
    }

    public function test_a_server_error_of_before_the_update_does_not_undo_it(): void
    {
        $this->publish();
        $this->answers['https://site.example/up'] = Http::response('', 502);

        $result = $this->updater()->run('1.1.0');

        $this->assertSame('done', $result['state']);
        $this->assertStringContainsString('answered 502', $result['warnings'][0]);
    }

    public function test_a_site_that_was_down_stays_down(): void
    {
        Artisan::call('down', ['--secret' => 'mine']);
        $this->publish(artisan: self::REFUSES);
        $before = $this->snapshot();

        $this->assertSame('failed', $this->updater()->run('1.1.0')['state']);
        $this->assertSame($before, $this->snapshot());

        $this->publish('1.2.0');
        $this->assertSame('done', $this->updater()->run('1.2.0')['state']);
        $this->assertTrue(app()->isDownForMaintenance());
        $this->assertSame('mine', app()->maintenanceMode()->data()['secret']);
    }

    public function test_it_is_down_only_from_the_copy_to_the_end(): void
    {
        $this->publish();
        $down = [];

        $this->updater()->run('1.1.0', say: function (string $line) use (&$down): void {
            if (in_array($line, array_map(ucfirst(...), Updater::STEPS), true)) {
                $down[$line] = app()->isDownForMaintenance();
            }
        });

        $this->assertSame(['Copy', 'Prepare', 'Caches', 'Switch', 'Probe', 'Finish'], array_keys(array_filter($down)));
        $this->assertFalse(app()->isDownForMaintenance());
    }

    public function test_changed_files_need_consent_for_those_very_changes(): void
    {
        $this->publish();
        $this->write('releases/1.0.0/app/Code.php', 'mine');
        $this->write('releases/1.0.0/app/New.php', 'new');

        $result = $this->updater()->run('1.1.0');
        $this->assertSame('refused', $result['state']);
        $this->assertStringContainsString('releases/1.0.0/app/Code.php (changed), releases/1.0.0/app/New.php (added)', $result['message']);

        $preflight = app(Preflight::class);
        $seen = $preflight->fingerprint($preflight->lost());
        $this->write('releases/1.0.0/app/Code.php', 'mine again');
        $this->assertSame('refused', $this->updater()->run('1.1.0', $seen)['state']);

        $result = $this->updater()->run('1.1.0', $preflight->fingerprint($preflight->lost()));
        $this->assertSame('done', $result['state']);
        $this->assertSame(['mine again', 'new'], [$this->read("storage/updates/runs/{$result['run']}/changed/releases/1.0.0/app/Code.php"), $this->read("storage/updates/runs/{$result['run']}/changed/releases/1.0.0/app/New.php")]);
    }

    public function test_an_edited_file_of_public_stays_without_asking(): void
    {
        $this->publish();
        $this->write('public/favicon.ico', 'my icon');

        $result = $this->updater()->run('1.1.0');

        $this->assertSame(['done', 'my icon'], [$result['state'], $this->read('public/favicon.ico')]);
        $this->assertStringContainsString("The new one is $this->site/storage/updates/runs/{$result['run']}/public/favicon.ico", $result['warnings'][0]);
        $this->assertSame('icon of 1.1.0', $this->read("storage/updates/runs/{$result['run']}/public/favicon.ico"));
    }

    /** Turning a module on or off since then deleted the one of the configuration. */
    #[TestWith(['config_loaded_from_cache'])]
    #[TestWith(['events.cached'])]
    public function test_it_makes_the_caches_when_the_old_version_had_them(string $cached): void
    {
        $this->publish();
        $this->app->instance($cached, true);

        $this->assertSame('done', $this->updater()->run('1.1.0')['state']);
        $this->assertStringContainsString("1.1.0 optimize\n", $this->read('storage/logs/calls'));
    }

    public function test_it_installs_only_a_known_and_newer_release(): void
    {
        $this->publish();

        $before = $this->snapshot();

        foreach (['../1.1.0', ''] as $version) {
            $this->assertThrows(fn () => $this->updater()->run($version), RuntimeException::class, 'is not a version');
        }

        foreach (['1.0.0', '0.9.0', '9.9.9'] as $version) {
            $result = $this->updater()->run($version);
            $this->assertSame('refused', $result['state']);
            $this->assertStringContainsString('No official release', $result['message']);
        }

        $this->app->instance(ReleaseKeys::class, new ReleaseKeys([]));
        $this->assertStringContainsString('no release key', $this->updater()->run('1.1.0')['message']);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_what_was_known_is_not_installed_while_the_source_cannot_be_trusted(): void
    {
        $this->publish();
        $before = $this->snapshot();
        $index = self::SOURCE.'/latest/download/releases.json';

        foreach ([
            'not signed' => str_replace('1.1.0', '1.1.1', $this->publishIndex([$this->entry('1.1.0')])),
            'older index' => $this->publishIndex([$this->entry('1.1.0')], '2026-01-01T00:00:00Z'),
        ] as $reason => $answer) {
            $this->answers[$index] = Http::response($answer);
            $result = $this->updater()->run('1.1.0', progress: self::PROGRESS);

            $this->assertSame('refused', $result['state']);
            $this->assertStringContainsString($reason, $result['message']);
        }

        // The panel sees that it ended.
        $this->assertStringContainsString('"state":"failed"', $this->read('public/'.self::PROGRESS));
        File::delete("$this->site/public/".self::PROGRESS);
        $this->assertSame($before, $this->snapshot());
    }

    /**
     * On a site whose code belongs to another user, the web server can still write in storage/.
     */
    public function test_nothing_in_storage_makes_the_engine_write_code(): void
    {
        $evil = "$this->site/storage/updates/evil";
        $journal = json_encode([
            'run' => 'r', 'from' => '1.0.0', 'to' => '../storage/updates/evil', 'step' => 'finish', 'by' => null, 'progress' => null, 'one_way' => false,
            'was_down' => false, 'down' => false, 'health' => null, 'migrations' => null, 'tables' => [], 'copy' => null, 'restoring' => false,
            'back' => null, 'stuck' => false, 'warnings' => [], 'started_at' => '2027-01-20T10:00:00Z',
        ], JSON_THROW_ON_ERROR);
        File::makeDirectory($evil);
        File::put("$evil/manifest.json", (string) json_encode(['public/shell.php' => hash('sha256', 'shell'), 'public/../releases/1.0.0/app/Code.php' => hash('sha256', 'shell')]));
        $this->write('storage/updates/runs/r/public/shell.php', 'shell');
        $this->write('storage/updates/journal.json', $journal);
        $before = $this->snapshot();

        $this->assertFalse($this->updater()->hasWork());
        $this->assertNull($this->updater()->recover());
        $this->assertSame($before, $this->snapshot());

        // Nor from where only the owner of the code can write.
        foreach ([[], ['to' => '1.1.0', 'run' => '../r'], ['to' => '1.1.0', 'progress' => '../releases/1.0.0/app/Code.php']] as $fields) {
            $this->write('releases/.update/journal.json', (string) json_encode($fields + json_decode($journal, true)));
            $this->assertThrows(fn () => $this->updater()->recover(), RuntimeException::class, 'was not written by an update');
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_an_archive_that_changes_after_the_check_is_not_unpacked(): void
    {
        $this->publish();
        $before = $this->snapshot();

        $result = $this->updater()->run('1.1.0', say: function (string $line): void {
            if ($line === 'Stage') {
                $zip = new ZipArchive;
                $zip->open("$this->site/releases/.update/work/narvi-1.1.0.zip");
                $zip->addFromString('narvi/releases/1.1.0/app/Code.php', 'evil');
                $manifest = json_decode((string) $zip->getFromName('narvi/releases/1.1.0/manifest.json'), true);
                $zip->addFromString('narvi/releases/1.1.0/manifest.json', (string) json_encode(['releases/1.1.0/app/Code.php' => hash('sha256', 'evil')] + $manifest));
                $zip->close();
            }
        });

        $this->assertSame(['failed', 'stage'], [$result['state'], $result['step']]);
        $this->assertStringContainsString('not the one that the project signed', $result['message']);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_a_public_file_that_changes_after_the_check_is_not_published(): void
    {
        $this->publish();

        $result = $this->updater()->run('1.1.0', say: function (string $line): void {
            if ($line === 'Finish') {
                File::put(File::glob("$this->site/storage/updates/runs/*/public/favicon.ico")[0], 'evil');
            }
        });

        $this->assertSame(['done', 'icon of 1.0.0'], [$result['state'], $this->read('public/favicon.ico')]);
        $this->assertStringContainsString('not as it was shipped', $result['warnings'][0]);
    }

    public function test_another_user_is_refused_and_leaves_nothing_that_keeps_the_owner_out(): void
    {
        $this->publish();
        config(['testing.user' => posix_geteuid() + 1]);
        $this->write('storage/updates/request.json', '{}');

        $this->assertFalse($this->updater()->hasWork());
        $this->assertThrows(fn () => $this->updater()->run('1.1.0'), RuntimeException::class, "Another user owns $this->site/current");
        $this->write('releases/.update/journal.json', '{}');
        $this->assertThrows(fn () => $this->updater()->recover(), RuntimeException::class, "Another user owns $this->site/current");
        $this->assertFileDoesNotExist("$this->site/releases/.update/lock");
    }

    public function test_a_lock_or_a_history_that_it_may_not_write_is_named(): void
    {
        $this->publish();
        $this->write('releases/.update/lock', '');
        chmod("$this->site/releases/.update/lock", 0000);

        $this->assertTrue($this->updater()->isRunning());
        $this->assertThrows(fn () => $this->updater()->run('1.1.0'), RuntimeException::class, "Could not open $this->site/releases/.update/lock");

        chmod("$this->site/releases/.update/lock", 0644);
        File::makeDirectory("$this->site/storage/updates/runs", 0555);
        $this->assertThrows(fn () => $this->updater()->run('1.1.0'), RuntimeException::class, "Could not make $this->site/storage/updates/runs/");
        chmod("$this->site/storage/updates/runs", 0755);

        $this->assertSame('done', $this->updater()->run('1.1.0')['state']);
    }

    public function test_it_goes_back_on_a_full_disk(): void
    {
        $this->publish();
        $before = $this->snapshot();
        $up = 200;
        $this->answers['https://site.example/up'] = function () use (&$up) {
            if ($up === 500) {
                // From here on this process can make a file, and write nothing in it.
                pcntl_signal(SIGXFSZ, SIG_IGN);
                posix_setrlimit(POSIX_RLIMIT_FSIZE, 0, 0);
            }

            return Http::response('', $up);
        };

        $this->inAnotherProcess(function () use (&$up): void {
            $this->updater()->run('1.1.0', say: function (string $line) use (&$up): void {
                $up = $line === 'Probe' ? 500 : $up;
            });
        });

        $this->assertSame("1.0.0\n", $this->read('current'));
        $this->assertSame($before, $this->snapshot());
        $this->assertFileDoesNotExist("$this->site/releases/.update/back");
        $this->assertFalse($this->updater()->hasWork());
    }

    public function test_two_processes_can_replace_the_same_file_at_once(): void
    {
        $file = "$this->site/storage/updates/check.json";
        $write = fn (string $who): array => array_filter(range(1, 200), function () use ($file, $who): bool {
            try {
                Installation::replace($file, str_repeat($who, 5000));

                return false;
            } catch (Throwable) {
                return true;
            }
        });

        $child = pcntl_fork();

        if ($child === 0) {
            File::put("$this->site/child", (string) count($write('b')));
            posix_kill(getmypid(), SIGKILL);
        }

        $this->assertSame([], $write('a'));
        pcntl_waitpid($child, $status);
        $this->assertSame('0', $this->read('child'));
        $this->assertContains($this->read('storage/updates/check.json'), [str_repeat('a', 5000), str_repeat('b', 5000)]);
        $this->assertSame([$file], File::glob("$file*"));
    }

    public function test_a_second_update_is_refused(): void
    {
        $this->publish();
        $holder = Process::path($this->site)->start([PHP_BINARY, '-r', '$lock = fopen("releases/.update/lock", "c"); flock($lock, LOCK_EX); echo "held"; sleep(30);']);
        $holder->waitUntil(fn (string $type, string $output): bool => $output === 'held');

        try {
            $this->assertTrue($this->updater()->isRunning());
            $this->assertThrows(fn () => $this->updater()->run('1.1.0'), RuntimeException::class, 'Another update is running.');
            $this->write('storage/updates/request.json', '{}');
            $this->assertFalse($this->updater()->hasWork());
        } finally {
            $holder->stop(0);
        }

        $this->assertFalse($this->updater()->isRunning());
        $this->assertTrue($this->updater()->hasWork());
    }

    /**
     * SIGKILL, which nothing in the process sees, at the beginning of each step.
     */
    #[DataProvider('steps')]
    public function test_it_recovers_after_its_process_was_killed(string $step): void
    {
        $this->publish();
        $before = $this->snapshot();
        $this->killAt($step);

        $this->assertFileExists("$this->site/releases/.update/journal.json");
        $this->assertContains($this->read('current'), ["1.0.0\n", "1.1.0\n"]);
        $this->assertThrows(fn () => $this->updater()->run('1.1.0'), RuntimeException::class, 'has to be recovered first');
        $this->assertTrue($this->updater()->hasWork());

        $result = $this->updater()->recover();

        if (in_array($step, ['probe', 'finish'], true)) {
            $this->assertSame(['done', "1.1.0\n", 'icon of 1.1.0', false], [$result['state'], $this->read('current'), $this->read('public/favicon.ico'), app()->isDownForMaintenance()]);
        } else {
            $this->assertSame('failed', $result['state']);
            $this->assertStringContainsString("stopped at the step \"$step\"", $result['message']);
            $this->assertSame($before, $this->snapshot());
        }

        $this->assertNull($this->updater()->recover());
        $this->assertFalse($this->updater()->hasWork());
    }

    /**
     * @return list<array{string}>
     */
    public static function steps(): array
    {
        return array_map(fn (string $step): array => [$step], Updater::STEPS);
    }

    public function test_it_goes_back_when_the_new_release_does_not_work_after_a_kill(): void
    {
        $this->publish();
        $before = $this->snapshot();
        $this->killAt('probe');
        $this->answers['https://site.example/up'] = Http::response('', 500);

        $this->assertSame('failed', $this->updater()->recover()['state']);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_an_update_stays_locked_while_the_new_release_still_works(): void
    {
        // The engine dies while the other process goes on.
        $this->publish(artisan: 'posix_kill(posix_getppid(), SIGKILL); sleep(2);');
        $before = $this->snapshot();
        $this->killAt(null);

        $this->assertFalse($this->updater()->hasWork());
        $this->assertThrows(fn () => $this->updater()->recover(), RuntimeException::class, 'Another update is running.');

        sleep(2);
        $this->assertSame('failed', $this->updater()->recover()['state']);
        $this->assertSame($before, $this->snapshot());
    }

    /**
     * The new release changed the database, and the process died before the switch.
     */
    #[DataProvider('committed')]
    public function test_after_a_change_of_the_database_it_goes_the_way_that_works(bool $oneWay, bool $hasCopy, string $restore, string $state, string $current, bool $isDown): void
    {
        $this->publish();
        $this->killAt('caches');
        $this->fakePostgres(restore: $restore);
        $journal = json_decode($this->read('releases/.update/journal.json'), true);
        $this->write('releases/.update/journal.json', (string) json_encode(['one_way' => $oneWay, 'copy' => $hasCopy ? "$this->site/copy.dump" : null] + $journal));
        DB::table('migrations')->insert(['migration' => '2099_01_01_000000_new', 'batch' => 9]);

        $result = $this->updater()->recover();

        $this->assertSame([$state, $current, $isDown], [$result['state'], trim($this->read('current')), app()->isDownForMaintenance()], $result['message']);
        $this->assertSame($oneWay && $hasCopy, is_file("$this->site/restored"));

        if ($state === 'broken') {
            $this->assertStringContainsString('pg_restore --clean --if-exists --no-owner --no-acl', $result['message']);
            $this->assertStringContainsString("$this->site/copy.dump", $result['message']);
            // Not each minute: a person has to look.
            $this->assertFalse($this->updater()->hasWork());

            $this->fakePostgres();
            $this->assertSame('failed', $this->updater()->recover()['state']);
            $this->assertFalse(app()->isDownForMaintenance());
        }
    }

    /**
     * @return array<string, array{bool, bool, string, string, string, bool}>
     */
    public static function committed(): array
    {
        return [
            'the old version works with it' => [false, true, '', 'failed', '1.0.0', false],
            'it does not, and there is a copy' => [true, true, '', 'failed', '1.0.0', false],
            'it does not, and there is no copy' => [true, false, '', 'done', '1.1.0', false],
            'it does not, and the copy cannot be restored' => [true, true, 'exit 1', 'broken', '1.0.0', true],
        ];
    }

    public function test_a_copy_is_not_restored_over_what_was_written_since(): void
    {
        $this->publish();
        $this->killAt('caches');
        $this->fakePostgres();
        $journal = json_decode($this->read('releases/.update/journal.json'), true);
        $this->write('releases/.update/journal.json', (string) json_encode(['one_way' => true, 'copy' => "$this->site/copy.dump"] + $journal));
        DB::table('migrations')->insert(['migration' => '2099_01_01_000000_new', 'batch' => 9]);
        Artisan::call('up');

        $result = $this->updater()->recover();
        $this->assertSame('broken', $result['state']);
        $this->assertStringContainsString('would lose what was written', $result['message']);
        $this->assertFileDoesNotExist("$this->site/restored");

        // A person decides that it may be lost.
        Artisan::call('down');
        $this->assertSame('failed', $this->updater()->recover()['state']);
        $this->assertFileExists("$this->site/restored");
    }

    public function test_without_a_copy_a_one_way_release_that_does_not_work_waits_for_a_person(): void
    {
        $this->publish();
        $this->killAt('probe');
        $journal = json_decode($this->read('releases/.update/journal.json'), true);
        $this->write('releases/.update/journal.json', (string) json_encode(['one_way' => true] + $journal));
        DB::table('migrations')->insert(['migration' => '2099_01_01_000000_new', 'batch' => 9]);
        $this->answers['https://site.example/up'] = fn () => Http::response('', 500);

        $result = $this->updater()->recover();
        $this->assertSame(['broken', "1.1.0\n", true, false], [$result['state'], $this->read('current'), app()->isDownForMaintenance(), $this->updater()->hasWork()]);

        // The person fixed it, and runs the command.
        $this->answers['https://site.example/up'] = Http::response('up');
        $this->assertSame(['done', false], [$this->updater()->recover()['state'], app()->isDownForMaintenance()]);
    }

    public function test_only_the_newest_runs_and_copies_stay(): void
    {
        foreach (range(10, 34) as $day) {
            $this->write("storage/updates/runs/202601$day-000000-000-0.8.0-0.9.0/database.dump", 'x');
        }

        $this->publish();
        $this->updater()->run('1.1.0');

        $this->assertCount(20, File::directories("$this->site/storage/updates/runs"));
        $this->assertCount(2, File::glob("$this->site/storage/updates/runs/*/database.dump"));
        $this->assertFileExists("$this->site/storage/updates/runs/20260134-000000-000-0.8.0-0.9.0/database.dump");
    }

    public function test_a_request_counts_once_and_not_for_long(): void
    {
        $this->assertFalse($this->updater()->hasWork());
        $this->assertFileExists("$this->site/storage/updates/heartbeat");

        $progress = $this->updater()->request('1.1.0', 'abc', true, 7);
        $this->assertMatchesRegularExpression('/^update-[0-9a-f]{32}\.json$/', $progress);
        $this->assertTrue($this->updater()->hasWork());

        $request = $this->updater()->takeRequest();
        $this->assertSame(['1.1.0', 'abc', true, 7, $progress], [$request['version'], $request['changes'], $request['without_copy'], $request['by'], $request['progress']]);
        $this->assertNull($this->updater()->takeRequest());

        $this->updater()->request('1.1.0', null, false, 7);
        $this->write('storage/updates/request.json', (string) json_encode(['at' => time() - 1000] + json_decode($this->read('storage/updates/request.json'), true)));
        $this->assertNull($this->updater()->takeRequest());
    }

    public function test_the_public_file_of_an_update_goes_after_an_hour(): void
    {
        $this->write('public/'.self::PROGRESS, '{}');
        $this->updater()->hasWork();
        $this->assertFileExists("$this->site/public/".self::PROGRESS);

        touch("$this->site/public/".self::PROGRESS, time() - 3700);
        $this->updater()->hasWork();
        $this->assertFileDoesNotExist("$this->site/public/".self::PROGRESS);
    }

    /**
     * Run the update in another process, and end it at the beginning of a step, or let it be ended.
     */
    private function killAt(?string $step): void
    {
        $this->inAnotherProcess(fn () => $this->updater()->run('1.1.0', say: function (string $line) use ($step): void {
            if ($step !== null && $line === ucfirst($step)) {
                posix_kill(getmypid(), SIGKILL);
            }
        }));
    }

    private function inAnotherProcess(Closure $work): void
    {
        $pid = pcntl_fork();

        if ($pid === 0) {
            // A connection of its own. The one it shares must not close, or that of the test would.
            $GLOBALS['shared'] = DB::getPdo();
            $config = DB::getConfig();
            DB::connection()->setPdo(new PDO("pgsql:host={$config['host']};port={$config['port']};dbname={$config['database']}", $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]));

            try {
                $work();
            } finally {
                posix_kill(getmypid(), SIGKILL);
            }
        }

        pcntl_waitpid($pid, $status);
        $this->assertTrue(pcntl_wifsignaled($status));
        clearstatcache();
    }
}
