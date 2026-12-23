<?php

/**
 * Updates a real site with the real engine, and then with everything that can go wrong:
 *
 *     php release/rehearse.php <narvi-x.y.z.zip> <empty folder> [<archive of the release before>]
 *
 * The site starts on the release before, or while there is none on a copy of this one with a lower version. Then it goes to a copy
 * with a higher version and a migration, broken in a different way each time, and at last to the archive itself. After each failure
 * the site must be as it was. The variables DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD name an empty database.
 */

namespace Narvi\Release;

use App\Updates\Manifest;
use App\Updates\ReleaseKeys;
use Closure;
use FilesystemIterator;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

require __DIR__.'/functions.php';
require __DIR__.'/site.php';

const SOURCE = 'https://github.com/Marco-O94/Narvi/releases';

const MIGRATION = '2099_01_01_000000_rehearse';

[, $archive, $folder, $before] = $_SERVER['argv'] + [1 => '', 2 => '', 3 => ''];

if (! is_file($archive) || ! is_dir($folder) || count(scandir($folder)) > 2 || ($before !== '' && ! is_file($before))) {
    fail('Usage: php release/rehearse.php <narvi-x.y.z.zip> <empty folder> [<archive of the release before>]');
}

$folder = (string) realpath($folder);
$say = fn (string $title) => print "\n== $title\n";

/** @return list<string> */
$files = fn (string $folder): array => iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_PATHNAME)), false);

$remove = function (string $folder) use (&$remove): void {
    foreach (array_diff((array) scandir($folder), ['.', '..']) as $entry) {
        is_dir("$folder/$entry") && ! is_link("$folder/$entry") ? $remove("$folder/$entry") : unlink("$folder/$entry");
    }

    rmdir($folder);
};

/**
 * Another archive from this one, with a version and changes of its own.
 *
 * @param  (Closure(string): void)|null  $change  given the folder of the release, inside narvi/
 */
$derive = function (string $name, string $version, ?Closure $change = null) use ($archive, $folder, $files, $remove): string {
    $stage = "$folder/$name";
    $zip = new ZipArchive;
    $zip->open($archive) === true && $zip->extractTo($stage) || fail("Could not unpack $archive.");
    $zip->close();

    $root = "$stage/narvi";
    $old = trim((string) file_get_contents("$root/current"));
    $release = "$root/releases/$version";
    rename("$root/releases/$old", $release);
    rename("$root/public/build/$old", "$root/public/build/$version");
    file_put_contents("$root/current", "$version\n");
    file_put_contents("$release/app/Narvi.php", str_replace("VERSION = '$old'", "VERSION = '$version'", (string) file_get_contents("$release/app/Narvi.php")));

    foreach ($files("$root/public/build/$version") as $file) {
        if (preg_match('~\.(js|css|json)\z~', $file) === 1) {
            file_put_contents($file, str_replace("build/$old/", "build/$version/", (string) file_get_contents($file)));
        }
    }

    $change === null || $change($release);
    file_put_contents("$release/manifest.json", json_encode(Manifest::of($root, $version), JSON_THROW_ON_ERROR));

    $zip->open("$folder/$name.zip", ZipArchive::CREATE | ZipArchive::EXCL);
    $zip->addEmptyDir("narvi/releases/$version/bootstrap/cache");

    foreach (glob("$root/storage/{*,*/*,*/*/*}", GLOB_BRACE | GLOB_ONLYDIR) ?: [] as $directory) {
        $zip->addEmptyDir(substr($directory, strlen($stage) + 1));
    }

    foreach ($files($stage) as $file) {
        $zip->addFile($file, substr($file, strlen($stage) + 1));
    }

    $zip->close() || fail("Could not write $name.zip.");
    $remove($stage);

    return "$folder/$name.zip";
};

