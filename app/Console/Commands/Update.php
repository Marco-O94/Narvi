<?php

namespace App\Console\Commands;

use App\Installation\Check;
use App\Models\Setting;
use App\Narvi;
use App\Notifications\UpdateFinished;
use App\Updates\Database;
use App\Updates\Index;
use App\Updates\Installation;
use App\Updates\Preflight;
use App\Updates\Refused;
use App\Updates\Updater;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;

use function Laravel\Prompts\confirm;

/**
 * @phpstan-import-type Release from Index
 * @phpstan-import-type Result from Updater
 */
#[Signature('narvi:update
    {--to= : The version to install, instead of the newest}
    {--check : Only look for new releases. Works also on a site deployed with git}
    {--dry-run : Only say whether the update can be installed}
    {--accept-changes : Go on although files of Narvi were changed by hand. A copy of them stays}
    {--without-database-copy : Do not copy the database first. For a site that cannot, when you have a copy of your own}
    {--scheduled : For the scheduler: install what the panel asked for, and recover an interrupted update}
    {--automatic : For the scheduler: install at night what the setting of the panel allows}
    {--json : Print the result as JSON, and never ask anything}')]
#[Description('Update Narvi to a new official release')]
class Update extends Command
{
    use ReportsChecks;

    public function handle(Installation $site, Index $index, Preflight $preflight, Updater $updater, Database $database): int
    {
        if ($site->mode() === 'off') {
            return $this->end(false, 'Updates are off on this site: NARVI_UPDATES=off in .env.');
        }

        if ($this->option('check')) {
            return $this->check($index, $site);
        }

        try {
            if ($this->option('automatic')) {
                return $this->automatic($site, $index, $preflight, $updater);
            }

            // Before anything else: it brings the site out of maintenance mode.
            if (! $this->option('dry-run') && ! $updater->isRunning() && ($recovered = $updater->recover($this->follow(...))) !== null) {
                return $this->option('scheduled') ? $this->told($recovered, $index) : $this->result($recovered);
            }

            if ($this->option('scheduled')) {
                return $this->scheduled($site, $index, $updater, $database);
            }

            return $this->update($site, $index, $preflight, $updater);
        } catch (RuntimeException $exception) {
            // Told, and nothing broke. As root it would also make a log that the site cannot write.
            $exception instanceof Refused || Log::error('The update of Narvi stopped.', ['exception' => $exception]);

            return $this->end(false, $exception->getMessage());
        }
    }

    private function check(Index $index, Installation $site): int
    {
        $error = null;

        try {
            $index->fetch();
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
            Log::warning("The check for new releases of Narvi failed: $error");
        }

        $releases = $index->news($site->version);
        $this->warnOfSecurity($site, $index);

        if ($this->option('json')) {
            return $this->json([
                'ok' => $error === null,
                'installed' => $site->version,
                'available' => $releases[0]['version'] ?? null,
                'security' => array_any($releases, fn (array $release): bool => $release['security']),
                'checked_at' => $index->lastCheck()['checked_at'],
                'error' => $error,
                'releases' => $releases,
            ], $error === null);
        }

        $this->line('Installed: Narvi '.Narvi::label().'.');
        array_map($this->describe(...), $releases);

        if ($error !== null) {
            return $this->end(false, $error);
        }

        return $this->end(true, $releases === [] ? 'There is no newer release.' : "Narvi {$releases[0]['version']} is available.");
    }

