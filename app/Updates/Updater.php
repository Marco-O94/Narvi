<?php

namespace App\Updates;

use App\Installation\Check;
use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;
use ZipArchive;

use function Illuminate\Support\php_binary;

/**
 * Replaces the running release with another one, and nothing else in Narvi does.
 *
 * The new release is prepared beside the running one, whose folder is not touched, and the file "current" changes last of all. The
 * journal says how far an update came: whoever finds it without a living process brings the site back, or to the end.
 *
 * The journal, the request and the names of the files are also read by the release after this one, and by the one before it.
 * What the engine believes lies in Installation::engine(). It believes nothing in storage/: there lie the request, which it checks
 * as if anybody had written it, and what people read of a run.
 *
 * @phpstan-import-type Release from Index
 *
 * @phpstan-type Result array{state: 'done'|'failed'|'refused'|'broken', from: string, to: string, message: string, warnings: list<string>, step: string, started_at: string, finished_at: string, by: int|null, copy: string|null, run: string}
 */
final class Updater
{
    /** What the panel shows as "3 of 11". */
    public const array STEPS = ['preflight', 'download', 'verify', 'stage', 'maintenance', 'copy', 'prepare', 'caches', 'switch', 'probe', 'finish'];

    private const int KEPT_RUNS = 20;

    private const int KEPT_COPIES = 2;

    /** A click that was not answered for so long is forgotten: nobody expects the site to go down any more. */
    public const int REQUEST_MINUTES = 15;

    /** In public/. */
    private const string PROGRESS_PATTERN = '/\Aupdate-[0-9a-f]{32}\.json\z/';

    /** @var array<string, mixed> the open run, as journal.json holds it */
    private array $journal = [];

    /** @var Closure(string): void */
    private Closure $say;

    public function __construct(
        private readonly Installation $site,
        private readonly Index $index,
        private readonly Preflight $preflight,
        private readonly Database $database,
        private readonly Health $health,
    ) {
        $this->say = function (string $line): void {};
    }

    /**
     * Install a release over the running one.
     *
     * @param  bool|string  $changes  as in Preflight::run()
     * @param  (Closure(string): void)|null  $say  told each step
     * @param  string|null  $progress  the name of the public file that follows the steps
     * @return Result
     *
     * @throws RuntimeException when another update is running, or one that was interrupted waits for recover()
     */
    public function run(string $version, bool|string $changes = false, bool $withoutCopy = false, ?Closure $say = null, ?string $progress = null, ?int $by = null): array
    {
        return $this->locked($say, function () use ($version, $changes, $withoutCopy, $progress, $by): array {
            if ($this->journal() !== null) {
                throw new RuntimeException('An update was interrupted, and has to be recovered first.');
            }

            // It becomes a path.
            if (preg_match(Installation::VERSION_PATTERN, $version) !== 1) {
                throw new RuntimeException("\"$version\" is not a version.");
            }

            $this->open($version, $progress, $by);

            try {
                $this->step('preflight');
                $release = $this->find($version);
                $this->preflight($release, $changes, $withoutCopy);
                $this->step('download');
                $archive = $this->download($release);
                $this->step('verify');
                $this->verify($release, $archive);
                $this->step('stage');
                $this->stage($release, $archive);
                $this->step('maintenance');
                $this->maintenance();
                $this->step('copy');
                $this->copy($withoutCopy || $this->preflight->pending($release) === []);
                $this->step('prepare');
                $this->prepare();

                return $this->complete();
            } catch (Throwable $exception) {
                return $this->back($exception->getMessage(), $exception instanceof Refused ? 'refused' : 'failed');
            }
        });
    }

