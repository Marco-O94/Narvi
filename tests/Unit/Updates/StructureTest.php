<?php

namespace Tests\Unit\Updates;

use Illuminate\Support\Facades\File;
use SplFileInfo;
use Tests\TestCase;

/**
 * Rules that hold the update together and that a change elsewhere can break without noticing.
 */
class StructureTest extends TestCase
{
    public function test_every_migration_can_be_undone_with_the_transaction_of_an_update(): void
    {
        $migrations = [...File::glob(database_path('migrations/*.php')), ...File::glob(base_path('modules/*/database/migrations/*.php'))];
        $this->assertNotEmpty($migrations);

        foreach ($migrations as $file) {
            $this->assertTrue((require $file)->withinTransaction, "$file must stay in its transaction.");
            $this->assertStringNotContainsStringIgnoringCase('concurrently', File::get($file), "PostgreSQL refuses CONCURRENTLY in the transaction of an update: $file");
            $this->assertDoesNotMatchRegularExpression('/create\s+(or\s+replace\s+)?(type|domain|sequence|function|procedure|aggregate|extension|schema)\b/i', File::get($file), "App\Updates\Database::restore() would leave it behind: $file");
        }
    }

    public function test_only_the_engine_touches_the_releases_and_the_file_that_names_one(): void
    {
        $this->assertSame(
            ['app/Narvi.php', 'app/Updates/Installation.php', 'app/Updates/Manifest.php', 'app/Updates/Preflight.php', 'app/Updates/Updater.php'],
            $this->filesWith('~releases/|/current\b~', without: '~github\.com/~'),
        );
        // Of those, only the engine writes.
        $this->assertSame(['app/Updates/Index.php', 'app/Updates/Updater.php'], $this->filesWith('~Installation::replace\(~'));
        $this->assertSame([], array_filter(
            ['app/Narvi.php', 'app/Updates/Manifest.php', 'app/Updates/Preflight.php'],
            fn (string $file): bool => preg_match('~\b(file_put_contents|fopen|rename|unlink|copy|rmdir|touch|File::\w+)\(~', File::get(base_path($file))) === 1,
        ));
    }

    public function test_only_the_command_line_starts_an_update(): void
    {
        $this->assertSame(['app/Console/Commands/Update.php'], $this->filesWith('~(updater|updater\)|Updater::class\)|Updater)->run\(~i'));
        // The description of get_updates may tell an agent what an administrator runs.
        $this->assertSame([], array_filter($this->filesWith('~narvi:update|Updater|Updates.Status~', without: '~^#\[Description\(~'), fn (string $file): bool => str_starts_with($file, 'app/Mcp/')));
        // The panel leaves a request, and nothing else.
        $this->assertSame(['app/Http/Controllers/Admin/UpdateController.php', 'app/Updates/Updater.php'], $this->filesWith('~updater->request\(|function request\(string \$version~i'));
    }

    public function test_the_address_and_the_keys_of_the_releases_are_constants(): void
    {
        $this->assertStringContainsString("private const string SOURCE = 'https://github.com/Marco-O94/Narvi/releases';", File::get(app_path('Updates/Index.php')));
        $this->assertSame(['updates', 'pg_dump'], array_keys(config('narvi')));
        $this->assertSame([], array_filter($this->filesWith('~new ReleaseKeys\(~')));

        foreach (['Index', 'ReleaseKeys', 'Updater'] as $class) {
            $this->assertDoesNotMatchRegularExpression('~\benv\(|config\([\'"]narvi|Setting::~', File::get(app_path("Updates/$class.php")));
        }
    }

    /**
     * @return list<string>
     */
    private function filesWith(string $pattern, ?string $without = null): array
    {
        $files = array_filter(
            [...File::allFiles(app_path()), ...File::allFiles(base_path('src')), ...File::allFiles(base_path('modules')), ...File::allFiles(base_path('routes'))],
            fn (SplFileInfo $file): bool => $file->getExtension() === 'php' && array_any(
                explode("\n", File::get($file->getPathname())),
                fn (string $line): bool => preg_match('~^\s*(\*|//|/\*)~', $line) !== 1 && preg_match($pattern, $line) === 1 && ($without === null || preg_match($without, $line) !== 1),
            ),
        );

        return array_values(array_map(fn (SplFileInfo $file): string => substr($file->getPathname(), strlen(base_path()) + 1), $files));
    }
}
