<?php

namespace App\Updates;

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * The database of the site during an update: what has run on it, its copy and the way back to that copy.
 */
final readonly class Database
{
    /** Where the packages of PostgreSQL put their programs. */
    private const array FOLDERS = [
        '/usr/lib/postgresql/*/bin',
        '/usr/pgsql-*/bin',
        '/usr/local/pgsql/bin',
        '/usr/local/bin',
        '/opt/homebrew/bin',
        '/opt/homebrew/opt/{libpq,postgresql}*/bin',
        '/usr/local/opt/{libpq,postgresql}*/bin',
        '/Applications/Postgres.app/Contents/Versions/*/bin',
    ];

    public function __construct(private Migrator $migrator) {}

    /**
     * Wait for the transaction of another narvi:update:prepare to end, and keep others out until this one does. A process that
     * was killed leaves its transaction open until PostgreSQL notices.
     */
    public static function lock(string $timeout): void
    {
        DB::statement("set local lock_timeout = '$timeout'");
        DB::select("select pg_advisory_xact_lock(hashtext('narvi:update'))");
    }

    /**
     * The migrations that have run, once no other process can be running one.
     *
     * @return list<string>
     */
    public function migrations(): array
    {
        return DB::transaction(function (): array {
            self::lock('10min');

            return $this->migrator->repositoryExists() ? array_values($this->migrator->getRepository()->getRan()) : [];
        });
    }

    public function version(): int
    {
        return intdiv((int) DB::scalar('show server_version_num'), 10000);
    }

    public function size(): int
    {
        return (int) DB::scalar('select pg_database_size(current_database())');
    }

    /**
     * The tables of the site.
     *
     * @return list<string>
     */
    public function tables(): array
    {
        return array_column(Schema::getTables($this->schema()), 'name');
    }

    /**
     * The views and the materialized views of the site, without those of an extension.
     *
     * @return array<string, 'view'|'materialized view'> what each is, by name
     */
    public function views(): array
    {
        /** @var array<string, 'view'|'materialized view'> */
        return array_column(DB::select(<<<'SQL'
            select c.relname as name, case c.relkind when 'm' then 'materialized view' else 'view' end as kind
            from pg_class c join pg_namespace n on n.oid = c.relnamespace
            where n.nspname = current_schema() and c.relkind in ('v', 'm')
                and not exists (select from pg_depend d where d.classid = 'pg_class'::regclass and d.objid = c.oid and d.deptype = 'e')
            SQL), 'kind', 'name');
    }

    /**
     * The pg_dump that can copy this database: at least as new as the server, or it refuses.
     *
     * @throws RuntimeException when there is none
     */
    public function dumper(): string
    {
        $server = $this->version();
        $chosen = config('narvi.pg_dump');
        $found = [];

        $paths = filled($chosen) ? [$chosen] : [
            (new ExecutableFinder)->find('pg_dump'),
            ...array_map(fn (string $folder): string => "$folder/pg_dump", array_merge(...array_map(fn (string $folders): array => glob($folders, GLOB_BRACE) ?: [], self::FOLDERS))),
        ];

        foreach (array_unique(array_filter($paths)) as $path) {
            if (is_executable($path) && is_executable(dirname($path).'/pg_restore')
                && preg_match('/ (\d+)[.\d]*/', rescue(fn (): string => Process::run([$path, '--version'])->output(), '', false), $version) === 1) {
                $found[$path] = (int) $version[1];
            }
        }

        $able = array_filter($found, fn (int $version): bool => $version >= $server);
        asort($able);

        return array_key_first($able) ?? throw new RuntimeException($found === []
            ? __('pg_dump and pg_restore were not found on this server.')
            : __('pg_dump is of PostgreSQL :found, older than the server, which is :server.', ['found' => max($found), 'server' => $server]));
    }

    /**
     * Copy the database to a file. Sessions and the cache are left out: whoever restores it signs in again.
     */
    public function dump(string $file): void
    {
        $dumper = $this->dumper();
        $schema = $this->schema();
        $quoted = '"'.str_replace('"', '""', $schema).'"';

        // The file is made before pg_dump writes to it, so that nobody else can read it meanwhile.
        touch($file) && chmod($file, 0600) || throw new RuntimeException("Could not write $file.");

        $this->process([
            $dumper, '--format=custom', '--no-owner', '--no-acl', '--lock-wait-timeout=60s', "--schema=$quoted",
            ...array_map(fn (string $table): string => "--exclude-table-data=$quoted.$table", ['cache', 'cache_locks', 'sessions']),
            "--file=$file",
        ]);

        $content = $this->process([dirname($dumper).'/pg_restore', '--list', $file]);
        str_contains($content, 'TABLE DATA') || throw new RuntimeException('The copy of the database is empty.');
    }

    /**
     * Put the database back as it was at the copy.
     *
     * @param  list<string>  $tables  those there were at the copy
     */
    public function restore(string $file, array $tables): void
    {
        $dumper = $this->dumper();
        $schema = $this->schema();
        $quote = DB::connection()->getQueryGrammar()->wrap(...);

        // pg_restore drops only what it knows. A table, a view or a foreign key made since would stop it. The copy has all the
        // views of before, and one of those may read a new table now.
        DB::transaction(function () use ($schema, $tables, $quote): void {
            self::lock('1min');

            foreach ($this->views() as $view => $kind) {
                // One may have gone with another that it was made from.
                DB::statement("drop $kind if exists {$quote("$schema.$view")} cascade");
            }

            foreach ($this->tables() as $table) {
                foreach (Schema::getForeignKeys("$schema.$table") as $key) {
                    DB::statement("alter table {$quote("$schema.$table")} drop constraint {$quote($key['name'])}");
                }
            }

            foreach (array_diff($this->tables(), $tables) as $table) {
                DB::statement("drop table {$quote("$schema.$table")}");
            }
        });

        // Since PostgreSQL 17 pg_restore sets an option that older servers do not have. It goes on after that error, but not
        // in a single transaction.
        $isTooNew = $this->version() < 17 && preg_match('/ (\d+)/', $this->process([$dumper, '--version']), $version) === 1 && (int) $version[1] >= 17;

        $result = Process::env($this->environment())->forever()->run([
            dirname($dumper).'/pg_restore', '--clean', '--if-exists', '--no-owner', '--no-acl', "--schema=$schema",
            ...$isTooNew ? [] : ['--single-transaction', '--exit-on-error'],
            '--dbname='.$this->environment()['PGDATABASE'], $file,
        ]);

        $errors = array_values(array_filter(explode("\n", $result->errorOutput()), fn (string $line): bool => str_contains($line, ' error: ')));

        if ($result->failed() && ! ($isTooNew && count($errors) === 1 && str_contains($errors[0], 'transaction_timeout'))) {
            throw new RuntimeException('pg_restore failed: '.trim($result->errorOutput()));
        }
    }

    /**
     * The command with which a person restores a copy.
     */
    public function restoreCommand(string $file): string
    {
        ['PGHOST' => $host, 'PGPORT' => $port, 'PGUSER' => $user, 'PGDATABASE' => $name] = $this->environment();

        return "pg_restore --clean --if-exists --no-owner --no-acl --schema={$this->schema()} --host=$host --port=$port --username=$user --dbname=$name $file";
    }

    private function schema(): string
    {
        return (string) DB::scalar('select current_schema()');
    }

    /**
     * @param  list<string>  $command
     */
    private function process(array $command): string
    {
        $result = Process::env($this->environment())->forever()->run($command);

        return $result->successful()
            ? $result->output()
            : throw new RuntimeException(basename($command[0]).' failed: '.trim($result->errorOutput() ?: $result->output()));
    }

    /**
     * How the programs of PostgreSQL connect. In the environment, because everybody on the server can read the arguments.
     *
     * @return array<string, string>
     */
    private function environment(): array
    {
        $config = DB::connection()->getConfig();

        // Their messages are read above, and would otherwise be in the language of the server.
        return ['LC_ALL' => 'C'] + array_map(fn (mixed $value): string => (string) Arr::first(Arr::wrap($value)), array_filter([
            'PGHOST' => $config['host'] ?? null,
            'PGPORT' => $config['port'] ?? null,
            'PGDATABASE' => $config['database'] ?? null,
            'PGUSER' => $config['username'] ?? null,
            'PGPASSWORD' => $config['password'] ?? null,
            'PGSSLMODE' => $config['sslmode'] ?? null,
            'PGSSLROOTCERT' => $config['sslrootcert'] ?? null,
            'PGSSLCERT' => $config['sslcert'] ?? null,
            'PGSSLKEY' => $config['sslkey'] ?? null,
        ], filled(...))) + ['PGHOST' => '', 'PGPORT' => '5432', 'PGDATABASE' => '', 'PGUSER' => ''];
    }
}
