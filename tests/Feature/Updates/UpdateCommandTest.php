<?php

namespace Tests\Feature\Updates;

use App\Updates\Installation;
use App\Updates\Updater;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class UpdateCommandTest extends TestCase
{
    use FakesASite, RefreshDatabase;

    public function test_the_check_tells_what_is_new_also_on_a_git_checkout(): void
    {
        $this->publishIndex([['security' => true, 'notes' => ['Security' => ['A <b>hole</b> is closed.']]] + $this->entry('1.1.0')]);
        $this->app->instance(Installation::class, new Installation(base_path(), '1.0.0', false));

        $this->artisan('narvi:update --check')
            ->expectsOutputToContain('Narvi 1.1.0, 2027-01-20. It fixes a security problem.')
            ->expectsOutputToContain('A <b>hole</b> is closed.')
            ->assertSuccessful();

        $report = $this->runJson('narvi:update --check --json', 0);
        $this->assertSame(['1.0.0', '1.1.0', true, null], [$report['installed'], $report['available'], $report['security'], $report['error']]);

        $this->assertStringContainsString('deployed with git', $this->runJson('narvi:update --json', 1)['message']);
        $this->assertStringContainsString('deployed with git', $this->runJson('narvi:update --json --accept-changes --without-database-copy', 1)['message']);
    }

    public function test_a_failed_check_says_why(): void
    {
        $this->publishIndex([]);
        $this->answers[self::SOURCE.'/latest/download/releases.json'] = Http::response('', 500);

        $this->assertStringContainsString('answered 500', $this->runJson('narvi:update --check --json', 1)['error']);
    }

    #[DataProvider('modes')]
    public function test_the_mode_decides_what_may_run(mixed $setting, string $archive, string $git): void
    {
        config(['narvi.updates' => $setting]);

        $this->assertSame([$archive, $git], [(new Installation('', '1.0.0', true))->mode(), (new Installation('', '1.0.0', false))->mode()]);
    }

    /**
     * @return list<array{mixed, string, string}>
     */
    public static function modes(): array
    {
        return [
            [null, 'on', 'notify'],
            ['on', 'on', 'notify'],
            ['notify', 'notify', 'notify'],
            ['off', 'off', 'off'],
            [false, 'off', 'off'],
            ['nottify', 'notify', 'notify'],
        ];
    }

    public function test_off_asks_nobody(): void
    {
        config(['narvi.updates' => 'off']);

        foreach (['--check', '', '--scheduled', '--dry-run'] as $option) {
            $this->artisan("narvi:update $option")->assertFailed();
        }

        $this->assertFalse($this->event('--check')->filtersPass($this->app));
        Http::assertNothingSent();
    }

    public function test_a_person_updates_after_a_question(): void
    {
        $this->publish();

        $this->artisan('narvi:update')
            ->expectsConfirmation('Update Narvi 1.0.0 to 1.1.0? The site shows a maintenance page, usually for less than a minute.', 'no')
            ->assertFailed();
        $this->assertSame("1.0.0\n", $this->read('current'));

        $this->artisan('narvi:update')
            ->expectsConfirmation('Update Narvi 1.0.0 to 1.1.0? The site shows a maintenance page, usually for less than a minute.', 'yes')
            ->expectsOutputToContain('Narvi 1.1.0 is installed.')
            ->assertSuccessful();
        $this->assertSame("1.1.0\n", $this->read('current'));
    }

    public function test_a_person_agrees_to_lose_changes_and_to_have_no_copy(): void
    {
        config(['narvi.pg_dump' => '/nowhere']);
        $this->publish(about: ['migrations' => ['2099_01_01_000000_new']]);
        $this->write('releases/1.0.0/app/Code.php', 'mine');

        $this->artisan('narvi:update')
            ->expectsConfirmation('The new version will not contain the changes to these files. Go on, and keep a copy of them?', 'yes')
            ->expectsConfirmation('Do you have a copy of the database of your own?', 'no')
            ->assertFailed();
        $this->assertSame("1.0.0\n", $this->read('current'));

        $this->artisan('narvi:update')
            ->expectsConfirmation('The new version will not contain the changes to these files. Go on, and keep a copy of them?', 'yes')
            ->expectsConfirmation('Do you have a copy of the database of your own?', 'yes')
            ->expectsConfirmation('Update Narvi 1.0.0 to 1.1.0? The site shows a maintenance page, usually for less than a minute.', 'yes')
            ->assertSuccessful();
    }

    public function test_with_json_it_never_asks_and_refuses_what_needs_an_answer(): void
    {
        $this->publish();
        $this->write('releases/1.0.0/app/Code.php', 'mine');

        $report = $this->runJson('narvi:update --json', 1);
        $this->assertStringContainsString('--accept-changes', $report['message']);
        $this->assertDirectoryDoesNotExist("$this->site/storage/updates/runs");

        $report = $this->runJson('narvi:update --json --accept-changes', 0);
        $this->assertSame(['done', '1.1.0'], [$report['result']['state'], $report['result']['to']]);
        $this->assertStringContainsString('newest release', $this->jsonOf('1.1.0'));
    }

    public function test_a_dry_run_changes_nothing(): void
    {
        $this->publish();
        $before = $this->snapshot();

        $this->artisan('narvi:update --dry-run')->expectsOutputToContain('Narvi 1.1.0, signed by the project.')->assertSuccessful();
        $this->write('releases/1.0.0/composer.json', 'mine');
        $this->assertFalse($this->runJson('narvi:update --dry-run --json', 1)['ok']);
        $this->write('releases/1.0.0/composer.json', '{}');

        $this->assertSame($before, $this->snapshot());
        $this->assertDirectoryDoesNotExist("$this->site/storage/updates/runs");
    }

    public function test_it_installs_only_a_version_of_the_index(): void
    {
        $this->publish();

        foreach (['1.0.0', '9.9.9', 'https://evil.example/narvi.zip'] as $version) {
            $this->assertStringContainsString('No official release', $this->runJson("narvi:update --json --to=$version", 1)['message']);
        }
    }

    public function test_an_index_that_somebody_changed_installs_nothing(): void
    {
        $this->publish();
        File::delete("$this->site/storage/updates/index.json");
        $this->answers[self::SOURCE.'/latest/download/releases.json'] = Http::response(str_replace('1.1.0', '1.1.1', $this->publishIndex([$this->entry('1.1.0')])));

        $this->assertStringContainsString('not signed', $this->runJson('narvi:update --json --accept-changes --without-database-copy', 1)['message']);
        $this->assertSame("1.0.0\n", $this->read('current'));
    }

    public function test_the_scheduler_installs_what_the_panel_asked_for(): void
    {
        $this->publish();
        $event = $this->event('--scheduled');
        $this->assertTrue($event->runsInMaintenanceMode() && $event->runInBackground);
        $this->assertFalse($event->filtersPass($this->app));
        $this->artisan('narvi:update --scheduled')->assertSuccessful();
        $this->assertSame("1.0.0\n", $this->read('current'));

        $progress = app(Updater::class)->request('1.1.0', null, false, 7);
        $this->assertTrue($event->filtersPass($this->app));
        $this->assertSame(7, $this->runJson('narvi:update --scheduled --json', 0)['result']['by']);
        $this->assertStringContainsString('"done"', $this->read("public/$progress"));
        $this->assertFalse($event->filtersPass($this->app));
    }

    public function test_the_scheduler_consents_to_nothing_that_was_not_shown(): void
    {
        $this->publish();
        $this->write('releases/1.0.0/app/Code.php', 'mine');
        app(Updater::class)->request('1.1.0', null, false, 7);

        $this->assertSame('refused', $this->runJson('narvi:update --scheduled --json', 1)['result']['state']);
        $this->assertSame("1.0.0\n", $this->read('current'));
    }

    public function test_with_notify_only_the_command_line_updates(): void
    {
        config(['narvi.updates' => 'notify']);
        $this->publish();
        app(Updater::class)->request('1.1.0', null, false, 7);

        $this->artisan('narvi:update --scheduled')->assertFailed();
        $this->assertSame("1.0.0\n", $this->read('current'));
        $this->runJson('narvi:update --json', 0);
        $this->assertSame("1.1.0\n", $this->read('current'));
    }

    public function test_each_site_asks_at_a_minute_of_its_own(): void
    {
        $this->assertMatchesRegularExpression('/^\d+ \d+ \* \* \*$/', $this->event('--check')->expression);
        $this->assertTrue($this->event('--check')->filtersPass($this->app));
    }

    private function event(string $option): Event
    {
        return array_find(app(Schedule::class)->events(), fn (Event $event): bool => str_contains((string) $event->command, "narvi:update $option"));
    }

    /**
     * @return array<string, mixed>
     */
    private function runJson(string $command, int $exitCode): array
    {
        // Not Artisan::output(), which has the output of the commands that this one calls.
        $output = new BufferedOutput;
        $code = Artisan::call($command, [], $output);
        $json = $output->fetch();
        $this->assertSame($exitCode, $code, $json);

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    private function jsonOf(string $version): string
    {
        $this->app->instance(Installation::class, new Installation($this->site, $version, true));

        return $this->runJson('narvi:update --json', 0)['message'];
    }
}