    private function update(Installation $site, Index $index, Preflight $preflight, Updater $updater): int
    {
        $index->fetch();
        $releases = $index->newerThan($site->version);
        $version = $this->option('to') ?? $releases[0]['version'] ?? null;

        if ($version === null) {
            return $this->end(true, "Narvi $site->version is the newest release.");
        }

        $release = array_find($releases, fn (array $release): bool => $release['version'] === $version);

        if ($release === null) {
            return $this->end(false, "No official release after $site->version has the version \"$version\".");
        }

        $canAsk = $this->input->isInteractive() && ! $this->option('json') && ! $this->option('dry-run') && (stream_isatty(STDIN) || app()->runningUnitTests());
        $changes = $this->option('accept-changes');
        $withoutCopy = (bool) $this->option('without-database-copy');
        $checks = $preflight->run($release, $changes, $withoutCopy);

        if (! $this->option('json') || $this->option('dry-run')) {
            $status = $this->report($checks);

            // The check names the first hundred.
            if ($this->output->isVerbose() && ! $this->option('json')) {
                $lost = $preflight->lost();
                array_map(fn (string $path, string $kind) => $this->line(OutputFormatter::escape("        $kind $path")), array_keys($lost), $lost);
            }

            if ($this->option('dry-run')) {
                return $status;
            }
        }

        $failed = array_column(array_filter($checks, fn (Check $check): bool => $check->status === 'failed'), null, 'name');

        // The rest cannot be answered with a yes.
        if ($canAsk && array_diff_key($failed, ['changes' => 1, 'database_copy' => 1]) === []) {
            if (isset($failed['changes']) && confirm('The new version will not contain the changes to these files. Go on, and keep a copy of them?', false)) {
                $changes = $preflight->fingerprint($preflight->lost());
                unset($failed['changes']);
            }

            if (isset($failed['database_copy']) && confirm('Do you have a copy of the database of your own?', false)) {
                $withoutCopy = true;
                unset($failed['database_copy']);
            }
        }

        if ($failed !== []) {
            return $this->end(false, implode(' ', array_map(fn (Check $check): string => "$check->message $check->fix", $failed)), ['checks' => $checks]);
        }

        if ($canAsk) {
            array_map($this->describe(...), array_filter($releases, fn (array $between): bool => version_compare($between['version'], $version, '<=')));

            if (! confirm("Update Narvi $site->version to $version? The site shows a maintenance page, usually for less than a minute.")) {
                return $this->end(false, 'Nothing was changed.');
            }
        }

        return $this->result($this->uninterrupted($updater)->run($version, $changes, $withoutCopy, $this->follow(...)));
    }

    private function scheduled(Installation $site, Index $index, Updater $updater, Database $database): int
    {
        // Left where it is while an update runs.
        $request = $updater->isRunning() ? null : $updater->takeRequest();

        if ($request === null) {
            return $this->end(true, 'There is nothing to do.');
        }

        if ($site->mode() !== 'on') {
            return $this->end(false, 'This site is not updated from the panel: see NARVI_UPDATES in .env.');
        }

        // The PHP of the web server may not be able to look for pg_dump, so the person agreed to go on in case there is none.
        $withoutCopy = $request['without_copy'] && rescue($database->dumper(...), report: false) === null;

        return $this->told($this->uninterrupted($updater)->run($request['version'], $request['changes'] ?? false, $withoutCopy, $this->follow(...), $request['progress'], $request['by']), $index);
    }

    /**
     * Install the newest release that the setting allows and this server can run. It agrees to nothing: what a person would be
     * asked is a reason to leave the site alone and to write to the administrators.
     */
    private function automatic(Installation $site, Index $index, Preflight $preflight, Updater $updater): int
    {
        $level = Setting::automaticUpdates();

        if ($site->mode() !== 'on' || $level === 'off') {
            return $this->end(true, 'This site installs no release by itself.');
        }

        // Left to --scheduled, or to a person.
        if ($updater->isOpen() || $updater->isRunning()) {
            return $this->end(true, 'Another update did not end yet.');
        }

        $index->fetch();
        $refused = null;

        foreach ($index->automatic($site->version, $level) as $release) {
            // Nor an older one after it: only a newer release can have fixed what went wrong. A person who went back had a reason.
            if ($updater->hasFailed($release['version']) || $updater->hasInstalled($release['version'])) {
                break;
            }

            $failed = array_filter($preflight->run($release), fn (Check $check): bool => $check->status === 'failed');

            if ($failed === []) {
                return $this->told($this->uninterrupted($updater)->run($release['version'], say: $this->follow(...)), $index);
            }

            $refused ??= [$release['version'], $failed];

            // Another release may need less of the server. The other reasons are the same for each.
            if (array_diff(array_column($failed, 'name'), ['release', 'requirements']) !== []) {
                break;
            }
        }

        if ($refused === null) {
            return $this->end(true, 'There is no release to install.');
        }

        [$version, $failed] = $refused;
        $reasons = array_values(array_map(fn (Check $check): string => "$check->message $check->fix", $failed));
        $this->tellOnce('refused', $version, new UpdateFinished('refused', $site->version, $version, $reasons));

        return $this->end(false, "Narvi $version was not installed. ".implode(' ', $reasons));
    }