    /**
     * Bring the site back, or to the end, after an update whose process died. Null when there is none.
     *
     * @param  (Closure(string): void)|null  $say
     * @return Result|null
     *
     * @throws RuntimeException when another update is running, or this user or this journal is not one to go on with
     */
    public function recover(?Closure $say = null): ?array
    {
        if (! is_file($this->site->engine('journal.json'))) {
            return null;
        }

        return $this->locked($say, function (): ?array {
            $this->journal = $this->journal() ?? [];

            if ($this->journal === []) {
                return null;
            }

            $this->refuseStrangeJournal();

            $this->log("Recovering the update, which stopped at the step \"{$this->journal['step']}\".");
            $isSwitched = $this->site->current() === $this->journal['to'];

            if ($this->journal['step'] === 'finish') {
                return $this->finish();
            }

            if ($this->journal['back'] !== null) {
                return $this->back($this->journal['back']);
            }

            try {
                // Without a copy the old version does not work with this database any more: the only way is forward.
                if ($isSwitched || ($this->journal['copy'] === null && $this->isStranded())) {
                    return $this->complete($isSwitched);
                }
            } catch (Throwable $exception) {
                return $this->back($exception->getMessage());
            }

            return $this->back("The update stopped at the step \"{$this->journal['step']}\", because its process ended.");
        });
    }

    /**
     * What the scheduler asks each minute: whether narvi:update --scheduled has something to do. The panel knows by the
     * heartbeat that somebody asks.
     */
    public function hasWork(): bool
    {
        if (! $this->site->fromArchive || ! is_dir(storage_path('updates'))) {
            return false;
        }

        @touch(storage_path('updates/heartbeat'));

        foreach (glob(public_path('update-*.json')) ?: [] as $file) {
            if (filemtime($file) < time() - 3600) {
                @unlink($file);
            }
        }

        // Only the owner of the code can go on, so another user would try each minute for nothing.
        if (! $this->site->isOwn()) {
            return false;
        }

        $journal = $this->journal();

        return ($journal === null ? is_file(storage_path('updates/request.json')) : ! $journal['stuck']) && ! $this->isRunning();
    }

    /**
     * Whether an update began and did not end: it runs now, waits for recover(), or waits for a person.
     */
    public function isOpen(): bool
    {
        return $this->journal() !== null;
    }

    /**
     * Whether a release was tried here and took the site down for nothing. Nobody but a person tries it again.
     */
    public function hasFailed(string $version): bool
    {
        return in_array($version, $this->read('failed.json') ?? [], true);
    }

    /**
     * Whether a release was installed here. When the site does not run it, a person went back, and nobody but a person installs
     * it again.
     */
    public function hasInstalled(string $version): bool
    {
        return array_any(glob(storage_path('updates/runs/*/result.json')) ?: [], function (string $file) use ($version): bool {
            $run = json_decode((string) @file_get_contents($file), true);

            return ($run['state'] ?? null) === 'done' && ($run['to'] ?? null) === $version;
        });
    }

    /**
     * Whether a process holds the lock now. One that cannot be opened counts as held: nobody knows.
     */
    public function isRunning(): bool
    {
        $file = $this->site->engine('lock');

        if (! file_exists($file)) {
            return false;
        }

        $lock = @fopen($file, 'r');

        if ($lock === false) {
            return true;
        }

        $isFree = flock($lock, LOCK_SH | LOCK_NB);
        fclose($lock);

        return ! $isFree;
    }

    /**
     * Ask for an update, which the scheduler starts within a minute.
     *
     * @param  string|null  $changes  the fingerprint() of the changed files that the person agreed to lose
     * @return string the name of the file in public/ that follows it
     */
    public function request(string $version, ?string $changes, bool $withoutCopy, int $by): string
    {
        $progress = 'update-'.bin2hex(random_bytes(16)).'.json';

        Installation::replace(storage_path('updates/request.json'), (string) json_encode([
            'version' => $version, 'changes' => $changes, 'without_copy' => $withoutCopy, 'by' => $by, 'progress' => $progress, 'at' => time(),
        ]), 0600);

        return $progress;
    }

