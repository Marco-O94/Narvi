<?php

namespace Tests\Feature;

use App\Installation\Checks;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Site;
use App\Updates\Health;
use App\Updates\Installation;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Inertia\Ssr\BundleDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class InstallTest extends TestCase
{
    use RefreshDatabase;

    private const array ADMINISTRATOR = ['--email' => ' Ada@Example.com', '--name' => 'Ada', '--password' => 'correct horse'];

    private string $site;

    /** What the last command printed. */
    private string $output;

    /**
     * Give the site its own .env, storage and public directories: the commands write to all three.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->site = storage_path('framework/testing/site-'.bin2hex(random_bytes(4)));

        foreach (['app/public', 'framework/cache', 'framework/sessions', 'framework/views', 'logs'] as $directory) {
            File::ensureDirectoryExists("$this->site/storage/$directory");
        }

        File::ensureDirectoryExists("$this->site/public/build");
        File::put("$this->site/public/build/manifest.json", '{}');
        File::put("$this->site/.env", "APP_KEY=\n");

        $this->app->useEnvironmentPath($this->site);
        $this->app->useStoragePath("$this->site/storage");
        $this->app->usePublicPath("$this->site/public");
        config([
            'filesystems.disks.public.root' => "$this->site/storage/app/public",
            'filesystems.links' => ["$this->site/public/storage" => "$this->site/storage/app/public"],
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->site);

        parent::tearDown();
    }

    public function test_it_takes_a_fresh_checkout_to_a_working_site_and_a_second_run_changes_nothing(): void
    {
        // The tables of the other tests live in the "public" schema: this one starts empty.
        $default = config('database.default');
        config(['database.connections.fresh' => [...config("database.connections.$default"), 'search_path' => 'narvi_fresh'], 'database.default' => 'fresh']);
        DB::statement('drop schema if exists narvi_fresh cascade');
        DB::statement('create schema narvi_fresh');

        try {
            $this->withoutKey();

            $report = $this->report('narvi:install', [...self::ADMINISTRATOR, '--site-name' => 'My site', '--close-registration' => true, '--starter' => true]);

            // What this PHP accepts is not of the site.
            $uploads = Checks::uploads(UploadedFile::getMaxFilesize())->status;
            $this->assertSame([
                'php' => 'ok', 'app_key' => 'ok', 'storage' => 'ok', 'database' => 'ok', 'migrations' => 'ok', 'storage_link' => 'ok',
                'assets' => 'ok', 'fonts' => 'warning', 'images' => 'ok', 'uploads' => $uploads, 'media_files' => 'ok', 'rendering' => 'warning', 'administrator' => 'ok', 'site_name' => 'ok', 'registration' => 'ok', 'updates' => 'skipped', 'starter' => 'ok',
            ], $report);
            $this->assertMatchesRegularExpression('/^APP_KEY=base64:.{44}$/m', $environment = File::get("$this->site/.env"));
            $this->assertSame(realpath("$this->site/storage/app/public"), realpath("$this->site/public/storage"));
            $this->assertSame('My site', Site::current()->name);
            $this->assertFalse(Setting::registrationIsOpen());
            $this->assertSame(['Home', null], [Page::firstWhere('path', '/')?->title, Page::firstWhere('path', '/')?->published_at]);

            $user = User::query()->sole();
            $this->assertSame(['ada@example.com', 'Ada', true, true, true], [
                $user->email, $user->name, $user->is_admin, $user->isApproved(), $user->hasVerifiedEmail(),
            ]);
            $this->assertTrue(Hash::check('correct horse', $user->password));

            $state = fn (): array => [User::all()->toArray(), Page::all()->toArray(), Setting::all()->toArray(), DB::table('migrations')->get()->all()];
            $before = $state();

            $second = $this->report('narvi:install', ['--email' => 'other@example.com', '--name' => 'Other', '--password' => 'another password', '--starter' => true]);

            $this->assertSame('skipped', $second['starter']);

            $this->assertEquals($before, $state());
            $this->assertSame($environment, File::get("$this->site/.env"));
            $this->report('narvi:doctor');
        } finally {
            DB::statement('drop schema narvi_fresh cascade');
            DB::purge('fresh');
            config(['database.default' => $default]);
        }
    }

    public function test_a_person_is_asked_for_the_administrator(): void
    {
        $this->artisan('narvi:install')
            ->expectsQuestion('Email address of the administrator', 'ada@example.com')
            ->expectsQuestion('Name of the administrator', 'Ada')
            ->expectsQuestion('Password', 'correct horse')
            ->expectsQuestion('Password again', 'correct horse')
            ->expectsConfirmation('Create a starter site: a header, a footer and three draft pages?', 'yes')
            ->doesntExpectOutputToContain('correct horse')
            ->assertSuccessful();

        $this->assertTrue(User::query()->sole()->is_admin);

        $this->assertSame(3, Page::query()->count());

        // Now there is an administrator, and there are pages: nothing is asked.
        $this->artisan('narvi:install')->assertSuccessful();
    }

    public function test_a_person_chooses_the_automatic_updates_once_on_a_site_from_an_archive(): void
    {
        $this->fromArchive();
        $question = 'Which new releases should the site install by itself, at night?';
        User::factory()->admin()->create();
        Page::factory()->create();

        $this->artisan('narvi:install')
            ->expectsChoice($question, 'fixes', ['all' => 'Every release, except one with a new first number', 'fixes' => 'Only the fixes of the version it has', 'off' => 'None: an administrator installs them'])
            ->assertSuccessful();
        $this->assertSame('fixes', Setting::automaticUpdates());

        // It has an answer now.
        $this->artisan('narvi:install')->assertSuccessful();
    }

    #[DataProvider('updateOptions')]
    public function test_the_option_for_updates_is_checked_and_counts_only_where_the_site_can_update_itself(string $option, bool $archive, ?string $mode, string $status, string $level): void
    {
        if ($archive) {
            $this->fromArchive();
        }

        config(['narvi.updates' => $mode]);
        User::factory()->admin()->create();

        $this->assertSame($status, $this->report('narvi:install', ['--updates' => $option], $status === 'failed' ? 1 : 0)['updates']);
        $this->assertSame($level, Setting::automaticUpdates());
    }

    /**
     * @return array<string, array{string, bool, string|null, string, string}>
     */
    public static function updateOptions(): array
    {
        return [
            'all' => ['all', true, null, 'ok', 'all'],
            'off' => ['off', true, 'on', 'ok', 'off'],
            'a word that is not a level' => ['always', true, null, 'failed', 'off'],
            'only notified' => ['all', true, 'notify', 'skipped', 'off'],
            'git' => ['all', false, null, 'skipped', 'off'],
        ];
    }

    public function test_without_a_terminal_nothing_is_installed_by_itself(): void
    {
        $this->fromArchive();
        User::factory()->admin()->create();

        $this->assertSame('skipped', $this->report('narvi:install')['updates']);
        $this->assertSame('off', Setting::automaticUpdates());
    }

    private function fromArchive(): void
    {
        $this->app->instance(Installation::class, new Installation($this->site, '0.1.0', true));
    }

    public function test_an_agent_is_never_asked(): void
    {
        foreach ([['--json' => true], ['--no-interaction' => true]] as $options) {
            $this->artisan('narvi:install', $options)
                ->expectsOutputToContain('--email, --name and --password')
                ->assertExitCode(1);
        }

        $this->assertSame([0, 0], [User::query()->count(), Page::query()->count()]);
    }

    public function test_the_password_comes_from_the_standard_input(): void
    {
        $this->assertSame(1, $this->installWithInput("\n"));
        $this->assertStringContainsString('The password field is required.', $this->output);
        $this->assertSame(0, User::query()->count());

        // As in a file saved as UTF-16.
        $this->assertSame(1, $this->installWithInput("c\0o\0r\0r\0e\0c\0t\0"));
        $this->assertStringContainsString('The password field format is invalid.', $this->output);
        $this->assertSame(0, User::query()->count());

        $this->assertSame(0, $this->installWithInput(" correct horse \r\n"));
        $this->assertStringNotContainsString('correct horse', $this->output);
        $this->assertTrue(Hash::check(' correct horse ', User::query()->sole()->password));
    }

    private function installWithInput(string $text): int
    {
        $stream = fopen('php://memory', 'w+') ?: throw new RuntimeException('No memory.');
        fwrite($stream, $text);
        rewind($stream);
        $input = new ArrayInput(['command' => 'narvi:install', '--email' => 'ada@example.com', '--name' => 'Ada', '--password-stdin' => true]);
        $input->setStream($stream);
        $code = $this->app->make(Kernel::class)->handle($input, $output = new BufferedOutput);
        $this->output = $output->fetch();

        return $code;
    }

    public function test_administrator_options_that_are_not_valid_create_nothing(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);

        $report = $this->report('narvi:install', self::ADMINISTRATOR, exitCode: 1);
        $this->assertSame('failed', $report['administrator']);
        $this->assertStringContainsString('The email has already been taken.', $this->output);

        $this->report('narvi:install', ['--email' => 'grace@example.com', '--password' => 'correct horse'], exitCode: 1);
        $this->assertStringContainsString('The name field is required.', $this->output);

        $this->assertSame(1, User::query()->count());
    }

    public function test_a_failed_check_is_reported_with_its_fix_and_exit_code_1(): void
    {
        $this->app->useStoragePath('/nonexistent');
        File::delete("$this->site/public/build/manifest.json");

        foreach (['narvi:install' => self::ADMINISTRATOR, 'narvi:doctor' => []] as $command => $options) {
            $report = $this->report($command, $options, exitCode: 1);

            $this->assertSame(['failed', 'failed', 'ok'], [$report['storage'], $report['assets'], $report['administrator']]);
        }

        $storage = json_decode($this->output, true)['checks'][2];
        $this->assertStringContainsString('/nonexistent/logs', $storage['message']);
        $this->assertNotEmpty($storage['fix']);
        $this->artisan('narvi:doctor')->expectsOutputToContain('Fix: Run "npm ci"')->assertExitCode(1);
    }

    public function test_a_php_that_refuses_what_narvi_accepts_is_a_warning(): void
    {
        $this->assertSame('ok', Checks::uploads(10 * 1024 ** 2)->status);

        $small = Checks::uploads(2 * 1024 ** 2);
        $this->assertSame('warning', $small->status);
        $this->assertStringContainsString('refuses images over 2 MB', $small->message);
        $this->assertStringContainsString('Set upload_max_filesize to 10M and post_max_size to 12M', (string) $small->fix);
    }

    public function test_rendering_that_is_off_is_a_warning_and_one_that_does_not_answer_a_failure(): void
    {
        $this->report('narvi:install', self::ADMINISTRATOR);
        config(['inertia.ssr' => ['enabled' => false, 'url' => 'http://127.0.0.1:13714', 'bundle' => "$this->site/public/build/manifest.json"]]);
        $isHealthy = false;
        Http::preventStrayRequests();
        Http::fake(['127.0.0.1:13714/health' => function () use (&$isHealthy) {
            return Http::response('', $isHealthy ? 200 : 500);
        }]);

        // The site works, so the command does not fail, and an update has no new problem to stop for.
        $this->assertSame('warning', $this->report('narvi:doctor')['rendering']);
        $this->artisan('narvi:doctor')->expectsOutputToContain('Fix: For a public site turn it on')->assertSuccessful();
        $this->assertArrayNotHasKey('check rendering', $this->app->make(Health::class)->problems());
        Http::assertNothingSent();

        config(['inertia.ssr.enabled' => true]);
        $this->assertSame('failed', $this->report('narvi:doctor', exitCode: 1)['rendering']);
        $this->assertArrayHasKey('check rendering', $this->app->make(Health::class)->problems());

        $isHealthy = true;
        $this->assertSame('ok', $this->report('narvi:doctor')['rendering']);

        // The process answers, but Inertia sends it nothing without the bundle.
        $this->mock(BundleDetector::class)->shouldReceive('detect')->andReturnNull();
        $this->assertSame('failed', $this->report('narvi:doctor', exitCode: 1)['rendering']);
    }

    public function test_a_full_disk_is_reported(): void
    {
        config(['testing.free_bytes' => 4096]);
        $this->assertSame('failed', $this->report('narvi:doctor', exitCode: 1)['storage']);
        $this->assertStringContainsString("The disk is full: $this->site/storage/app", json_decode($this->output, true)['checks'][2]['message']);

        // A host that does not say how much is left.
        config(['testing.free_bytes' => false]);
        $this->assertSame('ok', $this->report('narvi:doctor', exitCode: 1)['storage']);
    }

    public function test_what_another_user_made_in_the_storage_directories_is_reported(): void
    {
        if (posix_geteuid() === 0) {
            $this->markTestSkipped('Root can write everywhere.');
        }

        $storage = "$this->site/storage";
        File::ensureDirectoryExists("$storage/app/public/media");
        File::ensureDirectoryExists("$storage/app/blocks/site");
        File::put("$storage/logs/laravel.log", '');
        $paths = ["$storage/app/public/media", "$storage/app/blocks/site", "$storage/logs/laravel.log"];

        try {
            array_map(fn (string $path): bool => chmod($path, 0500), $paths);
            $this->assertSame('failed', $this->report('narvi:doctor', exitCode: 1)['storage']);
        } finally {
            array_map(fn (string $path): bool => chmod($path, 0700), $paths);
        }

        $message = json_decode($this->output, true)['checks'][2]['message'];

        foreach ($paths as $path) {
            $this->assertStringContainsString($path, $message);
        }

        $this->assertSame('ok', $this->report('narvi:doctor', exitCode: 1)['storage']);
    }

    public function test_what_needs_the_database_is_skipped_without_it(): void
    {
        $default = config('database.default');

        try {
            config(['database.connections.unreachable' => [...config("database.connections.$default"), 'port' => 1, 'password' => 'database-secret'], 'database.default' => 'unreachable']);
            $report = $this->report('narvi:install', [...self::ADMINISTRATOR, '--site-name' => 'My site'], exitCode: 1);

            $this->assertSame(
                ['failed', 'skipped', 'skipped', 'skipped'],
                [$report['database'], $report['migrations'], $report['administrator'], $report['site_name']],
            );
            $this->assertStringNotContainsString('database-secret', $this->output);

            config(['database.default' => 'sqlite', 'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:']]);
            $this->assertSame('failed', $this->report('narvi:doctor', exitCode: 1)['database']);
        } finally {
            config(['database.default' => $default]);
        }
    }

    public function test_a_key_that_is_not_valid_is_not_replaced(): void
    {
        File::put("$this->site/.env", "APP_KEY=short\n");
        $this->withoutKey('short');

        $this->assertSame('failed', $this->report('narvi:install', self::ADMINISTRATOR, exitCode: 1)['app_key']);
        $this->assertSame("APP_KEY=short\n", File::get("$this->site/.env"));
    }

    public function test_the_doctor_changes_nothing(): void
    {
        $this->withoutKey();
        DB::table('migrations')->orderByDesc('id')->limit(1)->delete();
        $migrations = DB::table('migrations')->count();

        $report = $this->report('narvi:doctor', exitCode: 1);

        $this->assertSame(
            ['failed', 'failed', 'failed', 'skipped'],
            [$report['app_key'], $report['migrations'], $report['storage_link'], $report['administrator']],
        );
        $this->assertSame("APP_KEY=\n", File::get("$this->site/.env"));
        $this->assertFileDoesNotExist("$this->site/public/storage");
        $this->assertSame($migrations, DB::table('migrations')->count());
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertSame(0, User::query()->count());
    }

    public function test_the_doctor_does_not_create_the_directory_it_reports_as_missing(): void
    {
        File::deleteDirectory("$this->site/storage/app");
        File::ensureDirectoryExists("$this->site/public/storage");

        $report = $this->report('narvi:doctor', exitCode: 1);

        $this->assertSame(['failed', 'failed'], [$report['storage'], $report['storage_link']]);
        $this->assertDirectoryDoesNotExist("$this->site/storage/app");
    }

    private function withoutKey(string $key = ''): void
    {
        config(['app.key' => $key]);
        $this->app->forgetInstance('encrypter');
    }

    /**
     * Run a command as an agent does, and check what every run must respect.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, string> the status of each check, by name
     */
    private function report(string $command, array $options = [], int $exitCode = 0): array
    {
        $this->assertSame($exitCode, Artisan::call($command, [...$options, '--json' => true]), $this->output = Artisan::output());

        if (isset($options['--password'])) {
            $this->assertStringNotContainsString($options['--password'], $this->output);
        }

        $report = json_decode($this->output, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($exitCode === 0, $report['ok']);

        return array_column($report['checks'], 'status', 'name');
    }
}
