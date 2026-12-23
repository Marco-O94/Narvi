<?php

namespace Tests\Feature\Updates;

use App\Narvi;
use App\Updates\Database;
use App\Updates\Health;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * What an update does to PostgreSQL, on a schema of its own: without RefreshDatabase, whose transaction would hide that of the
 * update.
 */
class DatabaseTest extends TestCase
{
    use FakesASite;

    private string $schema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schema = 'updates_'.bin2hex(random_bytes(6));
        DB::statement("create schema $this->schema");
        config(['database.connections.pgsql.search_path' => $this->schema]);
        DB::purge();
        Artisan::call('migrate', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        DB::statement("drop schema $this->schema cascade");
        DB::purge();

        parent::tearDown();
    }

    public function test_the_migrations_of_the_new_release_stay_when_the_site_is_in_order(): void
    {
        $this->migration('2099_01_01_000000_one', "Schema::create('extras', fn (\$table) => \$table->id());");

        ['ok' => $ok, 'message' => $message, 'output' => $output] = $this->prepare();

        $this->assertTrue($ok, $message);
        $this->assertStringContainsString('2099_01_01_000000_one', $output);
        $this->assertTrue(Schema::hasTable('extras'));
        $this->assertContains('2099_01_01_000000_one', app(Database::class)->migrations());
    }

    public function test_a_migration_that_fails_after_another_leaves_nothing(): void
    {
        $this->migration('2099_01_01_000000_one', "Schema::create('extras', fn (\$table) => \$table->id()); Schema::drop('media');");
        $this->migration('2099_01_01_000001_two', "DB::statement('select 1 / 0');");
        $before = $this->state();

        $this->assertStringContainsString('division by zero', $this->prepare(false)['message']);
        $this->assertSame($before, $this->state());
    }

    public function test_a_check_that_fails_only_with_the_new_release_undoes_the_migrations(): void
    {
        $this->migration('2099_01_01_000000_one', "DB::table('settings')->insert(['key' => 'site.header', 'value' => '[{\"type\":\"core/gone\"}]']);");
        $before = $this->state();

        $this->assertStringContainsString('header', $this->prepare(false)['message']);
        $this->assertSame($before, $this->state());
    }

    public function test_a_problem_of_before_does_not_stop_it(): void
    {
        DB::table('settings')->insert(['key' => 'site.header', 'value' => '[{"type":"core/gone"}]']);
        File::makeDirectory("$this->site/storage/app/blocks/mine/broken", 0755, true);

        $this->assertArrayHasKey('installed block mine/broken', app(Health::class)->problems());
        $this->assertTrue($this->prepare()['ok']);
    }

    public function test_an_error_that_a_migration_hides_does_not_pass_as_done(): void
    {
        $this->migration('2099_01_01_000000_one', "try { DB::connection()->getPdo()->exec('select 1 / 0'); } catch (Throwable) {}");
        $before = $this->state();

        $this->prepare(false);
        $this->assertSame($before, $this->state());
    }

    public function test_it_does_nothing_unless_an_update_waits_for_it(): void
    {
        $this->migration('2099_01_01_000000_one', "Schema::create('extras', fn (\$table) => \$table->id());");

        foreach ([null, ['step' => 'copy'], ['to' => '9.9.9'], ['back' => 'It failed.']] as $journal) {
            $this->assertStringContainsString('No update to this version', $this->prepare(false, $journal)['message']);
            $this->assertFalse(Schema::hasTable('extras'));
        }
    }

    public function test_it_waits_only_a_moment_for_a_table_that_somebody_uses(): void
    {
        $this->migration('2099_01_01_000000_one', "DB::statement(\"set local lock_timeout = '200ms'\"); Schema::drop('media');");
        config(['database.connections.other' => config('database.connections.pgsql')]);
        DB::connection('other')->beginTransaction();
        DB::connection('other')->table('media')->count();

        try {
            $this->assertStringContainsString('lock timeout', $this->prepare(false)['message']);
        } finally {
            DB::connection('other')->rollBack();
            DB::purge('other');
        }
    }

