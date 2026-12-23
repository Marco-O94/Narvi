<?php

namespace App\Updates;

use RuntimeException;

/**
 * The site that an update works on: this one, except in a test.
 */
final readonly class Installation
{
    /** The launchers accept the same names in the file "current". */
    public const string VERSION_PATTERN = '/\A\d+\.\d+\.\d+(-[0-9a-z.]+)?\z/';

    public function __construct(
        public string $root,
        public string $version,
        public bool $fromArchive,
    ) {}

    /**
     * What NARVI_UPDATES allows. A word that is not known only notifies: it was not a request to replace code.
     *
     * @return 'on'|'notify'|'off'
     */
    public function mode(): string
    {
        return match (config('narvi.updates')) {
            'off', false => 'off',
            'on', true, null, '' => $this->fromArchive ? 'on' : 'notify',
            default => 'notify',
        };
    }

    /**
     * The release that visitors and commands get.
     */
    public function current(): string
    {
        return trim((string) @file_get_contents("$this->root/current"));
    }

    /**
     * A file of the engine that decides what replaces code: its lock, its journal, the archive. Beside the releases and not in
     * storage/, where the web server may write also on a site whose code belongs to another user.
     */
    public function engine(string $file = ''): string
    {
        return rtrim("$this->root/releases/.update/$file", '/');
    }

    /**
     * Whether this process may update the site. Root can write everywhere, and would leave files that the site cannot change.
     */
    public function isOwn(): bool
    {
        return ! function_exists('posix_geteuid') || posix_geteuid() === @fileowner("$this->root/current");
    }

    /**
     * Replace a file in one move: after a crash or on a full disk it holds the old content or the new one, never a part.
     */
    public static function replace(string $path, string $content, int $mode = 0644): void
    {
        // Another process may replace the same file now. "x" refuses a link that somebody put there.
        $new = $path.'.'.bin2hex(random_bytes(6)).'.tmp';
        $file = @fopen($new, 'x');
        $written = $file !== false && @chmod($new, $mode) && @fwrite($file, $content) === strlen($content) && @fflush($file) && @fsync($file);

        if ($file !== false) {
            fclose($file);
        }

        if (! $written || ! @rename($new, $path)) {
            @unlink($new);

            throw new RuntimeException("Could not write $path.");
        }
    }
}
