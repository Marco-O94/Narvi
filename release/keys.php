<?php

/**
 * Makes a key pair to sign releases with: php release/keys.php 2027a /path/outside/the/repository/2027a.key
 *
 * It writes the private key to the file and prints the line for App\Updates\ReleaseKeys. Run it on your own machine. The file
 * holds what goes in the secret NARVI_RELEASE_KEY: whoever has it can put code on every site.
 */

namespace Narvi\Release;

require __DIR__.'/functions.php';

[, $name, $file] = $_SERVER['argv'] + [1 => '', 2 => ''];

if (preg_match('/\A[0-9a-z-]+\z/', $name) !== 1 || $file === '') {
    fail('Usage: php release/keys.php <name of the key, such as 2027a> <file for the private key>');
}

$folder = realpath(dirname($file));

if ($folder === false) {
    fail(dirname($file).' does not exist.');
}

if (str_starts_with("$folder/", realpath(ROOT).'/')) {
    fail('The private key must be outside the repository.');
}

if (file_exists($file) || is_link($file)) {
    fail("$file exists already. A key is never replaced.");
}

umask(0o077);
$pair = sodium_crypto_sign_keypair();

if (file_put_contents($file, base64_encode(sodium_crypto_sign_secretkey($pair))."\n") === false) {
    fail("Could not write $file.");
}

echo "        '$name' => '", base64_encode(sodium_crypto_sign_publickey($pair)), "',\n";
