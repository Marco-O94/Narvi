<?php

/**
 * Checks that the archive in a folder is the one that the index beside it names and signs: php release/verify.php <folder>
 */

namespace Narvi\Release;

use App\Narvi;
use App\Updates\ReleaseKeys;
use RuntimeException;

require __DIR__.'/functions.php';

$folder = $_SERVER['argv'][1] ?? '';
$version = Narvi::VERSION;
$archive = "$folder/narvi-$version.zip";

if (! is_file($archive) || ! is_file("$folder/releases.json")) {
    fail("narvi-$version.zip or releases.json is not in \"$folder\".");
}

try {
    $release = json_decode((new ReleaseKeys)->open((string) file_get_contents("$folder/releases.json")), true, flags: JSON_THROW_ON_ERROR)['releases'][0];
} catch (RuntimeException $exception) {
    fail($exception->getMessage());
}

if ($release['version'] !== $version || $release['archive']['size'] !== filesize($archive) || $release['archive']['sha256'] !== hash_file('sha256', $archive)) {
    fail("narvi-$version.zip is not the archive that was signed.");
}

echo "narvi-$version.zip is the archive that was signed.\n";
