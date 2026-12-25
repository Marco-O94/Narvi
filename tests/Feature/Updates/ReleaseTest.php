<?php

namespace Tests\Feature\Updates;

use App\Narvi;
use App\Updates\ReleaseKeys;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;
use ZipArchive;

/**
 * The scripts of release/, on a small copy of the project with throwaway keys.
 */
class ReleaseTest extends TestCase
{
    private string $folder;

    private string $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = storage_path('framework/testing/release-'.bin2hex(random_bytes(4)));
        $this->project = "$this->folder/project";

        File::copyDirectory(base_path('release'), "$this->project/release");

        // What the scripts load, and what the archive needs.
        foreach (['app/Narvi.php', 'app/Updates/Manifest.php', 'app/Updates/ReleaseKeys.php', 'composer.json', 'CHANGELOG.md', 'artisan', 'public/index.php', '.env.example'] as $file) {
            File::copy(base_path($file), $this->path($file));
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    public function test_this_version_can_be_released_or_is_in_development(): void
    {
        if (str_ends_with(Narvi::VERSION, '-dev')) {
            $this->fails(['release/check.php', 'v'.Narvi::VERSION], 'cannot be released');

            return;
        }

        $this->succeeds(['release/check.php', 'v'.Narvi::VERSION]);
        $this->fails(['release/check.php', 'v9.9.9'], 'The tag must be v'.Narvi::VERSION);
    }

    public function test_a_tag_needs_the_same_version_in_the_changelog_and_notes_that_a_site_can_show(): void
    {
        $this->pretend('1.2.3');
        $this->succeeds(['release/check.php', 'v1.2.3']);

        foreach ([
            "## [1.2.2] - 2027-01-20\n\n### Added\n\n- One.\n" => 'The top entry of CHANGELOG.md must be',
            "## [1.2.3] - 2027-02-30\n\n### Added\n\n- One.\n" => 'The top entry of CHANGELOG.md must be',
            "## [Unreleased]\n\n## [1.2.3] - 2027-01-20\n\n### Added\n\n- One.\n" => 'The top entry of CHANGELOG.md must be',
            "## [1.2.3] - 2027-01-20\n\n### Added\n" => 'is empty',
            "## [1.2.3] - 2027-01-20\n\n### Added\n\n- One\n  and more.\n" => 'neither a known section nor an entry',
            "## [1.2.3] - 2027-01-20\n\n### Secruity\n\n- One.\n" => 'neither a known section nor an entry',
        ] as $changelog => $message) {
            File::put($this->path('CHANGELOG.md'), "# Changelog\n\n$changelog");
            $this->fails(['release/check.php', 'v1.2.3'], $message);
        }
    }

    public function test_a_key_is_written_once_outside_the_repository_and_only_for_its_owner(): void
    {
        $this->fails(['release/keys.php', '2027a', "$this->project/private"], 'must be outside the repository');
        $this->fails(['release/keys.php', '2027a', "$this->folder/missing/private"], 'does not exist');

        $line = $this->key('2027a');

        $this->assertSame('0600', substr(sprintf('%o', fileperms("$this->folder/2027a")), -4));
        $private = File::get("$this->folder/2027a");
        $this->assertStringNotContainsString(trim($private), $line);
        $this->fails(['release/keys.php', '2027a', "$this->folder/2027a"], 'exists already');
        $this->assertSame($private, File::get("$this->folder/2027a"));
    }

    public function test_each_release_goes_first_in_an_index_that_the_sites_accept(): void
    {
        $key = $this->pretend('1.0.0');
        $this->sign('--first');

        $keys = new ReleaseKeys(['try' => $key]);
        $first = json_decode($keys->open(File::get("$this->folder/archive/releases.json")), true);

        $this->assertSame(1, $first['format']);
        $this->assertSame(['1.0.0', false, ['Added' => ['A rehearsal.']], 'reversible'], [
            $first['releases'][0]['version'], $first['releases'][0]['security'], $first['releases'][0]['notes'], $first['releases'][0]['database'],
        ]);
        $this->assertSame(['size' => 7, 'unpacked' => 1234, 'sha256' => hash('sha256', 'archive')], $first['releases'][0]['archive']);
        $this->assertSame(['narvi' => '0.1.0', 'php' => '8.5.0', 'postgres' => 16], array_diff_key($first['releases'][0]['requires'], ['extensions' => 1]));
        $this->assertSame([], $first['releases'][0]['migrations']);
        $this->assertContains('sodium', $first['releases'][0]['requires']['extensions']);

        File::move("$this->folder/archive/releases.json", "$this->folder/previous.json");
        $this->fails(['release/sign.php', "$this->folder/archive", "$this->folder/previous.json"], '1.0.0 is not higher than 1.0.0', 'try');

        $this->version('1.0.1', "### Security\n\n- A hole is closed.\n");
        File::put($this->path('database/migrations/2027_01_02_000000_one.php'), '');
        File::put($this->path('modules/shop/database/migrations/2027_01_01_000000_two.php'), '');
        $this->sign("$this->folder/previous.json");
        $second = json_decode($keys->open(File::get("$this->folder/archive/releases.json")), true);

        $this->assertSame(['1.0.1', '1.0.0'], array_column($second['releases'], 'version'));
        $this->assertTrue($second['releases'][0]['security']);
        $this->assertEqualsCanonicalizing(['2027_01_02_000000_one', '2027_01_01_000000_two'], $second['releases'][0]['migrations']);
        $this->assertSame($first['releases'][0], $second['releases'][1]);
    }

    public function test_it_does_not_extend_an_index_that_somebody_changed(): void
    {
        $this->pretend('1.0.0');
        $this->sign('--first');
        File::put("$this->folder/previous.json", str_replace('A rehearsal', 'B rehearsal', File::get("$this->folder/archive/releases.json")));
        File::delete("$this->folder/archive/releases.json");
        $this->version('1.0.1', "### Fixed\n\n- One.\n");

        $this->fails(['release/sign.php', "$this->folder/archive", "$this->folder/previous.json"], 'not signed with a key of this version', 'try');
        $this->assertFileDoesNotExist("$this->folder/archive/releases.json");
    }

    public function test_it_signs_with_every_key_it_is_given_and_with_none_that_the_sites_do_not_know(): void
    {
        $old = $this->pretend('1.0.0');
        $line = $this->key('new');
        $this->fails(['release/sign.php', "$this->folder/archive", '--first'], 'is not in App\Updates\ReleaseKeys', 'new');
        $this->fails(['release/sign.php', "$this->folder/archive", '--first'], 'NARVI_RELEASE_KEY is empty');

        File::replaceInFile('KEYS = [', "KEYS = [\n$line", $this->path('app/Updates/ReleaseKeys.php'));
        $this->sign('--first', 'try', 'new');
        $index = File::get("$this->folder/archive/releases.json");

        $this->assertSame(['try', 'new'], array_column(json_decode($index, true)['signatures'], 'key'));
        (new ReleaseKeys(['try' => $old]))->open($index);
        (new ReleaseKeys(['new' => explode("'", $line)[3]]))->open($index);
    }

    public function test_only_the_archive_that_was_signed_is_published(): void
    {
        $this->pretend('1.0.0');
        $this->fails(['release/verify.php', "$this->folder/archive"], 'releases.json is not in');
        $this->sign('--first');
        $this->succeeds(['release/verify.php', "$this->folder/archive"]);

        // The same size.
        File::put("$this->folder/archive/narvi-1.0.0.zip", 'ARCHIVE');
        $this->fails(['release/verify.php', "$this->folder/archive"], 'not the archive that was signed');

        File::put("$this->folder/archive/narvi-1.0.0.zip", 'archive');
        File::replaceInFile('A rehearsal', 'B rehearsal', "$this->folder/archive/releases.json");
        $this->fails(['release/verify.php', "$this->folder/archive"], 'not signed');
    }

    public function test_the_archive_has_the_layout_of_a_site_and_nothing_that_a_site_does_not_need(): void
    {
        $this->checkout();
        $this->succeeds(['release/package.php', "$this->folder/out"]);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open("$this->folder/out/narvi-1.0.0.zip"));
        $names = array_map($zip->getNameIndex(...), range(0, $zip->numFiles - 1));
        sort($names);

        $this->assertSame([
            'narvi/.env.example',
            'narvi/artisan',
            'narvi/current',
            'narvi/public/build/1.0.0/fonts-manifest.json',
            'narvi/public/build/1.0.0/manifest.json',
            'narvi/public/favicon.ico',
            'narvi/public/index.php',
            'narvi/releases/.update/',
            'narvi/releases/1.0.0/.env.example',
            'narvi/releases/1.0.0/CHANGELOG.md',
            'narvi/releases/1.0.0/app/Narvi.php',
            'narvi/releases/1.0.0/app/Updates/Manifest.php',
            'narvi/releases/1.0.0/app/Updates/ReleaseKeys.php',
            'narvi/releases/1.0.0/artisan',
            'narvi/releases/1.0.0/bootstrap/cache/',
            'narvi/releases/1.0.0/composer.json',
            'narvi/releases/1.0.0/manifest.json',
            'narvi/releases/1.0.0/public/index.php',
            'narvi/releases/1.0.0/vendor/autoload.php',
            'narvi/releases/1.0.0/vendor/composer/installed.php',
            'narvi/storage/logs/',
        ], $names);
        $this->assertSame("1.0.0\n", $zip->getFromName('narvi/current'));
        $this->assertSame(File::get(base_path('release/skeleton/artisan')), $zip->getFromName('narvi/artisan'));
        $this->assertSame(File::get(base_path('public/index.php')), $zip->getFromName('narvi/releases/1.0.0/public/index.php'));

        // Every file that an update takes from the archive is in the manifest, with its hash.
        $manifest = json_decode((string) $zip->getFromName('narvi/releases/1.0.0/manifest.json'), true);
        $taken = array_filter($names, fn (string $name): bool => preg_match('~^narvi/(public|releases)/.*[^/]$~', $name) === 1 && ! str_ends_with($name, '1.0.0/manifest.json') || $name === 'narvi/public/build/1.0.0/manifest.json');
        $this->assertSame(array_values(array_map(fn (string $name): string => substr($name, 6), $taken)), array_keys(collect($manifest)->sortKeys()->all()));

        foreach ($manifest as $path => $hash) {
            $this->assertSame($hash, hash('sha256', (string) $zip->getFromName("narvi/$path")));
        }

        $this->assertDirectoryDoesNotExist("$this->folder/out/narvi");
    }