$migrate = fn (string $up): Closure => function (string $release) use ($up): void {
    file_put_contents("$release/database/migrations/".MIGRATION.'.php', '<?php use Illuminate\Support\Facades\{DB, Schema}; return new class extends Illuminate\Database\Migrations\Migration { public function up(): void { '.$up.' } };');
};
$create = "Schema::create('rehearsal', function (\$table) { \$table->id(); \$table->foreignId('user_id')->constrained(); });";
$breaking = "$create Schema::table('pages', fn (\$table) => \$table->dropColumn('title')); DB::statement('create view rehearsal_users as select id from users');";
$breakWeb = function (string $release): void {
    file_put_contents("$release/public/index.php", '<?php http_response_code(500); echo "broken";');
};

$say('Making the releases');
$higher = (((int) explode('.', basename($archive, '.zip') |> (fn (string $name): string => substr($name, 6)))[0]) + 1).'.0.0';
$site = new Site($before !== '' ? $before : $derive('before', '0.0.1'), $folder);
$from = $site->version();
$good = $derive('good', $higher, $migrate($create));
$variants = [
    'migration' => $derive('migration', $higher, $migrate("$create DB::table('nowhere')->get();")),
    'ends' => $derive('ends', $higher, $migrate("$create exit(0);")),
    'content' => $derive('content', $higher, function (string $release) use ($migrate, $create, $remove): void {
        $migrate($create)($release);
        $remove("$release/blocks/core/hero");
    }),
    'doctor' => $derive('doctor', $higher, function (string $release) use ($migrate, $create): void {
        $migrate($create)($release);
        file_put_contents("$release/composer.json", str_replace('"ext-ctype"', '"ext-imaginary"', (string) file_get_contents("$release/composer.json")));
    }),
    'web' => $derive('web', $higher, function (string $release) use ($migrate, $create, $breakWeb): void {
        $migrate($create)($release);
        $breakWeb($release);
    }),
    'slow' => $derive('slow', $higher, $migrate("$create DB::select('select pg_sleep(4)');")),
    'one-way' => $derive('one-way', $higher, $migrate($breaking)),
    'one-way-web' => $derive('one-way-web', $higher, function (string $release) use ($migrate, $breaking, $breakWeb): void {
        $migrate($breaking)($release);
        $breakWeb($release);
    }),
];

$pair = sodium_crypto_sign_keypair();
$stranger = sodium_crypto_sign_keypair();
$published = time();

/**
 * Put a release at the official source, as sign.php does, and describe it for engine.php.
 *
 * @param  array<string, mixed>  $about  what is not true in the index
 * @param  array<string, mixed>  $world  what goes wrong besides
 */
$publish = function (string $zip, array $about = [], array $world = [], bool $byStranger = false, int $older = 0) use ($folder, $site, $pair, $stranger, &$published): void {
    $published++;
    $open = new ZipArchive;
    $open->open($zip) === true || fail("Could not open $zip.");
    $version = trim((string) $open->getFromName('narvi/current'));
    $migrations = [];

    for ($index = 0; $index < $open->numFiles; $index++) {
        if (preg_match('~\Anarvi/releases/[^/]+/(?:modules/[^/]+/)?database/migrations/([^/]+)\.php\z~', (string) $open->getNameIndex($index), $found) === 1) {
            $migrations[] = $found[1];
        }
    }

    ['requires' => $requires, 'database' => $database] = requirements();

    $payload = json_encode(['format' => 1, 'published_at' => gmdate('Y-m-d\TH:i:s\Z', $published - $older), 'releases' => [array_replace_recursive([
        'version' => $version, 'date' => gmdate('Y-m-d'), 'security' => false, 'notes' => ['Added' => ['A rehearsal.']],
        // The copy with a lower version is not one that a release may ask for.
        'requires' => ['narvi' => min($site->version(), $requires['narvi'])] + $requires,
        'database' => $database, 'migrations' => $migrations,
        'archive' => ['size' => filesize($zip), 'unpacked' => 50_000_000, 'sha256' => hash_file('sha256', $zip)],
    ], $about)]], JSON_THROW_ON_ERROR);

    file_put_contents("$folder/releases.json", json_encode(['payload' => $payload, 'signatures' => [
        ['key' => 'rehearsal', 'signature' => base64_encode(sodium_crypto_sign_detached(ReleaseKeys::message($payload), sodium_crypto_sign_secretkey($byStranger ? $stranger : $pair)))],
    ]], JSON_THROW_ON_ERROR));
    file_put_contents("$folder/world.json", json_encode($world + [
        'site' => $site->root,
        'keys' => ['rehearsal' => base64_encode(sodium_crypto_sign_publickey($pair))],
        'files' => [SOURCE.'/latest/download/releases.json' => "$folder/releases.json", SOURCE."/download/v$version/narvi-$version.zip" => $zip],
    ], JSON_THROW_ON_ERROR));
};

