<?php

/**
 * What the scripts of this folder share. They run without Composer, because the job that signs must run no package.
 */

namespace Narvi\Release;

use App\Narvi;

require_once __DIR__.'/../app/Narvi.php';
require_once __DIR__.'/../app/Updates/Manifest.php';
require_once __DIR__.'/../app/Updates/ReleaseKeys.php';

set_error_handler(fn (int $level, string $message, string $file, int $line) => (error_reporting() & $level) === 0
    ? false
    : throw new \ErrorException($message, 0, $level, $file, $line));

const ROOT = __DIR__.'/..';

/** The launchers accept the same names in the file "current". */
const VERSION_PATTERN = '/\A\d+\.\d+\.\d+(-[0-9a-z.]+)?\z/';

function fail(string $message): never
{
    fwrite(STDERR, "$message\n");
    exit(1);
}

/**
 * The top entry of CHANGELOG.md, which must be about this version.
 *
 * @return array{date: string, notes: array<string, list<string>>}
 */
function changelog(): array
{
    $entry = preg_split('/^(?=## )/m', (string) file_get_contents(ROOT.'/CHANGELOG.md'))[1] ?? '';
    $lines = array_filter(array_map(rtrim(...), explode("\n", $entry)), fn (string $line): bool => $line !== '');

    if (preg_match('/\A## \[(\S+)\] - (\d{4})-(\d\d)-(\d\d)\z/', (string) array_shift($lines), $title) !== 1
        || $title[1] !== Narvi::VERSION
        || ! checkdate((int) $title[3], (int) $title[4], (int) $title[2])) {
        fail('The top entry of CHANGELOG.md must be "## ['.Narvi::VERSION.'] - YYYY-MM-DD", the version of App\Narvi.');
    }

    $notes = [];
    $section = null;

    foreach ($lines as $line) {
        if (preg_match('/\A### (Added|Changed|Fixed|Removed|Security|Upgrade notes)\z/', $line, $found) === 1) {
            $section = $found[1];
        } elseif ($section !== null && preg_match('/\A- (\S.*)\z/', $line, $found) === 1) {
            $notes[$section][] = $found[1];
        } else {
            fail("CHANGELOG.md: \"$line\" is neither a known section nor an entry on one line that starts with \"- \".");
        }
    }

    return $notes === [] ? fail('The top entry of CHANGELOG.md is empty.') : ['date' => "$title[2]-$title[3]-$title[4]", 'notes' => $notes];
}

/**
 * What a site needs for this version, whether the release before still works on its database, and the migrations it has: from
 * their names a site knows before the download whether its database will change.
 *
 * @return array{requires: array{narvi: string, php: string, extensions: list<string>, postgres: int}, database: string, migrations: list<string>}
 */
function requirements(): array
{
    $release = json_decode((string) file_get_contents(ROOT.'/release/release.json'), true, flags: JSON_THROW_ON_ERROR);
    $composer = json_decode((string) file_get_contents(ROOT.'/composer.json'), true, flags: JSON_THROW_ON_ERROR)['require'];
    ['narvi' => $narvi, 'php' => $php, 'postgres' => $postgres] = $release['requires'];

    if (preg_match(VERSION_PATTERN, $narvi) !== 1 || version_compare($narvi, Narvi::VERSION, '>')) {
        fail('release/release.json: requires.narvi must be a version up to '.Narvi::VERSION.'.');
    }

    if (version_compare($php, ltrim($composer['php'], '^').'.0', '!=')) {
        fail('release/release.json: requires.php is not the PHP of composer.json.');
    }

    if (! is_int($postgres) || ! in_array($release['database'], ['reversible', 'one-way'], true)) {
        fail('release/release.json: requires.postgres must be a number, and database "reversible" or "one-way".');
    }

    $extensions = array_filter(array_keys($composer), fn (int|string $package): bool => str_starts_with((string) $package, 'ext-'));

    return [
        'requires' => [
            'narvi' => $narvi,
            'php' => $php,
            'extensions' => array_values(array_map(fn (int|string $package): string => substr((string) $package, 4), $extensions)),
            'postgres' => $postgres,
        ],
        'database' => $release['database'],
        'migrations' => array_map(fn (string $file): string => basename($file, '.php'), glob(ROOT.'/{,modules/*/}database/migrations/*.php', GLOB_BRACE) ?: []),
    ];
}