    public function test_a_release_holds_every_package_of_the_modules(): void
    {
        // It is built with "composer install --no-dev", and has no other package than these.
        $packages = array_column(json_decode((string) file_get_contents(base_path('composer.lock')), true)['packages'], 'name');

        foreach (File::directories(base_path('modules')) as $directory) {
            $this->assertContains('narvi/'.basename($directory), $packages);
        }
    }

    public function test_a_checkout_that_is_not_ready_is_not_packaged(): void
    {
        $this->checkout();

        File::put($this->path('vendor/composer/installed.php'), "<?php return ['root' => ['dev' => true]];");
        $this->fails(['release/package.php', "$this->folder/out"], 'packages for development');

        File::put($this->path('vendor/composer/installed.php'), "<?php return ['root' => ['dev' => false]];");
        symlink($this->path('app'), $this->path('vendor/linked'));
        $this->fails(['release/package.php', "$this->folder/out"], 'vendor/linked is a link');

        File::deleteDirectory($this->path('public/build'));
        File::cleanDirectory("$this->folder/out");
        $this->fails(['release/package.php', "$this->folder/out"], 'public/build/1.0.0/manifest.json is missing');
    }

    /**
     * What release/build.sh leaves, in small.
     */
    private function checkout(): void
    {
        $this->pretend('1.0.0');

        foreach (['public/favicon.ico', 'tests/OneTest.php', '.github/workflows/tests.yml', '.claude/skills/one', 'modules/one/tests/OneTest.php', 'phpunit.xml', 'storage/logs/.gitignore', 'bootstrap/cache/.gitignore'] as $file) {
            File::ensureDirectoryExists(dirname($this->path($file)));
            File::put($this->path($file), '');
        }

        File::put($this->path('.gitignore'), "/vendor\n/public/build\n/.gitignore\n.env\n");
        Process::path($this->project)->run('git init --quiet && git add --all')->throw();

        foreach (['vendor/autoload.php', 'vendor/narvi/one/tests/OneTest.php', 'vendor/composer/installed.php', 'public/build/1.0.0/manifest.json', 'public/build/1.0.0/fonts-manifest.json', 'public/build/manifest.json', '.env', 'untracked'] as $file) {
            File::ensureDirectoryExists(dirname($this->path($file)));
            File::put($this->path($file), '{}');
        }

        File::put($this->path('vendor/composer/installed.php'), "<?php return ['root' => ['dev' => false]];");
        File::makeDirectory("$this->folder/out");
    }

