<?php

namespace Tests\Feature\Updates;

use App\Installation\Check;
use App\Updates\Index;
use App\Updates\Installation;
use App\Updates\Preflight;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PreflightTest extends TestCase
{
    use FakesASite, RefreshDatabase;

    public function test_an_ordinary_site_passes_every_check(): void
    {
        $this->publish();
        // Blocks without code, and what people put in public/, are no reason to ask.
        $this->write('releases/1.0.0/blocks/site/mine/block.json', '{}');
        $this->write('public/favicon.ico', 'my icon');

        $checks = $this->checks();

        $this->assertSame([], array_filter($checks, fn (Check $check): bool => $check->status !== 'ok'));
        $this->assertSame(['installation', 'release', 'requirements', 'permissions', 'app_key', 'storage', 'database', 'own_code', 'changes', 'database_copy', 'space'], array_keys($checks));
    }

    public function test_a_site_deployed_with_git_or_run_from_another_folder_is_refused(): void
    {
        $this->publish();

        $this->app->instance(Installation::class, new Installation(base_path(), '1.0.0', false));
        $this->assertStringContainsString('deployed with git', $this->checks()['installation']->message);

        $this->app->instance(Installation::class, new Installation($this->site, '1.0.0', true));
        $this->write('current', '1.0.5');
        $this->assertStringContainsString('the site runs "1.0.5"', $this->checks()['installation']->message);
    }

    public function test_a_container_is_refused_unless_the_site_asks_for_updates_in_so_many_words(): void
    {
        $this->publish();
        putenv('KUBERNETES_SERVICE_HOST=10.0.0.1');

        try {
            $this->assertSame('ok', $this->checks()['installation']->status);

            config(['narvi.updates' => null]);
            $this->assertStringContainsString('container', $this->checks()['installation']->message);
        } finally {
            putenv('KUBERNETES_SERVICE_HOST');
        }
    }

    /**
     * @param  array<string, mixed>  $about
     */
    #[DataProvider('requirements')]
    public function test_it_names_what_is_too_old(array $about, string $check, string $message): void
    {
        $this->publish(about: ['requires' => $about]);

        $this->assertSame('failed', $this->checks()[$check]->status);
        $this->assertStringContainsString($message, $this->checks()[$check]->message.$this->checks()[$check]->fix);
    }

    /**
     * @return list<array{array<string, mixed>, string, string}>
     */
    public static function requirements(): array
    {
        return [
            [['php' => '99.0.0'], 'requirements', 'PHP 99.0.0'],
            [['extensions' => ['imaginary']], 'requirements', 'the PHP extension imaginary'],
            [['postgres' => 99], 'requirements', 'PostgreSQL 99'],
            [['narvi' => '1.0.5'], 'release', 'Update to 1.0.5 first'],
        ];
    }

    public function test_it_names_the_release_to_install_first(): void
    {
        $needs = fn (string $version, string $oldest): array => array_replace_recursive($this->entry($version), ['requires' => ['narvi' => $oldest]]);
        $this->publishIndex([$needs('3.0.0', '2.0.0'), $needs('2.1.0', '1.0.0'), $needs('2.0.0', '1.0.0')]);
        app(Index::class)->fetch();

        $this->assertStringContainsString('--to=2.1.0', (string) $this->checks()['release']->fix);
    }

    #[DataProvider('ownCode')]
    public function test_a_site_with_code_of_its_own_is_refused(string $file): void
    {
        $this->publish();
        $this->write($file, 'mine');

        // With consent to the changes too: that code would be gone and the site with it.
        $this->assertSame('failed', $this->checks(true)['own_code']->status);
    }

    /**
     * @return list<array{string}>
     */
    public static function ownCode(): array
    {
        return [
            ['releases/1.0.0/composer.json'],
            ['public/build/1.0.0/manifest.json'],
            ['releases/1.0.0/blocks/site/mine/index.tsx'],
            ['releases/1.0.0/resources/js/pages/mine.tsx'],
        ];
    }

    public function test_a_site_with_server_side_rendering_is_refused(): void
    {
        $this->publish();
        config(['inertia.ssr.enabled' => true]);

        $this->assertStringContainsString('INERTIA_SSR_ENABLED', $this->checks()['own_code']->message);
    }

    public function test_the_owner_of_the_files_has_to_run_it(): void
    {
        $this->publish();

        // Root can write everything, and would leave files that the site cannot.
        File::makeDirectory("$this->site/storage/updates/runs", 0555);
        $this->assertStringContainsString("$this->site/storage/updates/runs", $this->checks()['permissions']->message);
        chmod("$this->site/storage/updates/runs", 0755);

        config(['testing.user' => posix_geteuid() + 1]);

        $this->assertStringContainsString('Another user owns', $this->checks()['permissions']->message);
    }

    public function test_the_database_is_copied_only_when_it_changes_and_a_person_decides_when_it_cannot_be(): void
    {
        config(['narvi.pg_dump' => '/nowhere/pg_dump']);
        $this->publish();
        $this->assertSame('ok', $this->checks()['database_copy']->status);

        $this->publish(about: ['migrations' => ['0001_01_01_000000_create_users_table']]);
        $this->assertSame('ok', $this->checks()['database_copy']->status);

        $this->publish(about: ['migrations' => ['2099_01_01_000000_new']]);
        $check = $this->checks()['database_copy'];
        $this->assertSame('failed', $check->status);
        $this->assertStringContainsString('were not found', $check->message);
        $this->assertStringContainsString('--without-database-copy', (string) $check->fix);
        $this->assertSame('ok', $this->checks(withoutCopy: true)['database_copy']->status);

        $this->publish(about: ['migrations' => ['2099_01_01_000000_new'], 'database' => 'one-way']);
        $this->assertStringContainsString('there is no way back', $this->checks()['database_copy']->message);

        $this->write('pg_dump', "#!/bin/sh\necho 'pg_dump (PostgreSQL) 9.6.1'\n");
        $this->write('pg_restore', '');
        chmod("$this->site/pg_dump", 0755);
        chmod("$this->site/pg_restore", 0755);
        config(['narvi.pg_dump' => "$this->site/pg_dump"]);
        $this->assertStringContainsString('older than the server', $this->checks()['database_copy']->message);
    }

    public function test_a_host_that_hides_its_space_is_not_refused(): void
    {
        $this->publish();
        config(['testing.free_bytes' => 1024]);
        $this->assertSame('failed', $this->checks()['space']->status);

        config(['testing.free_bytes' => false]);
        $this->assertStringContainsString('does not say', $this->checks()['space']->message);
    }

    /**
     * @return array<string, Check> by name
     */
    private function checks(bool|string $changes = false, bool $withoutCopy = false): array
    {
        return array_column(app(Preflight::class)->run(app(Index::class)->newerThan('1.0.0')[0], $changes, $withoutCopy), null, 'name');
    }
}
