<?php

/*
 * One of the processes that Tests\AtOnce starts, with the application of its own and the database of the test.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';

[, $file, $class, $prepare, $arguments, $time, $database, $go] = $argv;

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Never another one, such as that of a site.
if (DB::connection()->getDatabaseName() !== $database || ! $app->environment('testing')) {
    fwrite(STDERR, 'This is not the database of the test.');
    exit(1);
}

Date::setTestNow($time);
require_once $file;
$run = $class::$prepare($app, ...json_decode($arguments, true));
DB::select('select 1');
echo "ready\n";

for ($i = 0; ! is_file($go); $i++) {
    $i < 60_000 || exit(1);
    usleep(1000);
    clearstatcache();
}

echo json_encode($run(), JSON_THROW_ON_ERROR);