    /**
     * Give the copy a version and a throwaway key, and return the public half.
     */
    private function pretend(string $version): string
    {
        $line = $this->key('try');
        $this->succeeds(['release/pretend.php', $version, $line]);
        File::makeDirectory("$this->folder/archive");
        File::put("$this->folder/archive/narvi-$version.zip", 'archive');
        File::put("$this->folder/archive/unpacked", "1234\n");

        return explode("'", $line)[3];
    }

    private function version(string $version, string $notes): void
    {
        File::put($this->path('app/Narvi.php'), preg_replace("/VERSION = '[^']+'/", "VERSION = '$version'", File::get($this->path('app/Narvi.php'))));
        File::put($this->path('CHANGELOG.md'), "# Changelog\n\n## [$version] - 2027-01-20\n\n$notes");
        File::put("$this->folder/archive/narvi-$version.zip", 'archive');
    }

    private function key(string $name): string
    {
        return $this->succeeds(['release/keys.php', $name, "$this->folder/$name"])->output();
    }

    private function sign(string $previous, string ...$keys): void
    {
        $this->succeeds(['release/sign.php', "$this->folder/archive", $previous], ...($keys ?: ['try']));
    }

    /**
     * @param  list<string>  $script
     */
    private function succeeds(array $script, string ...$keys): ProcessResult
    {
        $result = $this->process($script, $keys);
        $this->assertSame(0, $result->exitCode(), $result->errorOutput().$result->output());

        return $result;
    }

    /**
     * @param  list<string>  $script
     */
    private function fails(array $script, string $message, string ...$keys): void
    {
        $result = $this->process($script, $keys);
        $this->assertSame(1, $result->exitCode(), $result->output());
        $this->assertStringContainsString($message, $result->errorOutput());
    }

    /**
     * @param  list<string>  $script
     * @param  array<string>  $keys
     */
    private function process(array $script, array $keys): ProcessResult
    {
        return Process::path($this->project)
            ->env(['NARVI_RELEASE_KEY' => implode('', array_map(fn (string $name): string => File::get("$this->folder/$name"), $keys))])
            ->run([PHP_BINARY, ...$script]);
    }

    private function path(string $file): string
    {
        File::ensureDirectoryExists(dirname("$this->project/$file"));

        return "$this->project/$file";
    }
}
