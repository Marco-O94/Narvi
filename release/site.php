<?php

/**
 * A site installed from an archive as a person would do it, and a browser for it. For try.php and rehearse.php.
 *
 * The variables DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD name an empty database.
 */

namespace Narvi\Release;

use CurlHandle;
use ZipArchive;

final class Site
{
    public const array DATABASE = ['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'];

    public readonly string $root;

    private readonly string $folder;

    private readonly string $address;

    private readonly string $password;

    private readonly CurlHandle $curl;

    /**
     * @param  string  $folder  an empty one: the site goes in narvi/ inside it
     */
    public function __construct(string $archive, string $folder)
    {
        $this->folder = (string) realpath($folder);
        $zip = new ZipArchive;
        $zip->open($archive) === true && $zip->extractTo($folder) || fail("Could not unpack $archive.");
        $zip->close();

        $this->root = realpath("$folder/narvi") ?: fail('The archive has no folder narvi/.');
        $this->address = 'http://127.0.0.1:'.$this->port();
        $this->password = 'Aa1!'.bin2hex(random_bytes(12));
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_TIMEOUT => 30]);

        $environment = ['APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'APP_URL' => $this->address];

        foreach (self::DATABASE as $variable) {
            $environment[$variable] = getenv($variable) ?: fail("$variable is not set.");
        }

        $text = (string) file_get_contents("$this->root/.env.example");

        foreach ($environment as $variable => $value) {
            $text = (string) preg_replace_callback("/^$variable=.*$/m", fn (): string => "$variable=$value", $text, 1);
        }

        file_put_contents("$this->root/.env", $text);

        $this->artisan('narvi:install --json --email=ada@example.com --name=Ada --password-stdin --starter', $this->password);
        $this->artisan('narvi:doctor --json');
        $this->artisan('narvi:modules --json');
        $this->artisan('tinker --execute '.escapeshellarg("App\Models\Page::firstWhere('path', '/')->update(['published_at' => now()]);"));
    }

    public function version(): string
    {
        return trim((string) file_get_contents("$this->root/current"));
    }

    /**
     * Run a command through the launcher, as cron does. It must succeed.
     */
    public function artisan(string $arguments, string $input = ''): string
    {
        $process = proc_open(escapeshellarg(PHP_BINARY)." artisan $arguments", [['pipe', 'r'], ['pipe', 'w'], STDERR], $pipes, $this->root) ?: fail('Could not start PHP.');
        fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $output = (string) stream_get_contents($pipes[1]);

        proc_close($process) === 0 || fail("php artisan $arguments failed:\n$output");
        echo "ok  php artisan $arguments\n";

        return $output;
    }

    /**
     * Start a web server for the site, which ends with this script.
     */
    public function serve(): void
    {
        // The one of Laravel does the same, from the folder of a release that an update may remove.
        file_put_contents("$this->folder/router.php", <<<'PHP'
            <?php

            $path = urldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

            if ($path !== '/' && is_file($_SERVER['DOCUMENT_ROOT'].$path)) {
                return false;
            }

            require $_SERVER['DOCUMENT_ROOT'].'/index.php';
            PHP);

        $server = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.$this->port(), '-t', "$this->root/public", "$this->folder/router.php"],
            [['file', '/dev/null', 'r'], ['file', "$this->folder/server.log", 'w'], ['file', "$this->folder/server.log", 'a']], $pipes, "$this->root/public") ?: fail('Could not start PHP.');
        register_shutdown_function(fn () => proc_terminate($server));

        for ($attempt = 0; @fsockopen('127.0.0.1', $this->port()) === false; $attempt++) {
            $attempt < 50 || fail('The server did not start.');
            usleep(100_000);
        }
    }

    public function signIn(): void
    {
        curl_setopt($this->curl, CURLOPT_COOKIELIST, 'ALL');
        $this->request('/login', 200, $this->component('auth/login'));
        $this->request('/login', 200, post: ['email' => 'ada@example.com', 'password' => $this->password]);
    }

    /**
     * @param  array<string, string>|null  $post
     */
    public function request(string $path, int $status, string $contains = '', ?array $post = null): string
    {
        ['status' => $given, 'body' => $body] = $this->ask($path, $post);

        $given === $status && str_contains($body, $contains)
            || fail("$path answered $given, not $status".($contains === '' ? '' : " with \"$contains\"").":\n".substr($body, 0, 2000));
        echo 'ok  ', $post === null ? 'GET' : 'POST', " $path $status\n";

        return $body;
    }

    /**
     * @param  array<string, string>|null  $post
     * @return array{status: int, body: string}
     */
    public function ask(string $path, ?array $post = null): array
    {
        $token = '';

        foreach ((array) curl_getinfo($this->curl, CURLINFO_COOKIELIST) as $cookie) {
            $token = str_contains($cookie, "\tXSRF-TOKEN\t") ? urldecode(substr((string) strrchr($cookie, "\t"), 1)) : $token;
        }

        curl_setopt_array($this->curl, [
            CURLOPT_URL => $this->address.$path,
            CURLOPT_HTTPHEADER => $post === null ? ['Accept: text/html'] : ['Accept: application/json', 'Content-Type: application/json', "X-XSRF-TOKEN: $token"],
        ] + ($post === null ? [CURLOPT_HTTPGET => true] : [CURLOPT_POSTFIELDS => json_encode($post, JSON_THROW_ON_ERROR)]));

        $body = (string) curl_exec($this->curl);

        return ['status' => curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE), 'body' => $body];
    }

    /**
     * Open the home page and the panel, with every file that they name, from the folder of the running release.
     */
    public function visit(): void
    {
        $this->request('/up', 200);

        foreach (['/' => 'site/page', '/admin' => 'dashboard'] as $path => $screen) {
            $body = $this->request($path, 200, $this->component($screen));

            preg_match_all('~(?:href|src)="(?:'.preg_quote($this->address, '~').')?(/build/[^"]+)"~', $body, $files);
            $files[1] !== [] || fail("$path names no assets.");

            foreach (array_unique($files[1]) as $file) {
                str_starts_with($file, "/build/{$this->version()}/") || fail("$path names $file, which is not of this release.");
                $this->request($file, 200);
            }
        }
    }

    /**
     * The name of the screen, as Inertia writes it in the page.
     */
    private function component(string $name): string
    {
        return trim(json_encode(['component' => $name], JSON_THROW_ON_ERROR), '{}');
    }

    private function port(): int
    {
        return (int) (getenv('TRY_PORT') ?: 8899);
    }
}
