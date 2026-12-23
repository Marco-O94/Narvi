<?php

namespace Tests\Feature\Updates;

use App\Models\Setting;
use App\Models\User;
use App\Notifications\UpdateFinished;
use App\Updates\Installation;
use App\Updates\Updater;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AutomaticTest extends TestCase
{
    use FakesASite, RefreshDatabase;

    private User $administrator;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->administrator = User::factory()->admin()->create();
        // Neither gets a mail.
        User::factory()->create();
        User::factory()->admin()->unverified()->create();
    }

    public function test_it_installs_at_night_what_the_setting_allows_and_writes_to_the_administrators(): void
    {
        $this->publish('1.0.1');
        $this->atNight('off');
        $this->assertSame("1.0.0\n", $this->read('current'));
        Notification::assertNothingSent();

        $this->atNight('fixes');
        $this->assertSame("1.0.1\n", $this->read('current'));

        $mail = $this->mail();
        $this->assertStringEndsWith(': Narvi 1.0.1 is installed', (string) $mail->subject);
        $this->assertContains('Added: News of 1.0.1.', $mail->introLines);
        $this->assertSame(route('admin.updates.index'), $mail->actionUrl);
        Notification::assertCount(1);
    }

    #[DataProvider('levels')]
    public function test_a_level_never_goes_further_than_it_says(string $level, string $version): void
    {
        $this->publish($version);

        $this->atNight($level);

        $this->assertSame("1.0.0\n", $this->read('current'));
        Notification::assertNothingSent();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function levels(): array
    {
        return ['features' => ['fixes', '1.1.0'], 'a new first number' => ['all', '2.0.0'], 'a setting that is not known' => ['everything', '1.0.1']];
    }

    public function test_it_runs_between_three_and_four_and_not_while_the_site_is_down_or_may_not_update(): void
    {
        $event = array_find(app(Schedule::class)->events(), fn (Event $event): bool => str_contains((string) $event->command, 'narvi:update --automatic'));

        $this->assertMatchesRegularExpression('/^\d+ 3 \* \* \*$/', $event->expression);
        $this->assertFalse($event->runsInMaintenanceMode());
        $this->assertTrue($event->filtersPass($this->app));

        config(['narvi.updates' => 'notify']);
        $this->assertFalse($event->filtersPass($this->app));
        $this->publish('1.0.1');
        $this->atNight('all');
        $this->assertSame("1.0.0\n", $this->read('current'));
    }

    public function test_it_agrees_to_nothing_and_says_so_once(): void
    {
        $this->publish('1.0.1');
        $this->write('releases/1.0.0/app/Code.php', 'mine');

        foreach ([1, 2] as $night) {
            $this->atNight('all', 1);
        }

        $this->assertSame("1.0.0\n", $this->read('current'));
        // Nor does it fill the history with a line for each night.
        $this->assertDirectoryDoesNotExist("$this->site/storage/updates/runs");
        Notification::assertCount(1);
        $mail = $this->mail();
        $this->assertStringContainsString('was not installed', (string) $mail->subject);
        $this->assertStringContainsString('releases/1.0.0/app/Code.php (changed)', implode("\n", $mail->introLines));

        // Another version is another matter.
        $this->publish('1.0.2');
        $this->atNight('all', 1);
        Notification::assertCount(2);
    }

    public function test_without_pg_dump_a_release_that_changes_the_database_waits(): void
    {
        config(['narvi.pg_dump' => '/nowhere']);
        $this->publish('1.0.1', about: ['migrations' => ['2099_01_01_000000_new']]);

        $this->atNight('all', 1);

        $this->assertSame("1.0.0\n", $this->read('current'));
        $this->assertStringContainsString('pg_dump', implode("\n", $this->mail()->introLines));
    }

    public function test_it_takes_the_highest_release_that_the_server_can_run(): void
    {
        $this->publish('1.0.1');
        $archive = json_decode(json_decode($this->read('storage/updates/index.json'), true)['payload'], true)['releases'][0]['archive'];
        $this->publishIndex([
            ['requires' => ['php' => '99.0.0'] + $this->entry('1.0.2')['requires']] + $this->entry('1.0.2'),
            ['archive' => $archive] + $this->entry('1.0.1'),
        ]);

        $this->atNight('all');

        $this->assertSame("1.0.1\n", $this->read('current'));
    }

    public function test_a_release_that_failed_is_not_tried_again_and_a_newer_one_is(): void
    {
        $this->publish('1.0.1', self::REFUSES);
        $this->atNight('all', 1);
        $this->assertStringContainsString('failed', (string) $this->mail()->subject);
        $this->assertStringContainsString('The page / is not valid.', implode("\n", $this->mail()->introLines));
        $this->assertStringContainsString('will not try this version again by itself', implode("\n", $this->mail()->introLines));

        $this->atNight('all');
        $this->assertCount(1, File::directories("$this->site/storage/updates/runs"));
        Notification::assertCount(1);

        // A person can.
        $this->assertSame('failed', $this->updater()->run('1.0.1')['state']);

        $this->publish('1.0.2');
        $this->atNight('all');
        $this->assertSame("1.0.2\n", $this->read('current'));
    }

    public function test_a_release_that_a_person_went_back_from_is_not_installed_again_and_a_newer_one_is(): void
    {
        $this->publish('1.0.1');
        $this->atNight('all');
        $this->write('current', "1.0.0\n");

        $this->atNight('all');
        $this->assertSame("1.0.0\n", $this->read('current'));

        $this->publish('1.0.2');
        $this->atNight('all');
        $this->assertSame("1.0.2\n", $this->read('current'));
    }

    public function test_an_older_release_does_not_take_the_place_of_one_that_failed(): void
    {
        $this->publish('1.0.1');
        $this->write('storage/updates/failed.json', '["1.0.2"]');
        $this->publishIndex([$this->entry('1.0.2'), $this->entry('1.0.1')]);

        $this->atNight('all');

        $this->assertDirectoryDoesNotExist("$this->site/storage/updates/runs");
    }

    public function test_a_download_that_fails_is_tried_again_and_told_once(): void
    {
        $this->publish('1.0.1');
        $good = $this->answers[self::SOURCE.'/download/v1.0.1/narvi-1.0.1.zip'];
        $this->answers[self::SOURCE.'/download/v1.0.1/narvi-1.0.1.zip'] = Http::response('', 500);

        $this->atNight('all', 1);
        $this->atNight('all', 1);
        Notification::assertCount(1);
        $this->assertStringContainsString('tries this version again the next night', implode("\n", $this->mail()->introLines));

        $this->answers[self::SOURCE.'/download/v1.0.1/narvi-1.0.1.zip'] = $good;
        $this->atNight('all');
        $this->assertSame("1.0.1\n", $this->read('current'));
        Notification::assertCount(2);
    }

    public function test_an_update_that_was_interrupted_is_left_to_the_other_job(): void
    {
        $this->publish('1.0.1');
        $this->write('releases/.update/journal.json', '{"stuck": true}');

        $this->atNight('all');

        $this->assertSame('{"stuck": true}', $this->read('releases/.update/journal.json'));
    }

    public function test_the_administrators_hear_once_of_a_security_release_that_stays_out(): void
    {
        $this->publishIndex([['security' => true, 'notes' => ['Security' => ['A hole is closed.']]] + $this->entry('1.1.0'), $this->entry('1.0.1')]);

        // It would come by itself.
        Setting::write(Setting::AUTOMATIC_UPDATES, 'all');
        $this->assertSame(0, Artisan::call('narvi:update --check'));
        Notification::assertNothingSent();

        Setting::write(Setting::AUTOMATIC_UPDATES, 'fixes');
        Artisan::call('narvi:update --check');
        Artisan::call('narvi:update --check');

        Notification::assertCount(1);
        $this->assertStringEndsWith('Narvi 1.1.0 fixes a security problem', (string) $this->mail()->subject);
        $this->assertContains('Security: A hole is closed.', $this->mail()->introLines);
    }

    public function test_a_git_checkout_hears_of_a_security_release_too(): void
    {
        $this->publishIndex([['security' => true] + $this->entry('1.0.1')]);
        $this->app->instance(Installation::class, new Installation(base_path(), '1.0.0', false));
        Setting::write(Setting::AUTOMATIC_UPDATES, 'all');

        Artisan::call('narvi:update --check');

        Notification::assertCount(1);
    }

    public function test_the_mail_follows_what_the_scheduler_did_and_not_what_a_terminal_did(): void
    {
        $this->publish('1.0.1', self::REFUSES);
        $this->assertSame(1, Artisan::call('narvi:update --json'));
        Notification::assertNothingSent();

        app(Updater::class)->request('1.0.1', null, false, $this->administrator->id);
        $this->assertSame(1, Artisan::call('narvi:update --scheduled'));
        Notification::assertCount(1);
    }

    public function test_a_consent_to_have_no_copy_does_not_stop_a_copy_that_can_be_made(): void
    {
        $this->publish('1.0.1', about: ['migrations' => ['2099_01_01_000000_new']]);
        $update = function (string $expected): void {
            app(Updater::class)->request('1.0.1', null, true, $this->administrator->id);
            $this->assertSame(0, Artisan::call('narvi:update --scheduled'), Artisan::output());
            $this->assertStringContainsString($expected, File::get((string) array_last(File::glob("$this->site/storage/updates/runs/*/log.txt"))));
            $this->write('current', "1.0.0\n");
        };

        config(['narvi.pg_dump' => '/nowhere']);
        $update('The database is not copied.');

        $this->fakePostgres(restore: 'echo TABLE DATA');
        $update('The copy of the database is');
    }

    public function test_a_mail_that_cannot_be_sent_changes_nothing(): void
    {
        Notification::swap(app(ChannelManager::class));
        Mail::shouldReceive('mailer')->andThrow(new RuntimeException('No mail server.'));
        $this->publish('1.0.1');

        $this->atNight('all');

        $this->assertSame("1.0.1\n", $this->read('current'));
        $this->assertFalse(app()->isDownForMaintenance());
    }

    public function test_every_mail_can_be_written(): void
    {
        foreach (['done', 'failed', 'broken', 'refused', 'available'] as $state) {
            $html = (string) (new UpdateFinished($state, '1.0.0', '1.0.1', ['Because <b>.'], [$this->entry('1.0.1')]))->toMail($this->administrator)->render();

            $this->assertStringContainsString('Narvi 1.0.1', $html);
            $this->assertStringContainsString('News of 1.0.1.', $html);
            $this->assertStringNotContainsString('<b>.', $html);
        }
    }

    private function atNight(string $level, int $exitCode = 0): void
    {
        Setting::write(Setting::AUTOMATIC_UPDATES, $level);
        $this->app->instance(Installation::class, new Installation($this->site, trim($this->read('current')), true));

        $this->assertSame($exitCode, Artisan::call('narvi:update --automatic'), Artisan::output());
    }

    /**
     * The last mail that the administrator got.
     */
    private function mail(): MailMessage
    {
        return Notification::sent($this->administrator, UpdateFinished::class)->last()->toMail($this->administrator);
    }
}