    public function test_a_copy_brings_back_the_rows_and_the_tables_of_before(): void
    {
        $database = app(Database::class);

        try {
            $database->dumper();
        } catch (RuntimeException $exception) {
            $this->markTestSkipped($exception->getMessage());
        }

        DB::table('settings')->insert(['key' => 'site.name', 'value' => '"Più \"bello\""']);
        DB::table('cache')->insert(['key' => 'one', 'value' => 'x', 'expiration' => 1]);
        DB::statement('create view names as select id, name from users');
        $before = $this->state();
        $file = "$this->site/copy.dump";
        $tables = $database->tables();

        $database->dump($file);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($file)), -4));

        // What a one-way release may do, also to tables that others point to.
        DB::table('settings')->delete();
        Schema::drop('auth_identities');
        Schema::table('pages', fn (Blueprint $table) => $table->dropColumn('title'));
        Schema::create('extras', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained();
        });
        Schema::table('users', fn (Blueprint $table) => $table->foreignId('extra_id')->nullable()->constrained());

        DB::statement('create view people as select id, extra_id from users');
        DB::statement('create materialized view counted as select count(*) from people');
        DB::statement('create or replace view names as select users.id, users.name from users left join extras on extras.user_id = users.id');

        $database->restore($file, $tables);

        $this->assertSame($before, $this->state());
        $this->assertSame('"Più \"bello\""', DB::table('settings')->where('key', 'site.name')->value('value'));
        $this->assertSame(0, DB::table('cache')->count());

        File::put($file, 'broken');
        $this->assertThrows(fn () => $database->restore($file, $tables), RuntimeException::class, 'pg_restore failed');
        $this->assertTrue(Schema::hasTable('settings'));
    }

    public function test_the_password_is_not_in_the_arguments(): void
    {
        $script = "$this->site/pg_dump";
        File::put($script, "#!/bin/sh\ncase \"\$*\" in *--version*) echo 'pg_dump (PostgreSQL) 99.0';; *) echo \"\$* | \$PGPASSWORD\" > $this->site/seen;; esac\n");
        File::put("$this->site/pg_restore", "#!/bin/sh\necho TABLE DATA\n");
        chmod($script, 0755);
        chmod("$this->site/pg_restore", 0755);
        config(['narvi.pg_dump' => $script]);

        app(Database::class)->dump("$this->site/copy.dump");
        [$arguments, $password] = explode(' | ', trim($this->read('seen')));

        $this->assertSame(DB::getConfig('password'), $password);
        $this->assertStringNotContainsString('password', $arguments);
        $this->assertStringContainsString("--schema=\"$this->schema\"", $arguments);
    }

    /**
     * Run the command of the new release as the engine does.
     *
     * @param  array<string, mixed>|null  $journal
     * @return array{ok: bool, message: string, output: string}
     */
    private function prepare(bool $ok = true, ?array $journal = []): array
    {
        $before = [];

        // The migrations below are of the new release: the old one does not know them.
        foreach (app(Health::class)->problems() as $where => $message) {
            $before += $where === 'check migrations' ? [] : [$where => $message];
        }

        $this->write('before.json', (string) json_encode((object) $before));
        $journal === null || $this->write('releases/.update/journal.json', (string) json_encode($journal + ['step' => 'prepare', 'to' => Narvi::VERSION, 'back' => null]));

        $output = new BufferedOutput;
        $this->assertSame($ok ? 0 : 1, $code = Artisan::call('narvi:update:prepare', ['before' => "$this->site/before.json"], $output), $text = $output->fetch());

        return json_decode($text, true);
    }

    private function migration(string $name, string $up): void
    {
        $this->write("migrations/$name.php", "<?php use Illuminate\Support\Facades\{DB, Schema}; return new class extends Illuminate\Database\Migrations\Migration { public function up(): void { $up } };");
        app('migrator')->path("$this->site/migrations");
    }

    /**
     * The tables with their columns, the settings and the migrations.
     *
     * @return array<string, mixed>
     */
    private function state(): array
    {
        $tables = app(Database::class)->tables();
        sort($tables);

        return [
            ...array_combine($tables, array_map(fn (string $table): array => [Schema::getColumnListing($table), count(Schema::getForeignKeys($table)), count(Schema::getIndexes($table))], $tables)),
            'views' => app(Database::class)->views(),
            'rows' => [DB::table('settings')->orderBy('key')->pluck('value', 'key')->all(), DB::table('migrations')->pluck('migration')->all()],
        ];
    }
}
