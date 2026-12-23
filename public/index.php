<?php

use App\Narvi;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Before Composer, so that the maintenance page also shows while vendor/ is being replaced.
require_once __DIR__.'/../app/Narvi.php';

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = Narvi::root().'/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
