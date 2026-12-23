<?php

namespace Tests\Feature\Updates;

use App\Updates\Index;
use App\Updates\Installation;
use App\Updates\Manifest;
use App\Updates\ReleaseKeys;
use App\Updates\Updater;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use ZipArchive;

/**
 * A site of ten files installed from an archive, and the releases it can update to, signed with a key made here. The engine works
 * on that site and never on this checkout. release/rehearse.php does the same with real releases.
 */
trait FakesASite
{
    private const string SOURCE = 'https://github.com/Marco-O94/Narvi/releases';

    /** What the artisan file of a release does when the engine calls narvi:update:prepare. */
    private const string ACCEPTS = 'echo json_encode(["ok" => true, "message" => "Ready.", "output" => "Nothing to migrate."]);';

    private const string REFUSES = 'echo json_encode(["ok" => false, "message" => "The page / is not valid.", "output" => "Migrated."]); exit(1);';

    private string $site;

    /** @var non-empty-string */
    private string $secret;

    /** @var array<string, mixed> the answers of the official source and of the site, by address */
    private array $answers = [];

    protected function setUpFakesASite(): void
    {
        $this->site = storage_path('framework/testing/site-'.bin2hex(random_bytes(6)));
        // Never the application: every test below replaces and removes files.
        $this->assertStringContainsString('/storage/framework/testing/', $this->site);

        $pair = sodium_crypto_sign_keypair();
        $this->secret = sodium_crypto_sign_secretkey($pair);
        $this->app->instance(ReleaseKeys::class, new ReleaseKeys(['test' => base64_encode(sodium_crypto_sign_publickey($pair))]));
        $this->app->instance(Installation::class, new Installation($this->site, '1.0.0', true));

        foreach (['app/public', 'app/blocks', 'framework/cache', 'framework/sessions', 'framework/views', 'logs', 'updates'] as $directory) {
            File::makeDirectory("$this->site/storage/$directory", 0755, true);
        }

        $this->release($this->site, '1.0.0');
        $this->write('current', "1.0.0\n");
        $this->write('.env', 'APP_KEY=secret');
        $this->write('storage/app/public/photo.jpg', 'photo');
        $this->write('public/.well-known/token', 'token');
        File::makeDirectory("$this->site/releases/1.0.0/bootstrap/cache", 0755, true);
        File::makeDirectory("$this->site/releases/.update", 0755);

        $this->app->useStoragePath("$this->site/storage");
        $this->app->usePublicPath("$this->site/public");
        // On a server that runs the tests in a container too.
        config(['narvi.updates' => 'on', 'app.url' => 'https://site.example']);

        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => value($this->answers[$request->url()] ?? null, $request));
        $this->answers['https://site.example/up'] = Http::response('up');
    }

    protected function tearDownFakesASite(): void
    {
        File::deleteDirectory($this->site);
    }

    private function updater(): Updater
    {
        return app(Updater::class);
    }

    /**
     * Publish a release at the official source, and let the site know it.
     *
     * @param  array<string, string|null>  $files  more files of the archive, by their name in it. Null leaves one out
     * @param  array<string, mixed>  $about  what the index says of it, instead of the truth
     */
    private function publish(string $version = '1.1.0', string $artisan = self::ACCEPTS, array $files = [], array $about = []): void
    {
        $folder = "$this->site-archive";
        $archive = "$folder.zip";
        $this->release("$folder/narvi", $version, $artisan);
        file_put_contents("$folder/narvi/current", $version);
        file_put_contents("$folder/narvi/artisan", 'launcher');

        $zip = new ZipArchive;
        $zip->open($archive, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addEmptyDir("narvi/releases/$version/bootstrap/cache");

        foreach (File::allFiles("$folder/narvi", true) as $file) {
            if (! array_key_exists('narvi/'.$file->getRelativePathname(), $files)) {
                $zip->addFromString('narvi/'.$file->getRelativePathname(), $file->getContents());
            }
        }

        foreach (array_filter($files, is_string(...)) as $name => $content) {
            $zip->addFromString($name, $content);
        }

        $zip->close();
        $content = File::get($archive);
        File::deleteDirectory($folder);
        File::delete($archive);

        $this->answers[self::SOURCE."/download/v$version/narvi-$version.zip"] = fn () => Http::response($content);
        $this->publishIndex([array_replace_recursive([
            ...$this->entry($version),
            'archive' => ['size' => strlen($content), 'unpacked' => 1000, 'sha256' => hash('sha256', $content)],
        ], $about)]);

        app(Index::class)->fetch();
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(string $version): array
    {
        return [
            'version' => $version, 'date' => '2027-01-20', 'security' => false, 'notes' => ['Added' => ["News of $version."]],
            'requires' => ['narvi' => '1.0.0', 'php' => '8.5.0', 'extensions' => ['sodium'], 'postgres' => 16],
            'database' => 'reversible', 'migrations' => [], 'archive' => ['size' => 1, 'unpacked' => 1, 'sha256' => ''],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $releases
     */
    private function publishIndex(array $releases, string $at = '2027-01-20T10:00:00Z'): string
    {
        $payload = json_encode(['format' => 1, 'published_at' => $at, 'releases' => $releases], JSON_THROW_ON_ERROR);
        $index = $this->sign($payload);
        $this->answers[self::SOURCE.'/latest/download/releases.json'] = fn () => Http::response($index);

        return $index;
    }

    private function sign(string $payload, string $key = 'test'): string
    {
        return json_encode(['payload' => $payload, 'signatures' => [
            ['key' => $key, 'signature' => base64_encode(sodium_crypto_sign_detached(ReleaseKeys::message($payload), $this->secret))],
        ]], JSON_THROW_ON_ERROR);
    }

    /**
     * The files of a release, as release/package.php lays them out.
     */
    private function release(string $root, string $version, string $artisan = self::ACCEPTS): void
    {
        foreach ([
            "releases/$version/artisan" => '<?php file_put_contents('.var_export("$this->site/storage/logs/calls", true).", \"$version \".implode(' ', array_slice(\$argv, 1)).\"\\n\", FILE_APPEND); $artisan",
            "releases/$version/app/Code.php" => "code of $version",
            "releases/$version/composer.json" => '{}',
            "releases/$version/vendor/autoload.php" => "vendor of $version",
            'public/index.php' => 'launcher',
            'public/favicon.ico' => "icon of $version",
            "public/build/$version/manifest.json" => "assets of $version",
        ] as $file => $content) {
            File::ensureDirectoryExists(dirname("$root/$file"));
            File::put("$root/$file", $content);
        }

        File::put("$root/releases/$version/manifest.json", (string) json_encode(Manifest::of($root, $version)));
    }

    /**
     * Programs of PostgreSQL that can copy any database, and what they do besides answering.
     */
    private function fakePostgres(string $dump = '', string $restore = ''): void
    {
        $this->write('bin/pg_dump', "#!/bin/sh\ncase \"\$*\" in *--version*) echo 'pg_dump (PostgreSQL) 99.0'; exit 0;; esac\n$dump\n");
        $this->write('bin/pg_restore', "#!/bin/sh\ntouch $this->site/restored\n$restore\n");
        array_map(fn (string $name): bool => chmod("$this->site/bin/$name", 0755), ['pg_dump', 'pg_restore']);
        config(['narvi.pg_dump' => "$this->site/bin/pg_dump"]);
    }

    private function write(string $file, string $content): void
    {
        File::ensureDirectoryExists(dirname("$this->site/$file"));
        File::put("$this->site/$file", $content);
    }

    private function read(string $file): string
    {
        return File::get("$this->site/$file");
    }

    /**
     * Everything that an update which does not succeed must leave as it was.
     *
     * @return array<string, string>
     */
    private function snapshot(): array
    {
        $files = ['down' => app()->isDownForMaintenance() ? 'yes' : 'no'];

        foreach (File::allFiles($this->site, true) as $file) {
            $path = $file->getRelativePathname();

            if (! str_starts_with($path, 'storage/updates/') && ! str_starts_with($path, 'releases/.update/') && $path !== 'storage/logs/calls' && $path !== 'storage/framework/maintenance.php') {
                $files[$path] = $file->getContents();
            }
        }

        foreach (File::directories("$this->site/releases") as $release) {
            $files[basename($release).'/'] = '';
        }

        ksort($files);

        return $files;
    }
}
