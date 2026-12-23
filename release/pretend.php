<?php

/**
 * Turns a throwaway clone into a pretended release, for a rehearsal: php release/pretend.php 9.0.0 "'try' => '<public key>',"
 *
 * It changes the version, the changelog and the keys in the files. Never commit the result.
 */

namespace Narvi\Release;

require __DIR__.'/functions.php';

[, $version, $key] = $_SERVER['argv'] + [1 => '', 2 => ''];

if (preg_match(VERSION_PATTERN, $version) !== 1 || preg_match("~\A\s*'[0-9a-z-]+' => '[A-Za-z0-9+/=]{44}',\s*\z~", $key) !== 1) {
    fail('Usage: php release/pretend.php <version> <the line that release/keys.php printed>');
}

// Only a fresh clone has neither, and there is nothing in it to spoil.
if (file_exists(ROOT.'/vendor') || file_exists(ROOT.'/.env')) {
    fail('Run it in a fresh clone.');
}

$replace = function (string $file, string $pattern, string $with): void {
    $text = preg_replace_callback($pattern, fn (): string => $with, (string) file_get_contents(ROOT."/$file"), 1, $count);

    if ($count !== 1) {
        fail("$file does not look as expected.");
    }

    file_put_contents(ROOT."/$file", $text);
};

$replace('app/Narvi.php', "/VERSION = '[^']+'/", "VERSION = '$version'");
$replace('app/Updates/ReleaseKeys.php', '/KEYS = \[.*?\];/s', "KEYS = [\n        ".trim($key)."\n    ];");
$replace('CHANGELOG.md', '/^(?=## )/m', "## [$version] - ".gmdate('Y-m-d')."\n\n### Added\n\n- A rehearsal.\n\n");

echo "This clone pretends to be $version.\n";
