<?php

// Functions of PHP that a test answers for. App\Installation\Checks and App\Updates\Preflight ask for the free space: a test fills
// the disk with config(['testing.free_bytes' => 0]).

namespace App\Installation;

function disk_free_space(string $directory): float|false
{
    return config('testing.free_bytes') ?? \disk_free_space($directory);
}

namespace App\Updates;

function disk_free_space(string $directory): float|false
{
    return \App\Installation\disk_free_space($directory);
}

/** A test is another user with config(['testing.user' => 1]). */
function posix_geteuid(): int
{
    return config('testing.user') ?? \posix_geteuid();
}
