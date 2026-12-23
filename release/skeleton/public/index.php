<?php

// Runs the release that the file "current" names. Every release must work under this file as the first one shipped it: an
// update does not replace it.

$version = is_file(__DIR__.'/../current') ? trim((string) file_get_contents(__DIR__.'/../current')) : '';

if (preg_match('/\A\d+\.\d+\.\d+(-[0-9a-z.]+)?\z/', $version) !== 1 || ! is_file(__DIR__."/../releases/$version/public/index.php")) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    header('Retry-After: 60');

    exit('This site is not available now.');
}

require __DIR__."/../releases/$version/public/index.php";