    /**
     * Take the request, if there is one that is not too old. It counts once, whatever comes of it.
     *
     * @return array{version: string, changes: string|null, without_copy: bool, by: int, progress: string}|null
     */
    public function takeRequest(): ?array
    {
        $request = $this->read('request.json');
        @unlink(storage_path('updates/request.json'));

        /** @var array{version: string, changes: string|null, without_copy: bool, by: int, progress: string}|null */
        return $request !== null && $request['at'] >= time() - self::REQUEST_MINUTES * 60 ? $request : null;
    }

    /**
     * @template TResult
     *
     * @param  (Closure(string): void)|null  $say
     * @param  Closure(): TResult  $work
     * @return TResult
     */
    private function locked(?Closure $say, Closure $work): mixed
    {
        $this->say = $say ?? $this->say;

        // Before the lock: made by root, it would keep the owner out for good.
        if (! $this->site->isOwn()) {
            throw new Refused("Another user owns {$this->site->root}/current. Run the command as that user.");
        }

        $file = $this->site->engine('lock');
        is_dir(dirname($file)) || @mkdir(dirname($file), 0755);
        $lock = @fopen($file, 'c') ?: throw new RuntimeException("Could not open $file. The user that owns {$this->site->root}/current must be able to write there.");

        // The programs started below inherit it, so it is free only when the last of them has ended too. Tried for a second,
        // because isRunning() takes it for a moment.
        for ($attempt = 1; ! flock($lock, LOCK_EX | LOCK_NB); $attempt++) {
            $attempt < 10 || throw new RuntimeException('Another update is running.');
            usleep(100_000);
        }

        // Whatever the shell or cron says: the web server must be able to read the new files.
        $umask = umask(0022);

        try {
            return $work();
        } finally {
            umask($umask);
            fclose($lock);
        }
    }

    private function open(string $to, ?string $progress, ?int $by): void
    {
        $from = $this->site->version;
        $run = now()->utc()->format('Ymd-His-v')."-$from-$to";

        @mkdir(storage_path("updates/runs/$run"), 0700, true) || throw new RuntimeException('Could not make '.storage_path("updates/runs/$run").'. The user that runs this command must be able to write there.');

        $this->journal = [
            'run' => $run,
            'from' => $from,
            'to' => $to,
            'step' => '',
            'started_at' => now()->toIso8601String(),
            'by' => $by,
            'progress' => $progress !== null && preg_match(self::PROGRESS_PATTERN, $progress) === 1 ? $progress : null,
            // Whether the old version does not work with the database of the new one.
            'one_way' => false,
            // Whether a person had put the site in maintenance mode, and whether this update did.
            'was_down' => app()->isDownForMaintenance(),
            'down' => false,
            // What /up answered before the update: a server error of before says nothing about the new release.
            'health' => null,
            // The migrations before the new release could run its own: null until then.
            'migrations' => null,
            'tables' => [],
            'copy' => null,
            'restoring' => false,
            // Why it is going back.
            'back' => null,
            // Nothing more can be done without a person.
            'stuck' => false,
            'warnings' => [],
        ];
    }

    /**
     * Its names become paths. Whoever can write here can write the code too, so this finds a mistake and not an attacker.
     */
    private function refuseStrangeJournal(): void
    {
        ['from' => $from, 'to' => $to, 'run' => $run, 'progress' => $progress] = $this->journal;

        if (preg_match(Installation::VERSION_PATTERN, $from) !== 1 || preg_match(Installation::VERSION_PATTERN, $to) !== 1
            || preg_match('/\A[0-9a-z][0-9a-z.-]*\z/', $run) !== 1
            || ($progress !== null && preg_match(self::PROGRESS_PATTERN, $progress) !== 1)) {
            throw new RuntimeException("{$this->site->engine('journal.json')} was not written by an update, so nothing was done.");
        }
    }

    private function step(string $step): void
    {
        $this->save(['step' => $step]);
        $this->log(ucfirst($step));
        $this->progress('running');
    }

