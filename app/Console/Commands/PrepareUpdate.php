<?php

namespace App\Console\Commands;

use App\Narvi;
use App\Updates\Database;
use App\Updates\Health;
use App\Updates\Installation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Hidden;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Run by the engine of the version before this one, from the folder of this one. Its name, its argument and the last line that it
 * prints cannot change: an older version reads them.
 */
#[Signature('narvi:update:prepare
    {before : A JSON file with what App\Updates\Health found wrong under the old version}')]
#[Description('Change the database for this version and check the site, or change nothing. narvi:update runs it')]
#[Hidden]
class PrepareUpdate extends Command
{
    public function handle(Health $health, Installation $site): int
    {
        $output = '';

        try {
            $before = json_decode((string) file_get_contents((string) $this->argument('before')), true, flags: JSON_THROW_ON_ERROR);

            DB::transaction(function () use ($health, $site, $before, &$output): void {
                // A query of an open request could hold a migration for ever.
                Database::lock('15s');
                $this->refuseUnlessExpected($site);

                if (Artisan::call('migrate', ['--force' => true]) !== 0) {
                    throw new RuntimeException('The migrations failed: '.Artisan::output());
                }

                $output = trim(Artisan::output());
                $new = array_diff_key($health->problems(), $before);

                if ($new !== []) {
                    throw new RuntimeException(implode(' ', array_map(
                        fn (string $where): string => "$where: $new[$where]",
                        array_slice(array_keys($new), 0, 20),
                    )).(count($new) > 20 ? ' And '.(count($new) - 20).' more.' : ''));
                }

                // A check may have hidden an error of the database. PostgreSQL would then answer to the commit by undoing all.
                DB::select('select 1');
            });

            return $this->answer(true, 'The site is ready for Narvi '.Narvi::VERSION.'.', $output);
        } catch (Throwable $exception) {
            report($exception);

            return $this->answer(false, $exception->getMessage(), $output);
        }
    }

    /**
     * The engine may have died, and another process may already be undoing its update.
     */
    private function refuseUnlessExpected(Installation $site): void
    {
        $journal = json_decode((string) @file_get_contents($site->engine('journal.json')), true);

        if (($journal['step'] ?? null) !== 'prepare' || $journal['to'] !== Narvi::VERSION || $journal['back'] !== null) {
            throw new RuntimeException('No update to this version is waiting for this command. Run "php artisan narvi:update".');
        }
    }

    private function answer(bool $ok, string $message, string $output): int
    {
        $this->output->writeln((string) json_encode(
            ['ok' => $ok, 'message' => $message, 'output' => $output],
            JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
        ), OutputInterface::OUTPUT_RAW);

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
