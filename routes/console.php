<?php

use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// An expired token is refused either way: this only removes it from the lists, a day later.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

Schedule::command('model:prune', ['--model' => [Page::class], '--chunk' => 100])->daily();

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