    /**
     * The release, from what the official source answers now. An answer that cannot be trusted stops here, whatever was known.
     *
     * @return Release
     */
    private function find(string $version): array
    {
        try {
            $this->index->fetch();
        } catch (RuntimeException $exception) {
            throw new Refused($exception->getMessage(), previous: $exception);
        }

        $release = array_find($this->index->newerThan($this->site->version), fn (array $release): bool => $release['version'] === $version)
            ?? throw new Refused("No official release after {$this->site->version} has the version \"$version\".");

        $this->save(['one_way' => $this->index->isOneWay($this->site->version, $release)]);

        return $release;
    }

    /**
     * @param  Release  $release
     */
    private function preflight(array $release, bool|string $changes, bool $withoutCopy): void
    {
        $checks = $this->preflight->run($release, $changes, $withoutCopy);

        foreach ($checks as $check) {
            $this->log("  $check->status $check->name: $check->message");
        }

        $failed = array_filter($checks, fn (Check $check): bool => $check->status === 'failed');

        if ($failed !== []) {
            throw new Refused(implode(' ', array_map(fn (Check $check): string => "$check->message $check->fix", $failed)));
        }
    }

    /**
     * @param  Release  $release
     */
    private function download(array $release): string
    {
        File::deleteDirectory($this->site->engine('work'));
        File::makeDirectory($this->site->engine('work'), 0700);

        $archive = $this->site->engine("work/narvi-{$release['version']}.zip");
        $this->index->download($release, $archive);

        return $archive;
    }

    /**
     * @param  Release  $release
     */
    private function verify(array $release, string $archive): void
    {
        if (filesize($archive) !== $release['archive']['size'] || ! hash_equals($release['archive']['sha256'], (string) hash_file('sha256', $archive))) {
            throw new RuntimeException('The archive is not the one that the project signed.');
        }
    }

    /**
     * Put the new release beside the running one. Visitors see nothing of it.
     *
     * @param  Release  $release
     */
    private function stage(array $release, string $archive): void
    {
        ['from' => $from, 'to' => $to, 'run' => $run] = $this->journal;
        $root = $this->site->root;
        $staging = "$root/releases/.staging-$to";

        // What an earlier attempt left.
        $this->removeRelease($to);
        $this->unpack($release, $archive, $staging);

        $shipped = json_decode((string) @file_get_contents("$staging/releases/$to/manifest.json"), true);
        $found = Manifest::of($staging, $to);

        if (! is_array($shipped) || array_diff_assoc($shipped, $found) !== [] || array_diff_assoc($found, $shipped) !== []) {
            throw new RuntimeException('The files of the archive are not those of its manifest.');
        }

        foreach (glob("$root/releases/$from/blocks/site/*", GLOB_ONLYDIR) ?: [] as $composite) {
            $this->copyFolder($composite, "$staging/releases/$to/blocks/site/".basename($composite));
        }

        $this->copyFolder("$staging/public/build/$to", public_path("build/$to"));
        File::deleteDirectory("$staging/public/build");
        $this->copyFolder("$staging/public", storage_path("updates/runs/$run/public"));

        rename("$staging/releases/$to", "$root/releases/$to") || throw new RuntimeException("Could not make $root/releases/$to.");
        File::deleteDirectory($staging);
        File::deleteDirectory($this->site->engine('work'));
    }

