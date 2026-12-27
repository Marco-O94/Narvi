<?php

namespace App\Installation;

use App\Http\Requests\Admin\MediaUploadRequest;
use App\MediaVariants;
use App\Models\Media;
use App\Models\User;
use App\Narvi;
use App\Site;
use App\Theme;
use Closure;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Vite as ViteAssets;
use Illuminate\Foundation\ViteException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Vite;
use Illuminate\Validation\ValidationException;
use Inertia\Ssr\BundleDetector;
use Inertia\Ssr\HttpGateway;
use stdClass;
use Symfony\Component\Finder\Finder;
use Throwable;

/**
 * What a site needs in order to work. narvi:doctor only looks, narvi:install also repairs.
 *
 * What can go wrong in the checks that the panel shows goes through __(): the rendering, and those that App\Updates\Preflight asks for. Only the terminal shows the rest.
 */
final readonly class Checks
{
    public function __construct(private Migrator $migrator) {}

    /**
     * Run every check. One that needs another that did not pass is skipped.
     *
     * @param  array<string, Closure(): string>  $repairs  by the name of the check: called when it fails, returns what it did
     * @return list<Check>
     */
    public function run(array $repairs = []): array
    {
        $run = fn (string $name, Closure $check): Check => $this->check($name, $check, $repairs[$name] ?? null);

        $database = $run('database', $this->database(...));
        $migrations = $database->status === 'ok'
            ? $run('migrations', $this->migrations(...))
            : new Check('migrations', 'skipped', 'Needs "database", which did not pass.');

        return [
            $run('php', $this->php(...)),
            $run('app_key', $this->appKey(...)),
            $run('storage', $this->storage(...)),
            $database,
            $migrations,
            $run('storage_link', $this->storageLink(...)),
            $run('assets', $this->assets(...)),
            $migrations->status === 'ok'
                ? $run('fonts', fn (): Check => self::fonts(Site::current()->theme))
                : new Check('fonts', 'skipped', 'Needs "migrations", which did not pass.'),
            $run('images', $this->images(...)),
            $run('uploads', fn (): Check => self::uploads(UploadedFile::getMaxFilesize())),
            $migrations->status === 'ok'
                ? $run('media_files', $this->mediaFiles(...))
                : new Check('media_files', 'skipped', 'Needs "migrations", which did not pass.'),
            $run('rendering', self::rendering(...)),
            $migrations->status === 'ok'
                ? $run('administrator', $this->administrator(...))
                : new Check('administrator', 'skipped', 'Needs "migrations", which did not pass.'),
        ];
    }

    /**
     * Whether the web server can serve the uploaded files.
     */
    public static function storageIsLinked(): bool
    {
        // Not only is_dir(): a link copied from another checkout can lead to the files of that one.
        // From the configuration, because asking the disk creates its directory.
        return is_dir(public_path('storage'))
            && realpath(public_path('storage')) === realpath(config('filesystems.disks.public.root'));
    }

    /**
     * Whether the text of a page reaches a reader that runs no JavaScript.
     */
    public static function rendering(): Check
    {
        if (! config('inertia.ssr.enabled')) {
            return new Check('rendering', 'warning', __('Server-side rendering is off, so who does not run JavaScript, such as the crawlers of some AI services, gets pages without their text.'), __('For a public site turn it on: see "Server-side rendering" in docs/install.md. It needs Node on the server and a site deployed with git.'));
        }

        // Without the bundle no page is sent to the process, also when it answers.
        return app(BundleDetector::class)->detect() !== null && app(HttpGateway::class)->isHealthy()
            ? new Check('rendering', 'ok', 'The renderer answers, so pages have their text without JavaScript.')
            : new Check('rendering', 'failed', __('Server-side rendering is on and does not work, so who does not run JavaScript gets pages without their text.'), __('Run "npm run build:ssr", then keep "php artisan inertia:start-ssr" running. To do without it, set INERTIA_SSR_ENABLED=false.'));
    }

    /**
     * The same for the panel, which shows only what is not right.
     */
    public static function renderingProblem(): ?Check
    {
        $check = self::rendering();

        return $check->status === 'ok' ? null : $check;
    }

    /**
     * Whether visitors get the fonts of a theme. Without them the pages show, with the fonts that each device has.
     */
    public static function fonts(stdClass $theme): Check
    {
        try {
            // Laravel says nothing when there is no list of fonts, and the page then has none.
            // A copy, because Vite writes a font only once: the page that shows this would then not preload its own.
            $areServed = (string) (clone app(ViteAssets::class))->fonts(Theme::fonts($theme)) !== '';
        } catch (ViteException) {
            $areServed = false;
        }

        return $areServed
            ? new Check('fonts', 'ok', 'The fonts of the theme are served.')
            : new Check('fonts', 'warning', __('The site does not serve the fonts of its theme (:fonts), so visitors see the text in a font of their device.', ['fonts' => implode(', ', Theme::fonts($theme))]), match (true) {
                Vite::isRunningHot() => __('The development server has lost the list of the fonts, or started before a font was added. Stop it and start it again.'),
                Narvi::fromArchive() => __('Copy public/:directory from the archive of this version.', ['directory' => Narvi::buildDirectory()]),
                default => __('The assets are older than the code. Run "npm run build".'),
            });
    }

    public static function fontsProblem(Site $site): ?Check
    {
        $check = self::fonts($site->theme);

        return $check->status === 'ok' ? null : $check;
    }

    /**
     * @param  Closure(): Check  $check
     * @param  (Closure(): string)|null  $repair
     */
    private function check(string $name, Closure $check, ?Closure $repair): Check
    {
        $result = null;

        try {
            $result = $check();

            if ($result->status !== 'failed' || $repair === null) {
                return $result;
            }

            $done = $repair();
            $result = $check();

            return $result->status === 'ok' ? new Check($name, 'ok', $done) : $result;
        } catch (Throwable $exception) {
            return new Check($name, 'failed', match (true) {
                $exception instanceof ValidationException => implode(' ', $exception->validator->errors()->all()),
                // Its own message holds the values of the query, such as the hash of a password.
                $exception instanceof QueryException => (string) $exception->getPrevious()?->getMessage(),
                default => $exception->getMessage(),
            }, $result->fix ?? __('Fix the error, then run the command again.'));
        }
    }

    private function php(): Check
    {
        $require = json_decode((string) file_get_contents(base_path('composer.json')), true)['require'];
        $version = ltrim($require['php'], '^');

        if (version_compare(PHP_VERSION, $version, '<')) {
            return new Check('php', 'failed', 'PHP is '.PHP_VERSION.'.', "Install PHP $version or later, for the command line and for the web server.");
        }

        $missing = array_filter(
            array_keys($require),
            fn (int|string $package): bool => str_starts_with("$package", 'ext-') && ! extension_loaded(substr("$package", 4)),
        );

        return $missing === []
            ? new Check('php', 'ok', 'PHP '.PHP_VERSION.' with every required extension.')
            : new Check('php', 'failed', 'Missing PHP extensions: '.implode(', ', $missing).'.', 'Install and enable them, for the command line and for the web server.');
    }

    private function images(): Check
    {
        $unread = array_filter(array_keys(Media::EXTENSIONS), fn (string $mimeType): bool => MediaVariants::library($mimeType) === null);

        return array_intersect($unread, ['image/jpeg', 'image/png']) === []
            ? new Check('images', 'ok', 'Uploaded images get smaller copies'.($unread === [] ? '.' : ', except '.implode(', ', $unread).', shown as uploaded.'))
            : new Check('images', 'failed', 'No PHP extension can make smaller copies of the uploaded images, so visitors download the originals.', 'Install and enable gd or imagick, with support for JPEG, PNG and WebP, for the command line and for the web server. Then run "php artisan narvi:media:variants".');
    }

    /**
     * @param  int|float  $bytes  the most that this PHP takes in one file
     */
    public static function uploads(int|float $bytes): Check
    {
        $accepted = MediaUploadRequest::MAX_KILOBYTES / 1024;

        return $bytes >= $accepted * 1024 ** 2
            ? new Check('uploads', 'ok', "PHP accepts images of $accepted MB, the most that Narvi takes.")
            : new Check(
                'uploads',
                'warning',
                'This PHP refuses images over '.round($bytes / 1024 ** 2, 1).' MB, and many photos of a phone are larger: upload_max_filesize is '.ini_get('upload_max_filesize').' and post_max_size is '.ini_get('post_max_size').". Narvi takes images of $accepted MB.",
                "Set upload_max_filesize to {$accepted}M and post_max_size to ".($accepted + 2).'M in the php.ini of the web server, then restart its PHP. The php.ini of this command line can be another file: the Media page shows the limit that counts.',
            );
    }

    private function mediaFiles(): Check
    {
        // From the configuration, because asking the disk creates its directory.
        $count = is_dir(config('filesystems.disks.public.root')) ? count(MediaVariants::orphans()) : 0;

        return $count === 0
            ? new Check('media_files', 'ok', 'Every file of the media library belongs to an image.')
            : new Check('media_files', 'warning', ($count === 1 ? '1 file' : "$count files").' of storage/app/public/media '.($count === 1 ? 'belongs' : 'belong').' to no image of the library, and anyone with the address can still see '.($count === 1 ? 'it' : 'them').'.', 'Run "php artisan narvi:media:orphans" to list them, and with --delete to delete those that nothing uses.');
    }

    private function appKey(): Check
    {
        if (blank(config('app.key'))) {
            return new Check('app_key', 'failed', __('APP_KEY is not set.'), __('Copy .env.example to .env if there is no .env, run "php artisan config:clear", then "php artisan key:generate".'));
        }

        try {
            app('encrypter');
        } catch (Throwable $exception) {
            return new Check('app_key', 'failed', $exception->getMessage(), __('Restore the APP_KEY of this site. A new one makes what was encrypted with the old one unreadable.'));
        }

        return new Check('app_key', 'ok', 'APP_KEY is set.');
    }

    private function storage(): Check
    {
        $directories = [
            storage_path('app'),
            storage_path('app/public'),
            storage_path('framework/cache'),
            storage_path('framework/sessions'),
            storage_path('framework/views'),
            storage_path('logs'),
            app()->bootstrapPath('cache'),
        ];

        $refused = array_filter($directories, fn (string $directory): bool => ! is_dir($directory) || ! is_writable($directory));

        if ($refused === []) {
            // What another user, such as root, made later inside them.
            $finder = fn (string ...$directories): Finder => Finder::create()->ignoreUnreadableDirs()->in(array_map(storage_path(...), $directories));
            $inside = [
                ...array_keys(iterator_to_array($finder('app', 'framework')->directories())),
                ...array_keys(iterator_to_array($finder('logs')->files()->name('*.log'))),
            ];
            $refused = array_filter($inside, fn (string $path): bool => ! is_writable($path));
        }

        $full = array_filter([storage_path('app'), storage_path('framework'), storage_path('logs')], self::diskIsFull(...));

        if ($refused === [] && $full !== []) {
            return new Check('storage', 'failed', __('The disk is full: :paths.', ['paths' => implode(', ', $full)]), __('Free some space on the disk that holds them.'));
        }

        return $refused === []
            ? new Check('storage', 'ok', 'The storage directories and the logs are writable by this user.')
            : new Check('storage', 'failed', __('Missing or not writable: :paths.', ['paths' => implode(', ', $refused)]), __('Create them and give them to the user that runs PHP for the web server, then run this command as that user.'));
    }

    /**
     * Less than 1 MB: not enough for a block with its lines in the logs. A host may not say how much is left.
     */
    public static function diskIsFull(string $directory): bool
    {
        $free = rescue(fn (): float|false => disk_free_space($directory), false, report: false);

        return $free !== false && $free < 1024 * 1024;
    }

    private function database(): Check
    {
        $driver = DB::connection()->getDriverName();

        if ($driver !== 'pgsql') {
            return new Check('database', 'failed', __('The database driver is ":driver".', ['driver' => $driver]), __('Narvi needs PostgreSQL: set DB_CONNECTION=pgsql, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD.'));
        }

        try {
            DB::connection()->getPdo();
        } catch (Throwable $exception) {
            return new Check('database', 'failed', __('PostgreSQL cannot be reached: :reason', ['reason' => $exception->getMessage()]), __('Check that PostgreSQL runs, that the database exists, and DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD.'));
        }

        return new Check('database', 'ok', 'PostgreSQL answers.');
    }

    private function migrations(): Check
    {
        $files = array_keys($this->migrator->getMigrationFiles([database_path('migrations'), ...$this->migrator->paths()]));
        $pending = count(array_diff($files, $this->migrator->repositoryExists() ? $this->migrator->getRepository()->getRan() : []));

        return $pending === 0
            ? new Check('migrations', 'ok', 'The database is up to date.')
            : new Check('migrations', 'failed', "Migrations to run: $pending.", 'Run "php artisan migrate --force".');
    }

    private function storageLink(): Check
    {
        return self::storageIsLinked()
            ? new Check('storage_link', 'ok', 'public/storage leads to the uploaded files.')
            : new Check('storage_link', 'failed', 'public/storage does not lead to the uploaded files, so images are not shown.', 'Run "php artisan storage:link --force". If public/storage is a directory and not a link, move it away first.');
    }

    private function assets(): Check
    {
        $directory = Narvi::buildDirectory();

        return is_file(public_path("$directory/manifest.json"))
            ? new Check('assets', 'ok', 'The front-end assets are built.')
            : new Check('assets', 'failed', "public/$directory/manifest.json is missing, so no page can be shown.", Narvi::fromArchive()
                ? "Copy public/$directory from the archive of this version."
                : 'Run "npm ci" and "npm run build", or copy a public/build made elsewhere from the same version of the code.');
    }

    private function administrator(): Check
    {
        return User::query()->where('is_admin', true)->exists()
            ? new Check('administrator', 'ok', 'There is an administrator.')
            : new Check('administrator', 'failed', 'There is no administrator.', 'Run "php artisan narvi:install" with --email, --name and --password-stdin, or in a terminal to be asked for them. For an account that exists, run "php artisan narvi:admin <email>".');
    }
}
