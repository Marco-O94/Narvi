<?php

namespace App\Updates;

use App\Installation\Check;
use App\Installation\Checks;
use RuntimeException;

/**
 * Everything that can refuse an update before it changes something, as the checks of narvi:doctor.
 *
 * Two of them ask for a decision instead: "changes" and "database_copy". They pass once a person has agreed.
 *
 * @phpstan-import-type Release from Index
 */
final readonly class Preflight
{
    /** Needed besides the archive, the files and the copy of the database: logs, caches, and what others write meanwhile. */
    private const int SPARE_BYTES = 100 * 1024 * 1024;

    public function __construct(
        private Installation $site,
        private Index $index,
        private Database $database,
        private Checks $checks,
    ) {}

    /**
     * @param  Release  $release
     * @param  bool|string  $changes  whether to lose the changes made to the files by hand: the fingerprint() of those a person saw, or true for any
     * @param  bool  $withoutCopy  whether a person has a copy of the database of their own
     * @return list<Check>
     */
    public function run(array $release, bool|string $changes = false, bool $withoutCopy = false): array
    {
        $installation = $this->installation();

        // The rest reads the folders of a site installed from an archive.
        if ($installation->status === 'failed') {
            return [$installation];
        }

        $doctor = array_values(array_filter($this->checks->run(), fn (Check $check): bool => in_array($check->name, ['app_key', 'storage', 'database'], true)));
        $hasDatabase = ! array_any($doctor, fn (Check $check): bool => $check->name === 'database' && $check->status === 'failed');
        $changed = Manifest::changes($this->site->root, $this->site->version);

        return [
            $installation,
            $this->release($release),
            $this->requirements($release, $hasDatabase),
            $this->permissions(),
            ...$doctor,
            $this->ownCode($changed),
            $this->changes($changed, $changes),
            $hasDatabase
                ? $this->databaseCopy($release, $withoutCopy)
                : new Check('database_copy', 'skipped', 'Needs "database", which did not pass.'),
            $this->space($release, $hasDatabase),
        ];
    }

    /**
     * The migrations of a release that have not run here.
     *
     * @param  Release  $release
     * @return list<string>
     */
    public function pending(array $release): array
    {
        return array_values(array_diff($release['migrations'], $this->database->migrations()));
    }

    /**
     * The files that a person changed and that the new release will not contain. Not the composites of the site, which move with
     * it, nor the loose files of public/, which stay as they are.
     *
     * @return array<string, 'added'|'changed'|'deleted'>
     */
    public function lost(): array
    {
        return $this->withoutKept(Manifest::changes($this->site->root, $this->site->version));
    }

    /**
     * Changes when one of those files does, so that consent counts for what a person saw.
     *
     * @param  array<string, string>  $lost
     */
    public function fingerprint(array $lost): string
    {
        return hash('sha256', (string) json_encode(array_map(
            fn (string $path): array => [$path, $lost[$path], (string) @hash_file('sha256', "{$this->site->root}/$path")],
            array_keys($lost),
        )));
    }

    /**
     * What to do besides agreeing, when the database cannot be copied.
     */
    public static function copyFix(): string
    {
        return __('Install the client programs of PostgreSQL, or set NARVI_PG_DUMP in .env.');
    }

    private function installation(): Check
    {
        $fail = fn (string $message, string $fix): Check => new Check('installation', 'failed', $message, $fix);

        return match (true) {
            PHP_OS_FAMILY === 'Windows' => $fail(__('Narvi cannot update itself on Windows.'), __('Install the new version by hand.')),
            ! $this->site->fromArchive => $fail(__('This site is deployed with git.'), __('Check out the tag of the new version: see docs/updates.md.')),
            $this->isContainer() && config('narvi.updates') !== 'on' => $fail(
                __('This site runs in a container. A new container would bring the old code back, on a database that has changed.'),
                __('Use an image of the new version. If the folder of the site is on a volume that stays, set NARVI_UPDATES=on in .env.'),
            ),
            // Only the command line updates: the PHP of the web server may be stricter.
            app()->runningInConsole() && ! function_exists('proc_open') => $fail(__('PHP may not start other programs here: proc_open is disabled.'), __('Enable it for the command line of PHP.')),
            $this->site->current() !== $this->site->version => $fail(
                __('This command runs Narvi :version, and the site runs ":current".', ['version' => $this->site->version, 'current' => (string) $this->site->current()]),
                __('Run the artisan file in :folder.', ['folder' => $this->site->root]),
            ),
            default => new Check('installation', 'ok', "Narvi {$this->site->version}, installed from an archive."),
        };
    }

    private function isContainer(): bool
    {
        // Silent, because open_basedir may not let PHP look there.
        return @is_file('/.dockerenv') || @is_file('/run/.containerenv') || getenv('KUBERNETES_SERVICE_HOST') !== false;
    }

    /**
     * @param  Release  $release
     */
    private function release(array $release): Check
    {
        $oldest = $release['requires']['narvi'];

        if (version_compare($this->site->version, $oldest, '>=')) {
            return new Check('release', 'ok', "Narvi {$release['version']}, signed by the project.");
        }

        $first = array_find($this->index->newerThan($this->site->version), fn (array $between): bool => version_compare($between['requires']['narvi'], $this->site->version, '<='))['version'] ?? $oldest;

        return new Check('release', 'failed', __('Narvi :version can only be installed over :oldest or later.', ['version' => $release['version'], 'oldest' => $oldest]), __('Update to :version first: :command', ['version' => $first, 'command' => "php artisan narvi:update --to=$first"]));
    }

    /**
     * @param  Release  $release
     */
    private function requirements(array $release, bool $hasDatabase): Check
    {
        ['php' => $php, 'extensions' => $extensions, 'postgres' => $postgres] = $release['requires'];

        $missing = [
            ...version_compare(PHP_VERSION, $php, '<') ? [__('PHP :needed (this is :version)', ['needed' => $php, 'version' => PHP_VERSION])] : [],
            ...array_map(fn (string $extension): string => __('the PHP extension :extension', ['extension' => $extension]), array_filter($extensions, fn (string $extension): bool => ! extension_loaded($extension))),
            ...$hasDatabase && $this->database->version() < $postgres ? [__('PostgreSQL :needed (this is :version)', ['needed' => $postgres, 'version' => $this->database->version()])] : [],
        ];

        return $missing === []
            ? new Check('requirements', 'ok', 'PHP, its extensions and PostgreSQL are recent enough.')
            : new Check('requirements', 'failed', __('The new version needs :needs.', ['needs' => implode(', ', $missing)]), __('Install it, for the command line and for the web server.'));
    }

    private function permissions(): Check
    {
        $root = $this->site->root;
        $paths = [$root, "$root/current", "$root/releases", public_path(), public_path('build'), storage_path('updates')];

        // A site from before this folder was in the archive, or one that restored storage/ without it.
        is_dir(storage_path('updates')) || @mkdir(storage_path('updates'), 0755);

        // Made by an update, perhaps of another user.
        $made = array_filter([storage_path('updates/runs'), ...array_map($this->site->engine(...), ['', 'lock', 'journal.json'])], file_exists(...));
        $refused = array_filter([...$paths, ...$made], fn (string $path): bool => ! is_writable($path));

        if ($refused !== []) {
            return new Check('permissions', 'failed', __('Missing or not writable: :paths.', ['paths' => implode(', ', $refused)]), __('Run the command as the user that owns these files, or give them to the user that runs it.'));
        }

        return $this->site->isOwn()
            ? new Check('permissions', 'ok', 'This user can write the files of the site.')
            : new Check('permissions', 'failed', __('Another user owns :path.', ['path' => "$root/current"]), __('Run the command as that user.'));
    }

    /**
     * An archive holds the packages and the assets of the project alone: those that a site added would be gone.
     *
     * @param  array<string, string>  $changed
     */
    private function ownCode(array $changed): Check
    {
        $release = "releases/{$this->site->version}";
        $own = array_filter(array_keys($changed), fn (string $path): bool => in_array($path, [
            "$release/composer.json",
            "$release/composer.lock",
            "$release/vendor/composer/installed.json",
            "public/build/{$this->site->version}/manifest.json",
        ], true) || ($changed[$path] === 'added' && preg_match('~\A'.preg_quote($release, '~').'/(resources/js/|blocks/site/[^/]+/index\.tsx\z)~', $path) === 1));

        if (config('inertia.ssr.enabled')) {
            $own[] = 'INERTIA_SSR_ENABLED in .env';
        }

        return $own === []
            ? new Check('own_code', 'ok', 'The site has no PHP packages, React blocks or server-side rendering of its own.')
            : new Check('own_code', 'failed', __('The site has code of its own that an archive does not hold: :files.', ['files' => implode(', ', array_slice($own, 0, 10))]), __('Deploy this site with git: see docs/install.md. Composites and blocks made in the panel are not affected.'));
    }

    /**
     * @param  array<string, 'added'|'changed'|'deleted'>  $changed
     */
    private function changes(array $changed, bool|string $accepted): Check
    {
        $lost = $this->withoutKept($changed);
        $count = count($lost);

        return match (true) {
            $lost === [] => new Check('changes', 'ok', 'No file of Narvi was changed by hand.'),
            $accepted === true || $accepted === $this->fingerprint($lost) => new Check('changes', 'ok', "Files changed by hand: $count. A copy of them stays in storage/updates/runs."),
            default => new Check('changes', 'failed', __('Files changed by hand, which the new version will not contain: :count. :files.', ['count' => $count, 'files' => implode(', ', array_map(
                fn (string $path): string => match ($lost[$path]) {
                    'added' => __(':path (added)', ['path' => $path]),
                    'changed' => __(':path (changed)', ['path' => $path]),
                    'deleted' => __(':path (deleted)', ['path' => $path]),
                },
                array_slice(array_keys($lost), 0, 100),
            )).($count > 100 ? ', ...' : '')]), __('Move them to a module or to a block of the site. To go on without them add --accept-changes: a copy stays in storage/updates/runs.')),
        };
    }

    /**
     * @param  array<string, 'added'|'changed'|'deleted'>  $changed
     * @return array<string, 'added'|'changed'|'deleted'>
     */
    private function withoutKept(array $changed): array
    {
        $composite = '~\Areleases/[^/]+/blocks/site/[^/]+/(block|fixtures)\.json\z~';

        return array_filter($changed, fn (string $path): bool => preg_match('~\Apublic/(?!build/)~', $path) !== 1 && preg_match($composite, $path) !== 1, ARRAY_FILTER_USE_KEY);
    }

    /**
     * @param  Release  $release
     */
    private function databaseCopy(array $release, bool $withoutCopy): Check
    {
        if ($this->pending($release) === []) {
            return new Check('database_copy', 'ok', 'The new version does not change the database, so no copy is made.');
        }

        $isOneWay = $this->index->isOneWay($this->site->version, $release);

        if ($withoutCopy) {
            return new Check('database_copy', 'ok', 'No copy of the database is made, as asked.'.($isOneWay ? ' After this update only a copy of your own brings the version of today back.' : ''));
        }

        try {
            $this->database->dumper();

            return new Check('database_copy', 'ok', sprintf('pg_dump will copy the database, which takes %.1f MB.', $this->database->size() / 1e6));
        } catch (RuntimeException $exception) {
            return new Check('database_copy', 'failed', $exception->getMessage().' '.($isOneWay
                ? __('The new version changes the database, and the version of today does not work with it any more. Without a copy there is no way back.')
                : __('The new version changes the database. An error during the change undoes it, but nothing protects from a later disaster.')),
                self::copyFix().' '.__('If you have a copy of your own, add --without-database-copy.'));
        }
    }

    /**
     * @param  Release  $release
     */
    private function space(array $release, bool $hasDatabase): Check
    {
        ['size' => $size, 'unpacked' => $unpacked] = $release['archive'];
        $needed = $size + 2 * $unpacked + ($hasDatabase && $this->pending($release) !== [] ? $this->database->size() : 0) + self::SPARE_BYTES;
        $megabytes = ceil($needed / 1e6);

        // The code and the storage may be on two disks.
        foreach ([$this->site->root, storage_path()] as $directory) {
            $free = rescue(fn (): float|false => disk_free_space($directory), false, report: false);

            if ($free === false) {
                return new Check('space', 'ok', "This host does not say how much space is free. The update needs $megabytes MB.");
            }

            if ($free < $needed) {
                return new Check('space', 'failed', __('The update needs :needed MB on the disk of :folder, and :free MB are free.', ['needed' => (int) $megabytes, 'folder' => $directory, 'free' => (int) floor($free / 1e6)]), __('Free some space, then run the command again.'));
            }
        }

        return new Check('space', 'ok', "There is space for the update, which needs $megabytes MB.");
    }
}
