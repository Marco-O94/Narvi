<?php

/**
 * Makes the archive of this version, from a checkout with its packages and its assets: php release/package.php <empty folder>
 *
 * release/build.sh prepares the checkout and calls it. The folder gets narvi-<version>.zip and "unpacked", the size of its content.
 */

namespace Narvi\Release;

use App\Narvi;
use App\Updates\Manifest;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

require __DIR__.'/functions.php';

/** Tracked by git, and of no use to a site. */
const LEFT_OUT = '~\A(tests|\.github|\.ai|\.claude|release|storage|public|bootstrap/cache)/|\Amodules/[^/]+/tests/|\Avendor/narvi/[^/]+/tests/|\A(phpunit\.xml|phpstan\.neon|compose\.yaml)\z~';

$folder = realpath($_SERVER['argv'][1] ?? '-');

if ($folder === false || ! is_dir($folder) || count(scandir($folder)) > 2) {
    fail('Usage: php release/package.php <empty folder>');
}

chdir(ROOT);

$version = Narvi::VERSION;

// Another folder inside public/build would be the assets of another version, or those of a flat site.
foreach (['manifest.json', 'fonts-manifest.json'] as $manifest) {
    is_file("public/build/$version/$manifest") || fail("public/build/$version/$manifest is missing: build with NARVI_BUILD_DIRECTORY=build/$version.");
}

if ((require ROOT.'/vendor/composer/installed.php')['root']['dev'] !== false) {
    fail('vendor/ holds the packages for development: run "composer install --no-dev".');
}

/** @return list<string> */
$inside = fn (string $folder): array => array_keys(iterator_to_array(new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS | FilesystemIterator::KEY_AS_PATHNAME),
)));

$tracked = explode("\0", rtrim((string) shell_exec('git ls-files -z'), "\0"));
$public = array_filter($tracked, fn (string $file): bool => str_starts_with($file, 'public/') && $file !== 'public/index.php');

/** @var array<string, string> $files by path in the archive */
$files = [];

foreach (array_filter([...$tracked, ...$inside('vendor')], fn (string $file): bool => preg_match(LEFT_OUT, $file) !== 1) as $file) {
    $files["releases/$version/$file"] = $file;
}

foreach ([...$public, ...$inside("public/build/$version")] as $file) {
    $files[$file] = $file;
}

$files["releases/$version/public/index.php"] = 'public/index.php';
$files['public/index.php'] = 'release/skeleton/public/index.php';
$files['artisan'] = 'release/skeleton/artisan';
$files['.env.example'] = '.env.example';

$stage = "$folder/narvi";
$unpacked = 0;

foreach ($files as $target => $source) {
    // On shared hosting a link is often refused, and in an archive it can lead outside it.
    is_link($source) && fail("$source is a link, and an archive must have none. Install with COMPOSER_MIRROR_PATH_REPOS=1.");
    is_file($source) || fail("$source is tracked by git and is not there.");
    is_dir(dirname("$stage/$target")) || mkdir(dirname("$stage/$target"), 0o755, true);
    copy($source, "$stage/$target");
    $unpacked += filesize($source);
}

file_put_contents("$stage/current", "$version\n");
file_put_contents("$stage/releases/$version/manifest.json", json_encode(
    Manifest::of($stage, $version),
    JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
));

$archive = "$folder/narvi-$version.zip";
$zip = new ZipArchive;
$zip->open($archive, ZipArchive::CREATE | ZipArchive::EXCL) === true || fail("Could not make $archive.");

// Git keeps an empty folder by a file inside it.
$empty = array_map(dirname(...), array_filter($tracked, fn (string $file): bool => preg_match('~\Astorage/.+/\.gitignore\z~', $file) === 1));

// .update is where the engine of the site works.
foreach (['releases/.update', "releases/$version/bootstrap/cache", ...$empty] as $path) {
    $zip->addEmptyDir("narvi/$path");
    $zip->setExternalAttributesName("narvi/$path/", ZipArchive::OPSYS_UNIX, 0o040755 << 16);
}

foreach ($inside($stage) as $path) {
    $name = substr($path, strlen($folder) + 1);
    $zip->addFile($path, $name);
    $zip->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, ($name === 'narvi/artisan' ? 0o100755 : 0o100644) << 16);
}

$zip->close() || fail("Could not write $archive.");
file_put_contents("$folder/unpacked", "$unpacked\n");

foreach (array_reverse(iterator_to_array(new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($stage, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST,
), false)) as $path) {
    $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
}

rmdir($stage);

printf("%s: %d files, %.1f MB, %.1f MB unpacked.\n", basename($archive), count($files) + 2, filesize($archive) / 1e6, $unpacked / 1e6);
