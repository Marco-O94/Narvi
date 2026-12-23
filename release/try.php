<?php

/**
 * Installs an archive as a person would, on a machine with PHP and PostgreSQL only, and opens the site and the panel:
 *
 *     php release/try.php <narvi-x.y.z.zip> <empty folder>
 *
 * The variables DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD name an empty database. The site stays there after.
 */

namespace Narvi\Release;

use App\Updates\Manifest;

require __DIR__.'/functions.php';
require __DIR__.'/site.php';

[, $archive, $folder] = $_SERVER['argv'] + [1 => '', 2 => ''];

if (! is_file($archive) || ! is_dir($folder) || count(scandir($folder)) > 2) {
    fail('Usage: php release/try.php <narvi-x.y.z.zip> <empty folder>');
}

$site = new Site($archive, $folder);
$site->serve();
$site->signIn();
$site->request('/no-such-page', 404);
$site->visit();

// With everything cached the paths are fixed at that moment.
$site->artisan('optimize');
$site->visit();
$site->artisan('optimize:clear');

$site->artisan('down');
$site->request('/', 503);
$site->artisan('up');

$changes = Manifest::changes($site->root, $site->version());
$changes === [] || fail('The site changed its own files: '.json_encode($changes, JSON_UNESCAPED_SLASHES));

echo basename($archive), " installs and works.\n";
