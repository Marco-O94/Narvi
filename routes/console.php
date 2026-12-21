<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('narvi:admin {email : Email address of an existing user}', function (string $email) {
    $user = User::query()->where('email', $email)->first();

    if ($user === null) {
        $this->error("No user has the email address [$email].");

        return 1;
    }

    // Not mass assignable on purpose: no request may ever set it.
    $user->forceFill(['is_admin' => true])->save();
    $this->info("[$email] is now an administrator.");

    return 0;
})->purpose('Make an existing user an administrator');