    /**
     * @param  Release  $release
     */
    private function unpack(array $release, string $archive, string $folder): void
    {
        $to = $this->journal['to'];
        $zip = new ZipArchive;

        $zip->open($archive, ZipArchive::RDONLY) === true || throw new RuntimeException('The archive cannot be opened.');

        try {
            // Again, now that it is open: what is unpacked is what was signed, whatever happened to the file since.
            $this->verify($release, $archive);

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = (string) $zip->getNameIndex($index);

                if (! str_starts_with($name, 'narvi/') || preg_match('~(\A|/)\.{0,2}/|/\.{1,2}\z|[\\\\\0]~', $name) === 1) {
                    throw new RuntimeException("The archive names \"$name\", which is outside its folder.");
                }

                // The rest is for a new site: the launchers, "current" and the empty folders of storage/.
                if (preg_match('~\Anarvi/((?:releases/'.preg_quote($to, '~').'|public)/.+)\z~', $name, $path) !== 1) {
                    continue;
                }

                $target = "$folder/$path[1]";

                if (str_ends_with($name, '/')) {
                    File::ensureDirectoryExists($target);

                    continue;
                }

                File::ensureDirectoryExists(dirname($target));

                // Always a plain file, also for an entry that says it is a link.
                $source = $zip->getStreamIndex($index);
                $file = @fopen($target, 'x');
                $size = $zip->statIndex($index)['size'] ?? -1;

                if ($source === false || $file === false || @stream_copy_to_stream($source, $file) !== $size || ! fclose($file)) {
                    throw new RuntimeException("Could not unpack $path[1].");
                }
            }
        } finally {
            $zip->close();
        }
    }

    private function maintenance(): void
    {
        $this->save(['health' => rescue($this->ask(...), report: false), 'down' => ! $this->journal['was_down']]);

        if ($this->journal['was_down']) {
            return;
        }

        if (Artisan::call('down', ['--render' => 'errors::503', '--retry' => 60]) !== 0) {
            throw new RuntimeException('The site could not be put in maintenance mode.');
        }
    }

    private function copy(bool $withoutDatabase): void
    {
        $run = storage_path("updates/runs/{$this->journal['run']}");

        foreach ($this->preflight->lost() as $path => $kind) {
            if ($kind !== 'deleted' && is_file("{$this->site->root}/$path")) {
                File::ensureDirectoryExists(dirname("$run/changed/$path"));
                File::copy("{$this->site->root}/$path", "$run/changed/$path") || throw new RuntimeException("Could not copy $path.");
            }
        }

        $this->save(['migrations' => $this->database->migrations(), 'tables' => $this->database->tables()]);

        if ($withoutDatabase) {
            $this->log('  The database is not copied.');

            return;
        }

        $this->database->dump("$run/database.dump");
        $this->save(['copy' => "$run/database.dump"]);
        $this->log("  The copy of the database is $run/database.dump.");
    }

    /**
     * The new release changes the database and checks itself, in one transaction.
     */
    private function prepare(): void
    {
        $before = storage_path("updates/runs/{$this->journal['run']}/before.json");
        Installation::replace($before, (string) json_encode((object) $this->health->problems(), JSON_INVALID_UTF8_SUBSTITUTE), 0600);

        $result = Process::path($this->site->root)->forever()->run([php_binary(), "{$this->site->root}/releases/{$this->journal['to']}/artisan", 'narvi:update:prepare', $before]);
        $lines = explode("\n", trim($result->output()));
        $answer = json_decode((string) end($lines), true);

        $this->log(rtrim((string) preg_replace('/^/m', '  ', trim($answer['output'] ?? $result->output().$result->errorOutput()))));

        // A migration that ends PHP leaves the exit code 0, and nothing was changed or checked.
        if ($result->failed() || ($answer['ok'] ?? false) !== true) {
            throw new RuntimeException('The new version did not accept this site: '.($answer['message'] ?? 'it stopped without an answer.'));
        }
    }

    /**
     * From a prepared release to the end.
     *
     * @return Result
     */
    private function complete(bool $isSwitched = false): array
    {
        if (! $isSwitched) {
            $this->step('caches');
            $this->cache();
            $this->step('switch');
            // Written while there is space: on a full disk the way back can still rename it.
            Installation::replace($this->site->engine('back'), "{$this->journal['from']}\n");
            $this->switch($this->journal['to']);
        }

        $this->step('probe');
        $this->probe();

        return $this->finish();
    }

    private function cache(): void
    {
        // Turning a module on or off deletes the cached configuration, and "optimize" had written the events too.
        if (app()->configurationIsCached() || app()->eventsAreCached()) {
            $result = Process::path($this->site->root)->forever()->run([php_binary(), "{$this->site->root}/releases/{$this->journal['to']}/artisan", 'optimize']);

            if ($result->failed()) {
                throw new RuntimeException('The caches of the new version could not be made: '.trim($result->errorOutput() ?: $result->output()));
            }
        }
    }

    private function switch(string $version): void
    {
        // After a power cut "current" must not name files that never reached the disk.
        rescue(fn () => Process::timeout(60)->run(['sync']), report: false);

        Installation::replace("{$this->site->root}/current", "$version\n");
    }

    private function switchBack(string $version): void
    {
        $file = $this->site->engine('back');

        if (@file_get_contents($file) !== "$version\n" || ! @rename($file, "{$this->site->root}/current")) {
            $this->switch($version);
        }
    }

    /**
     * Ask the new release through the web server, which may run another PHP than this one.
     */
    private function probe(): void
    {
        $address = $this->address();

        try {
            $status = $this->ask();
        } catch (Throwable $exception) {
            $this->warn("The site could not be asked at $address whether it works: {$exception->getMessage()} Open it to see.");

            return;
        }

        if ($status >= 500 && $this->journal['health'] < 500) {
            throw new RuntimeException("With the new version $address answered $status.");
        }

        if ($status !== 200) {
            $this->warn("$address answered $status, so nobody knows whether the site works. Open it to see.");
        }
    }

    private function ask(): int
    {
        return Http::withUserAgent('Narvi')->connectTimeout(5)->timeout(20)->get($this->address())->status();
    }

    private function address(): string
    {
        return rtrim(config()->string('app.url'), '/').'/up';
    }

    /**
     * After this there is no way back: visitors write to the database again.
     *
     * @return Result
     */
    private function finish(): array
    {
        if ($this->journal['step'] !== 'finish') {
            $this->step('finish');
        }

        $this->attempt('The files in public/ could not be replaced', $this->publish(...));
        $this->attempt('The queue workers could not be told to restart', fn () => Artisan::call('queue:restart'));
        $this->attempt('The site could not leave maintenance mode. Run "php artisan up"', $this->up(...));
        $this->attempt('The old releases could not be removed', $this->prune(...));

        return $this->close('done', "Narvi {$this->journal['to']} is installed.");
    }

    /**
     * Replace the loose files of public/ that are as they were shipped. The launcher stays: see release/skeleton/.
     */
    private function publish(): void
    {
        ['from' => $from, 'to' => $to, 'run' => $run] = $this->journal;
        $hashes = fn (string $version): array => array_filter(
            (array) json_decode((string) file_get_contents("{$this->site->root}/releases/$version/manifest.json"), true),
            fn (string $path): bool => preg_match('~\Apublic/(?!build/|index\.php\z)(?!(.*/)?\.\.(/|\z))~', $path) === 1,
            ARRAY_FILTER_USE_KEY,
        );
        [$old, $new] = [$hashes($from), $hashes($to)];

        foreach (array_keys($old + $new) as $path) {
            $target = "{$this->site->root}/$path";
            $source = storage_path("updates/runs/$run/$path");
            [$before, $after] = [$old[$path] ?? null, $new[$path] ?? null];
            $now = file_exists($target) || is_link($target) ? (string) @hash_file('sha256', $target) : null;

            if ($before === $after || $now === $after) {
                continue;
            }

            if ($now !== $before) {
                $this->warn($after === null ? "$path was changed by hand, so it stays. The new version does not have it." : "$path was changed by hand, so it stays. The new one is $source.");
            } elseif ($after === null) {
                unlink($target);
            } elseif (hash('sha256', $content = (string) @file_get_contents($source)) !== $after) {
                // It waited in storage/, where others can write.
                $this->warn("$path was not replaced, because $source is not as it was shipped.");
            } else {
                File::ensureDirectoryExists(dirname($target));
                Installation::replace($target, $content);
            }
        }
    }

    /**
     * Remove every release but this one and the one before it, which is the way back by hand.
     */
    private function prune(): void
    {
        foreach ([...glob("{$this->site->root}/releases/{,.staging-}*", GLOB_ONLYDIR | GLOB_BRACE) ?: [], ...glob(public_path('build/*'), GLOB_ONLYDIR) ?: []] as $folder) {
            $version = str_replace('.staging-', '', basename($folder));

            if (preg_match(Installation::VERSION_PATTERN, $version) === 1 && ! in_array(basename($folder), [$this->journal['from'], $this->journal['to']], true)) {
                File::deleteDirectory($folder);
            }
        }
    }

    /**
     * Undo everything. When the process dies in here, recover() starts it again.
     *
     * @param  'failed'|'refused'  $state
     * @return Result
     */
    private function back(string $reason, string $state = 'failed'): array
    {
        ['from' => $from, 'to' => $to, 'copy' => $copy] = $this->journal;
        $this->log("Failed: $reason");

        $isStranded = $this->isStranded();

        if ($isStranded && $copy === null) {
            return $this->stop("$reason The database already changed for Narvi $to, and there is no copy to go back to. The site stays in maintenance mode. Fix the cause, then run \"php artisan narvi:update\" to go on.");
        }

        // Nobody could write while the site was down. If somebody took it out by hand, the copy no longer has everything.
        if ($isStranded && ! $this->journal['restoring'] && ! app()->isDownForMaintenance()) {
            return $this->stop("$reason The database already changed for Narvi $to, and somebody has ended the maintenance mode since. Going back would lose what was written after the copy, $copy. To do it, run \"php artisan down\", then \"php artisan narvi:update\".");
        }

        // The disk may be full, which is no reason to stay here.
        rescue(fn () => $this->save(['back' => $reason]), report: false);

        if ($this->site->current() !== $from) {
            $this->switchBack($from);
        }

        if ($isStranded) {
            $this->log('  Restoring the database.');
            $this->save(['restoring' => true]);

            try {
                $this->database->restore($copy, $this->journal['tables']);
                $this->save(['restoring' => false]);
            } catch (Throwable $exception) {
                return $this->stop("$reason Then the database could not be restored: {$exception->getMessage()} The site stays in maintenance mode. Fix the cause, then run \"php artisan narvi:update\" to try again, or restore the copy by hand: {$this->database->restoreCommand($copy)}");
            }
        }

        $this->up();

        if (array_search($this->journal['step'], self::STEPS, true) >= array_search('download', self::STEPS, true)) {
            $this->attempt('The files of the new version could not be removed', function () use ($to): void {
                File::deleteDirectory($this->site->engine('work'));
                $this->removeRelease($to);
            });
        }

        return $this->close($state, $reason);
    }

    /**
     * Whether the old version does not work with the database as it is now.
     */
    private function isStranded(): bool
    {
        return $this->journal['restoring'] || (
            $this->journal['one_way']
            && $this->journal['migrations'] !== null
            && array_diff($this->database->migrations(), $this->journal['migrations']) !== []
        );
    }

    /**
     * Give up until a person looks. The journal stays, so that the next narvi:update tries again.
     *
     * @return Result
     */
    private function stop(string $message): array
    {
        rescue(fn () => $this->save(['stuck' => true]), report: false);

        return $this->result('broken', $message);
    }

    /**
     * @param  'done'|'failed'|'refused'  $state
     * @return Result
     */
    private function close(string $state, string $message): array
    {
        $result = $this->result($state, $message);
        File::delete([$this->site->engine('back'), $this->site->engine('journal.json')]);

        rescue(function (): void {
            $runs = array_reverse(glob(storage_path('updates/runs/*'), GLOB_ONLYDIR) ?: []);
            array_map(File::deleteDirectory(...), array_slice($runs, self::KEPT_RUNS));
            File::delete(array_slice(array_values(array_filter(array_map(fn (string $run): string => "$run/database.dump", $runs), is_file(...))), self::KEPT_COPIES));
        }, report: false);

        return $result;
    }

    /**
     * @param  'done'|'failed'|'refused'|'broken'  $state
     * @return Result
     */
    private function result(string $state, string $message): array
    {
        $result = [
            'state' => $state,
            ...array_intersect_key($this->journal, array_flip(['from', 'to', 'step', 'started_at', 'by', 'copy', 'warnings', 'run'])),
            'message' => $message,
            'finished_at' => now()->toIso8601String(),
        ];

        $this->log("$state: $message");
        rescue(fn () => Installation::replace(storage_path("updates/runs/{$this->journal['run']}/result.json"), (string) json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), 0600), report: false);
        $this->progress($state === 'done' ? 'done' : 'failed');

        // An earlier step fails for reasons that pass, such as a network that is down, and no visitor noticed.
        if (in_array($state, ['failed', 'broken'], true) && array_search($this->journal['step'], self::STEPS, true) >= array_search('maintenance', self::STEPS, true) && ! $this->hasFailed($this->journal['to'])) {
            rescue(fn () => Installation::replace(storage_path('updates/failed.json'), (string) json_encode([...$this->read('failed.json') ?? [], $this->journal['to']])), report: false);
        }

        /** @var Result */
        return $result;
    }

    private function up(): void
    {
        if ($this->journal['down'] && Artisan::call('up') !== 0) {
            throw new RuntimeException('"php artisan up" failed.');
        }
    }

    /**
     * Remove a release that no visitor gets. A process that runs from its folder still loads classes from there: the next update
     * removes that one.
     */
    private function removeRelease(string $version): void
    {
        $root = $this->site->root;

        if ($this->site->current() === $version) {
            throw new RuntimeException("Narvi $version is the running release.");
        }

        foreach ([...$this->site->version === $version ? [] : ["$root/releases/$version", public_path("build/$version")], "$root/releases/.staging-$version"] as $folder) {
            if (is_dir($folder) && ! File::deleteDirectory($folder)) {
                throw new RuntimeException("Could not remove $folder.");
            }
        }
    }

    private function copyFolder(string $from, string $to): void
    {
        if (is_dir($from) && ! File::copyDirectory($from, $to)) {
            throw new RuntimeException("Could not copy $from to $to.");
        }
    }

    private function attempt(string $failure, Closure $work): void
    {
        try {
            $work();
        } catch (Throwable $exception) {
            $this->warn("$failure: {$exception->getMessage()}");
        }
    }

    private function warn(string $message): void
    {
        $this->journal['warnings'][] = $message;
        $this->log("  Warning: $message");
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function save(array $values): void
    {
        $this->journal = [...$this->journal, ...$values];

        Installation::replace($this->site->engine('journal.json'), (string) json_encode($this->journal, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), 0600);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function read(string $file): ?array
    {
        $content = json_decode((string) @file_get_contents(storage_path("updates/$file")), true);

        return is_array($content) ? $content : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function journal(): ?array
    {
        $content = json_decode((string) @file_get_contents($this->site->engine('journal.json')), true);

        return is_array($content) ? $content : null;
    }

    private function log(string $line): void
    {
        $file = storage_path("updates/runs/{$this->journal['run']}/log.txt");

        // Silent, because a full disk must not stop the way back.
        @file_put_contents($file, now()->toIso8601String()." $line\n", FILE_APPEND);
        @chmod($file, 0600);

        ($this->say)($line);
    }

    /**
     * For the panel, which cannot answer while the site is down. Anybody can read it, so it says nothing about the site.
     *
     * @param  'running'|'done'|'failed'  $state
     */
    private function progress(string $state): void
    {
        if ($this->journal['progress'] !== null) {
            rescue(fn () => Installation::replace(public_path($this->journal['progress']), (string) json_encode([
                'step' => (int) array_search($this->journal['step'], self::STEPS, true) + 1,
                'steps' => count(self::STEPS),
                'state' => $state,
            ])), report: false);
        }
    }
}
