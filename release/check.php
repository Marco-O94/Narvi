<?php

/**
 * Checks that a tag, App\Narvi, CHANGELOG.md and release.json agree: php release/check.php v0.1.0
 */

namespace Narvi\Release;

use App\Narvi;

require __DIR__.'/functions.php';

if (preg_match(VERSION_PATTERN, Narvi::VERSION) !== 1 || str_ends_with(Narvi::VERSION, '-dev')) {
    fail('App\Narvi::VERSION is "'.Narvi::VERSION.'", which cannot be released.');
}

if (($_SERVER['argv'][1] ?? '') !== 'v'.Narvi::VERSION) {
    fail('The tag must be v'.Narvi::VERSION.', the version of App\Narvi.');
}

changelog();
requirements();

echo Narvi::VERSION, " can be released.\n";