$start = function (string $options = '') use ($folder) {
    $command = [PHP_BINARY, __DIR__.'/engine.php', "$folder/world.json", 'narvi:update', '--no-interaction', ...array_filter(explode(' ', $options))];

    return proc_open($command, [['file', '/dev/null', 'r'], ['file', "$folder/engine.log", 'w'], ['file', "$folder/engine.log", 'a']], $pipes, $folder) ?: fail('Could not start PHP.');
};

/** Runs narvi:update to its end, and returns what it printed. */
$update = function (bool $succeeds, string $contains, string $options = '') use ($start, $folder): void {
    $code = proc_close($start($options));
    $output = (string) preg_replace('/\s+/', ' ', (string) file_get_contents("$folder/engine.log"));

    ($code === 0) === $succeeds && str_contains($output, $contains)
        || fail("narvi:update $options ended with $code, without \"$contains\":\n".file_get_contents("$folder/engine.log"));
    echo "ok  narvi:update $options: $contains\n";
};

$database = new PDO(sprintf('pgsql:host=%s;port=%s;dbname=%s', getenv('DB_HOST'), getenv('DB_PORT'), getenv('DB_DATABASE')), (string) getenv('DB_USERNAME'), (string) getenv('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$rows = fn (string $sql): array => ($database->query($sql) ?: fail('The database did not answer.'))->fetchAll(PDO::FETCH_KEY_PAIR);

/**
 * Everything that must be as before after an update that did not succeed: every file and every row.
 *
 * @return array<string, string>
 */
$state = function () use ($site, $files, $rows): array {
    clearstatcache();
    $state = [];

    foreach ($files($site->root) as $file) {
        $path = substr($file, strlen($site->root) + 1);

        // What the site itself writes while it runs.
        if (preg_match('~\A(storage/(updates|logs|framework)|releases/\.update|releases/[^/]+/bootstrap/cache)/~', $path) !== 1) {
            $state[$path] = is_link($file) ? 'link' : (string) hash_file('sha256', $file);
        }
    }

    $state['down'] = is_file("{$site->root}/storage/framework/down") ? 'yes' : 'no';

    foreach ($rows("select table_name, string_agg(column_name || data_type, ',' order by ordinal_position) from information_schema.columns where table_schema = 'public' group by 1") as $table => $columns) {
        $state["table $table"] = $columns.(in_array($table, ['cache', 'cache_locks', 'sessions'], true) ? '' : json_encode($rows("select 1, md5(string_agg(t::text, ' ' order by t::text)) from \"$table\" t")));
    }

    ksort($state);

    return $state;
};

$same = function (array $before, string $except = '') use ($state): void {
    $now = $state();
    $changed = array_filter(array_keys(array_diff_assoc($before, $now) + array_diff_assoc($now, $before)), fn (string $key): bool => $except === '' || preg_match($except, $key) !== 1);
    $changed === [] || fail('The site is not as it was: '.implode(', ', array_slice($changed, 0, 20)));
    echo "ok  the site is as it was\n";
};

/** The site after its update died, before anybody recovers it: it starts, and shows a page or that it is down for a moment. */
$starts = function () use ($site): void {
    ['status' => $status, 'body' => $body] = $site->ask('/');
    in_array($status, [200, 503], true) && ! str_contains($body, 'This site is not available now') || fail("The site does not start: / answered $status.");
    $site->artisan('env');
};

/** Waits until the update that runs is at this step. */
$until = function (string $step) use ($site): void {
    for ($attempt = 0; ! str_contains((string) @file_get_contents("{$site->root}/releases/.update/journal.json"), "\"step\":\"$step\""); $attempt++) {
        $attempt < 600 || fail("The update did not reach the step \"$step\".");
        usleep(50_000);
    }
};

/** What cron does. No person is there. */
$recover = function (string $state, string $version) use ($site): void {
    clearstatcache();
    is_file("{$site->root}/releases/.update/journal.json") || fail('The update that was killed left no journal.');
    $site->artisan('schedule:run');

    for ($attempt = 0; is_file("{$site->root}/releases/.update/journal.json"); $attempt++) {
        $attempt < 600 || fail('Nothing recovered the update.');
        usleep(200_000);
        clearstatcache();
    }

    $runs = glob("{$site->root}/storage/updates/runs/*/result.json") ?: [];
    $result = json_decode((string) file_get_contents((string) end($runs)), true);
    $result['state'] === $state && $site->version() === $version || fail("The recovery ended with {$result['state']} on {$site->version()}: {$result['message']}");
    clearstatcache();
    ! is_file("{$site->root}/storage/framework/down") || fail('The site is still down.');
    echo "ok  recovered: $state on $version\n";
};

$site->serve();
$site->signIn();
$site->visit();

// What belongs to the site and must come through everything.
$site->artisan('narvi:make:block site/rehearsal --kind=composite');
file_put_contents("{$site->root}/storage/app/public/photo.txt", 'a photo');
mkdir("{$site->root}/public/.well-known");
file_put_contents("{$site->root}/public/.well-known/token", 'a token');
$start0 = $state();

/** Once the new release has changed the database, its migrations stay: the release before works with them. */
$migrated = $before === '' ? '~\Atable (rehearsal|migrations)\z~' : '~\Atable ~';

$say('An answer that is not signed by the project offers nothing');
$publish($good, byStranger: true);
$update(false, 'not signed with a key of this version', '--accept-changes --without-database-copy');
$publish($good);
file_put_contents("$folder/releases.json", str_replace('A rehearsal', 'B rehearsal', (string) file_get_contents("$folder/releases.json")));
$update(false, 'not signed with a key of this version');
$publish($good);
$update(true, "Narvi $higher is available", '--check');
$publish($variants['web'], older: 3600);
$update(false, 'older index', '--check');
$same($start0);

$say('What refuses an update');
$publish($good, ['archive' => ['sha256' => hash('sha256', 'another')]]);
$update(false, 'not the one that the project signed');
$publish($good, ['requires' => ['php' => '99.0.0']]);
$update(false, 'needs PHP 99.0.0');
$publish($good, world: ['free' => 1_000_000]);
$update(false, 'Free some space');
$publish($good);
chmod("{$site->root}/releases", 0555);
$update(false, 'not writable');
chmod("{$site->root}/releases", 0755);
$same($start0);

$say('A release that does not accept this site');

foreach (['migration' => 'nowhere', 'ends' => 'it stopped without an answer', 'content' => 'No block of this type is installed', 'doctor' => 'Missing PHP extensions: ext-imaginary', 'web' => 'answered 500'] as $variant => $message) {
    $publish($variants[$variant]);
    $update(false, $message);
    $same($start0, $variant === 'web' ? $migrated : '');
    $site->visit();
}

$database->exec("drop table rehearsal; delete from migrations where migration = '".MIGRATION."'");
$before === '' ? $same($start0) : $start0 = $state();

$say('A release after which only the copy of the database leads back');
$publish($variants['one-way-web'], ['database' => 'one-way']);
$update(false, 'answered 500');
$same($start0);
// Sessions are not in the copy.
$site->signIn();
$site->visit();
$publish($variants['one-way'], ['database' => 'one-way'], ['kill' => 'caches']);
$update(false, 'Caches');
$starts();
$recover('failed', $from);
$same($start0);
$site->signIn();

$say('Killed while it works');

foreach (['stage' => 'good', 'prepare' => 'slow', 'both' => 'slow'] as $case => $variant) {
    $step = $case === 'both' ? 'prepare' : $case;
    $publish($variant === 'good' ? $good : $variants[$variant]);
    $process = $start();
    $until($step);

    // Long enough to be in the middle, and for the migration to be asleep.
    usleep($step === 'stage' ? 300_000 : 2_000_000);
    $engine = proc_get_status($process)['pid'];
    $children = array_filter(explode("\n", (string) shell_exec("pgrep -P $engine")));
    posix_kill($engine, SIGKILL);
    $case === 'both' && array_map(fn (string $pid): bool => posix_kill((int) $pid, SIGKILL), $children);
    proc_close($process);
    echo "ok  killed at the step \"$step\"".($case === 'both' ? ', with the new release' : '')."\n";

    $starts();

    // The new release goes on alone, and holds the lock until it ends.
    if ($case === 'prepare') {
        sleep(6);
    }

    $recover('failed', $from);
    $same($start0, $case === 'prepare' ? $migrated : '');
    $database->exec("drop table if exists rehearsal; delete from migrations where migration = '".MIGRATION."'");
}

$say('Killed at the beginning of each step');

foreach (['preflight', 'download', 'verify', 'stage', 'maintenance', 'copy', 'prepare', 'caches', 'switch', 'probe', 'finish'] as $step) {
    $publish($good, world: ['kill' => $step]);
    $update(false, ucfirst($step));
    $starts();
    $isDone = in_array($step, ['probe', 'finish'], true);
    $recover($isDone ? 'done' : 'failed', $isDone ? $higher : $from);
    $site->visit();

    if ($isDone) {
        // The way back by hand.
        file_put_contents("{$site->root}/current", "$from\n");
        $site->visit();
    } else {
        $same($start0, $migrated);
    }
}

$say('Interrupted by a person, or by a terminal that closes');
$publish($good);
$process = $start();
$until('stage');
array_map(fn (int $signal): bool => posix_kill(proc_get_status($process)['pid'], $signal), [SIGHUP, SIGINT, SIGTERM]);
proc_close($process) === 0 && $site->version() === $higher || fail('The update did not go on to its end.');
echo "ok  it went on to its end\n";
$site->visit();
file_put_contents("{$site->root}/current", "$from\n");

$say('The release itself, with everything cached');
$site->artisan('optimize');
$publish($archive);
$update(true, 'is installed');
$to = $site->version();
$to === substr(basename($archive, '.zip'), 6) || fail("The site runs $to.");
is_file("{$site->root}/releases/$to/bootstrap/cache/config.php") || fail('The new release has no cached configuration.');
is_dir("{$site->root}/releases/$higher") && fail("releases/$higher was not removed.");
$site->artisan('narvi:doctor --json');
$site->visit();
$site->signIn();
$site->visit();
$now = $state();

foreach (['.env', 'storage/app/public/photo.txt', 'public/.well-known/token', 'public/index.php', 'artisan'] as $file) {
    $now[$file] === $start0[$file] || fail("$file changed.");
}

$now["releases/$to/blocks/site/rehearsal/block.json"] === $start0["releases/$from/blocks/site/rehearsal/block.json"] || fail('The composite of the site did not move.');

foreach (preg_grep('~\Atable ~', array_keys($start0)) ?: [] as $table) {
    $table === 'table migrations' || $now[$table] === $start0[$table] || fail("$table changed.");
}

$say('The release before still works on its database');
file_put_contents("{$site->root}/current", "$from\n");
$site->artisan('narvi:doctor --json');
$site->visit();
$site->signIn();
file_put_contents("{$site->root}/current", "$to\n");
$site->visit();

$say('Without a copy a one-way release can only go on');
$database->exec("drop table rehearsal; delete from migrations where migration = '".MIGRATION."'");
$publish($variants['one-way'], ['database' => 'one-way'], ['kill' => 'switch']);
$update(false, 'Switch', '--without-database-copy');
$starts();
$recover('done', $higher);

echo "\n", basename($archive), " updates, fails, goes back and recovers.\n";
