<?php

/**
 * Adds this version to the index of the releases and signs it. In the folder that release/package.php filled:
 *
 *     php release/sign.php <folder> <releases.json of the latest release>
 *     php release/sign.php <folder> --first
 *
 * It writes <folder>/releases.json. The private key comes from the variable NARVI_RELEASE_KEY. While one key takes the place of
 * another it holds both, one on each line. No package runs here, and the archive is read only to hash it.
 */

namespace Narvi\Release;

use App\Narvi;
use App\Updates\ReleaseKeys;
use RuntimeException;

require __DIR__.'/functions.php';

[, $folder, $previous] = $_SERVER['argv'] + [1 => '', 2 => ''];

if ($folder === '' || $previous === '') {
    fail('Usage: php release/sign.php <folder> <releases.json of the latest release, or --first>');
}

$version = Narvi::VERSION;
$archive = "$folder/narvi-$version.zip";
$secrets = preg_split('/\s+/', (string) getenv('NARVI_RELEASE_KEY'), -1, PREG_SPLIT_NO_EMPTY) ?: fail('NARVI_RELEASE_KEY is empty.');
$releases = [];

if ($previous !== '--first') {
    try {
        $releases = json_decode((new ReleaseKeys)->open((string) file_get_contents($previous)), true, flags: JSON_THROW_ON_ERROR)['releases'];
    } catch (RuntimeException $exception) {
        // After the theft of a key only the spare is left, and the last index is signed with the stolen one.
        fail("$previous: {$exception->getMessage()} If its key was removed on purpose, start a new index with --first in release.yml.");
    }

    if (version_compare($version, $releases[0]['version'], '<=')) {
        fail("$version is not higher than {$releases[0]['version']}, the latest release.");
    }
}

['date' => $date, 'notes' => $notes] = changelog();

array_unshift($releases, [
    'version' => $version,
    'date' => $date,
    'security' => isset($notes['Security']),
    'notes' => $notes,
    ...requirements(),
    'archive' => [
        'size' => filesize($archive),
        'unpacked' => (int) file_get_contents("$folder/unpacked"),
        'sha256' => hash_file('sha256', $archive),
    ],
]);

$payload = json_encode(
    ['format' => 1, 'published_at' => gmdate('Y-m-d\TH:i:s\Z'), 'releases' => $releases],
    JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
);

$signatures = [];

foreach ($secrets as $secret) {
    $secret = (string) base64_decode($secret, true);

    if (strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
        fail('NARVI_RELEASE_KEY does not hold a key made by release/keys.php.');
    }

    $key = (new ReleaseKeys)->nameOf(sodium_crypto_sign_publickey_from_secretkey($secret));

    if ($key === null) {
        fail('The public half of NARVI_RELEASE_KEY is not in App\Updates\ReleaseKeys, so no site would accept the signature.');
    }

    $signatures[] = ['key' => $key, 'signature' => base64_encode(sodium_crypto_sign_detached(ReleaseKeys::message($payload), $secret))];
}

$index = json_encode(['payload' => $payload, 'signatures' => $signatures], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

// The sites read no more than this.
if (strlen($index) > 1024 * 1024) {
    fail('The index is larger than 1 MB: shorten the notes.');
}

(new ReleaseKeys)->open($index);
file_put_contents("$folder/releases.json", $index);

echo "Signed $version with ", implode(' and ', array_column($signatures, 'key')), ".\n";
