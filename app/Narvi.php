<?php

namespace App;

/**
 * This copy of Narvi: its version, and where its parts are.
 *
 * A release from an archive is one folder of several, releases/<version>/, and shares .env, storage/ and public/ with the others.
 * A git checkout is flat. public/index.php and the scripts of release/ load this file without Composer: it uses nothing else.
 */
final class Narvi
{
    /** The only place that holds the version. A release sets it together with the top entry of CHANGELOG.md. */
    public const string VERSION = '0.4.0-dev';

    /**
     * Whether this code came from the archive of a release.
     */
    public static function fromArchive(): bool
    {
        // The manifest first: only an archive has one, and open_basedir may not let a flat site look above itself.
        return is_file(dirname(__DIR__).'/manifest.json') && is_file(dirname(__DIR__, 3).'/current');
    }

    /**
     * The folder that holds .env, storage/ and public/.
     */
    public static function root(): string
    {
        return self::fromArchive() ? dirname(__DIR__, 3) : dirname(__DIR__);
    }

    /**
     * The folder of the assets, inside public/. Each release keeps its own, so an open tab still finds the old ones.
     */
    public static function buildDirectory(): string
    {
        return self::fromArchive() ? 'build/'.self::VERSION : 'build';
    }

    /**
     * The version and the kind of installation, for people.
     */
    public static function label(): string
    {
        return self::VERSION
            .(str_ends_with(self::VERSION, '-dev') ? ', development version' : '')
            .(self::fromArchive() ? '' : ', deployed with git');
    }
}
