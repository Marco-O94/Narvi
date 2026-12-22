<?php

// What App\Installation\Checks calls. A test fills the disk with config(['testing.free_bytes' => 0]).

namespace App\Installation;

function disk_free_space(string $directory): float|false
{
    return config('testing.free_bytes') ?? \disk_free_space($directory);
}