    /**
     * Write to the administrators about a security release that this site will not install by itself.
     */
    private function warnOfSecurity(Installation $site, Index $index): void
    {
        rescue(function () use ($site, $index): void {
            $automatic = array_column($index->automatic($site->version, $site->mode() === 'on' ? Setting::automaticUpdates() : 'off'), 'version');
            $release = array_find($index->newerThan($site->version), fn (array $release): bool => $release['security'] && ! in_array($release['version'], $automatic, true));

            if ($release !== null) {
                $this->tellOnce('available', $release['version'], new UpdateFinished('available', $site->version, $release['version'], releases: [$release]));
            }
        });
    }

    /**
     * Send a mail that would be the same tomorrow, unless the last of its kind was about the same version.
     */
    private function tellOnce(string $kind, string $version, UpdateFinished $mail): void
    {
        $mailed = (array) Setting::read(Setting::UPDATES_MAILED, []);

        if (($mailed[$kind] ?? null) !== $version) {
            $mail->toAdministrators();
            Setting::write(Setting::UPDATES_MAILED, [...$mailed, $kind => $version]);
        }
    }

    /**
     * What the scheduler does, nobody sees: the administrators get a mail.
     *
     * @param  Result  $result
     */
    private function told(array $result, Index $index): int
    {
        // A download that fails is tried again the next night, if the setting allows that release.
        $isForgotten = $result['state'] === 'failed' && ! app(Updater::class)->hasFailed($result['to']);
        $isRepeated = $isForgotten && rescue(fn (): bool => in_array($result['to'], array_column($index->automatic($result['from'], Setting::automaticUpdates()), 'version'), true), false);
        $mail = UpdateFinished::of($result, $index, $isRepeated);

        rescue(fn () => $isForgotten && $result['by'] === null ? $this->tellOnce('failed', $result['to'], $mail) : $mail->toAdministrators());

        return $this->result($result);
    }

    /**
     * A closed terminal or Ctrl+C would kill the update half way. Now the step that they reach fails, and the update goes back.
     */
    private function uninterrupted(Updater $updater): Updater
    {
        $this->trap(fn (): array => [SIGINT, SIGTERM, SIGHUP], function (): void {});

        return $updater;
    }

    private function follow(string $line): void
    {
        if (! $this->option('json')) {
            $this->line(OutputFormatter::escape($line));
        }
    }

    /**
     * @param  array{version: string, date: string, security: bool, notes: array<string, list<string>>}  $release
     */
    private function describe(array $release): void
    {
        $this->newLine();
        $this->line("Narvi {$release['version']}, {$release['date']}".($release['security'] ? '. It fixes a security problem.' : ''));

        foreach ($release['notes'] as $section => $notes) {
            $this->line("  $section");

            foreach ($notes as $note) {
                $this->line('  - '.OutputFormatter::escape($note));
            }
        }
    }

    /**
     * @param  Result  $result
     */
    private function result(array $result): int
    {
        return $this->end($result['state'] === 'done', $result['message'], ['result' => $result]);
    }

    /**
     * @param  array<string, mixed>  $more
     */
    private function end(bool $ok, string $message, array $more = []): int
    {
        if ($this->option('json')) {
            return $this->json(['ok' => $ok, 'message' => $message, ...$more], $ok);
        }

        $message = OutputFormatter::escape($message);
        $ok ? $this->info($message) : $this->error($message);

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function json(array $report, bool $ok): int
    {
        // Raw: the console would otherwise read "<...>" in the report as a style tag and drop it.
        $this->output->writeln((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), OutputInterface::OUTPUT_RAW);

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
