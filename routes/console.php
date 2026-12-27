<?php

use App\Models\BlockReview;
use App\Models\Page;
use App\Models\User;
use App\Updates\Installation;
use App\Updates\Updater;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Narvi\Core\Blocks\BlockRegistry;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// An expired token is refused either way: this only removes it from the lists, a day later.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

Schedule::command('model:prune', ['--model' => [Page::class], '--chunk' => 100])->daily();

// The built file of a block with code whose directory somebody deleted by hand. Any other change takes it away at once.
Schedule::call(fn () => BlockReview::withdraw(app(BlockRegistry::class)))->name('blocks:withdraw')->daily();

// At a minute of its own for each site, or all of them would ask the official source at once.
$minute = crc32((string) config('app.key')) % 1440;
Schedule::command('narvi:update --check')
    ->dailyAt(sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60))
    ->when(fn (Installation $site): bool => $site->mode() !== 'off');

// Installs what the panel asked for, and recovers an update whose process died. It holds a lock of its own, which the system
// frees with the process: withoutOverlapping() would keep a dead update from being recovered for a day.
Schedule::command('narvi:update --scheduled')
    ->everyMinute()
    ->evenInMaintenanceMode()
    ->when(fn (Updater $updater): bool => $updater->hasWork())
    ->runInBackground();

// At night in UTC, the only time zone of Narvi. Not while somebody has put the site in maintenance mode.
Schedule::command('narvi:update --automatic')
    ->dailyAt(sprintf('03:%02d', $minute % 60))
    ->when(fn (Installation $site): bool => $site->mode() === 'on')
    ->runInBackground();

Artisan::command('narvi:admin {email : Email address of an existing user} {--mark-verified : Vouch for the email address yourself}', function (string $email) {
    $user = User::query()->where('email', $email)->first();

    if ($user === null) {
        $this->error("No user has the email address [$email].");

        return 1;
    }

    // An unverified account may belong to whoever typed the address first, not to its owner.
    if (! $user->hasVerifiedEmail() && ! $this->option('mark-verified')) {
        $this->error("[$email] has not verified their email address. Pass --mark-verified if you know the account is theirs.");

        return 1;
    }

    $this->table(['Id', 'Name', 'Email', 'Registered'], [[$user->id, $user->name, $user->email, $user->created_at]]);

    if (! $this->confirm('Make this user an administrator?', true)) {
        return 1;
    }

    $user->makeAdministrator();

    $this->info("[$email] is now an administrator.");

    return 0;
})->purpose('Make an existing user an administrator');
