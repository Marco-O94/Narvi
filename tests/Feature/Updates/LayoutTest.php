<?php

namespace Tests\Feature\Updates;

use App\Narvi;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * The launchers of release/skeleton/ and App\Narvi, in a site as an archive leaves it. release/try.php installs a real one.
 */
class LayoutTest extends TestCase
{
    private string $site;

    protected function setUp(): void
    {
        parent::setUp();

        $this->site = storage_path('framework/testing/layout-'.bin2hex(random_bytes(4)));

        File::copyDirectory(base_path('release/skeleton'), $this->site);

        foreach (['1.0.0', '1.1.0-rc.1'] as $version) {
            foreach (['app', 'public'] as $directory) {
                File::ensureDirectoryExists("$this->site/releases/$version/$directory");
            }

            File::put("$this->site/releases/$version/manifest.json", '{}');
            File::put("$this->site/releases/$version/app/Narvi.php", str_replace("'".Narvi::VERSION."'", "'$version'", File::get(app_path('Narvi.php'))));

            foreach (['artisan', 'public/index.php'] as $file) {
                File::put("$this->site/releases/$version/$file", '<?php require_once "'."$this->site/releases/$version".'/app/Narvi.php"; echo json_encode([App\Narvi::root(), App\Narvi::buildDirectory(), App\Narvi::label()]);');
            }
        }

        File::put("$this->site/current", "1.0.0\n");
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->site);

        parent::tearDown();
    }

    public function test_the_launchers_run_the_release_that_current_names(): void
    {
        $this->assertSame([$this->site, 'build/1.0.0', '1.0.0'], $this->launch('artisan'));
        $this->assertSame([$this->site, 'build/1.0.0', '1.0.0'], $this->launch('public/index.php'));

        File::put("$this->site/current", '1.1.0-rc.1');

        $this->assertSame([$this->site, 'build/1.1.0-rc.1', '1.1.0-rc.1'], $this->launch('artisan'));
        $this->assertSame([$this->site, 'build/1.1.0-rc.1', '1.1.0-rc.1'], $this->launch('public/index.php'));
    }

    public function test_the_launchers_run_nothing_else(): void
    {
        File::copyDirectory("$this->site/releases/1.0.0", "$this->site/other");

        foreach (['', '../other', '1.0.0/../../other', "1.0.0\n1.0.0", '2.0.0', '1.0', null] as $current) {
            $current === null ? File::delete("$this->site/current") : File::put("$this->site/current", $current);

            $command = Process::path($this->site)->run([PHP_BINARY, 'artisan']);
            $this->assertSame([1, ''], [$command->exitCode(), $command->output()]);
            $this->assertStringContainsString('does not name a release', $command->errorOutput());

            $page = Process::path($this->site)->run([PHP_BINARY, '-r', 'register_shutdown_function(fn () => print(http_response_code())); require "public/index.php";']);
            $this->assertSame('This site is not available now.503', $page->output());
        }
    }

    public function test_a_checkout_is_flat(): void
    {
        $this->assertFalse(Narvi::fromArchive());
        $this->assertSame(base_path(), Narvi::root());
        $this->assertSame('build', Narvi::buildDirectory());
        $this->assertStringEndsWith(', deployed with git', Narvi::label());
        $this->assertSame([base_path('storage'), base_path('public'), base_path()], [storage_path(), public_path(), app()->environmentPath()]);
    }

    /**
     * @return list<string>
     */
    private function launch(string $file): array
    {
        // From another folder, as cron and a web server do.
        return json_decode(Process::path(sys_get_temp_dir())->run([PHP_BINARY, "$this->site/$file"])->throw()->output(), true);
    }
}
