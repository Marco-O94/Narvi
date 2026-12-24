<?php

namespace App\Console\Commands;

use App\Models\Redirect;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Narvi\Core\Blocks\Violation;
use RuntimeException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[Signature('narvi:redirects:import
    {file : A CSV file with the columns from and to. In "to" write the path of a page, or 410 for an address that is gone for good}
    {--dry-run : Check every row and write nothing}
    {--json : Print the result as JSON}')]
#[Description('Add the redirects of an old site from a CSV file: all of them, or none when a row is wrong')]
class ImportRedirects extends Command
{
    private const array COLUMNS = ['path' => 'from', 'target' => 'to', 'gone' => 'to'];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        try {
            [$rows, $violations] = $this->rows();

            foreach ($violations === [] ? Redirect::import($rows, $dryRun) : [] as $row => $errors) {
                foreach ($errors as $field => $message) {
                    $violations[] = self::violation("/$row/".self::COLUMNS[$field], $message, $rows[$row][$field] ?? null);
                }
            }

            $result = $violations === []
                ? ['ok' => true, 'dry_run' => $dryRun, 'added' => count($rows)]
                : ['ok' => false, 'dry_run' => $dryRun, 'violations' => $violations];
        } catch (Throwable $exception) {
            // Whatever goes wrong, an agent reading --json must get JSON.
            $result = ['ok' => false, 'error' => $exception instanceof QueryException
                ? $exception->getPrevious()?->getMessage().' Run "php artisan narvi:doctor" to see what the site needs.'
                : $exception->getMessage()];
        }

        if ($this->option('json')) {
            // Raw: the console would otherwise read "<...>" in the result as a style tag and drop it.
            $this->output->writeln((string) json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), OutputInterface::OUTPUT_RAW);
        } elseif ($result['ok']) {
            $this->info(($dryRun ? 'Redirects that would be added: ' : 'Redirects added: ').$result['added'].'.');
        } else {
            foreach ($result['violations'] ?? [] as $violation) {
                $this->line(OutputFormatter::escape("Row $violation->path: $violation->message".($violation->found === null ? '' : ' Found: '.json_encode($violation->found, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE))));
            }

            $this->error(OutputFormatter::escape($result['error'] ?? 'Nothing was added. Fix these rows and run it again.'));
        }

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array{array<int, array<string, mixed>>, list<Violation>} what Redirect::import() takes, by the number of the row that a spreadsheet shows
     */
    private function rows(): array
    {
        $file = $this->argument('file');
        $stream = is_file($file) ? @fopen($file, 'r') : false;
        $stream ?: throw new RuntimeException("The file [$file] cannot be read.");

        // Excel starts a file with a mark, and separates the columns with ";" where the comma is for decimals.
        $header = preg_replace('/^\xEF\xBB\xBF/', '', (string) fgets($stream));
        $separator = str_contains((string) $header, ';') ? ';' : ',';

        if (array_map(fn (?string $name): string => strtolower(trim((string) $name)), str_getcsv((string) $header, $separator, escape: '')) !== ['from', 'to']) {
            throw new RuntimeException('The first row must name the two columns: from,to');
        }

        $rows = [];
        $violations = [];

        for ($number = 2; ($cells = fgetcsv($stream, separator: $separator, escape: '')) !== false; $number++) {
            if ($cells === [null]) {
                continue;
            }

            if (count($cells) !== 2) {
                $violations[] = self::violation("/$number", 'A row must have two columns, from and to. Put quotes around a path that holds the separator.', $cells);

                continue;
            }

            [$from, $to] = array_map(fn (?string $cell): string => trim((string) $cell), $cells);
            $rows[$number] = ['path' => $from, ...($to === '410' ? ['gone' => true] : ['target' => $to === '' ? null : $to])];
        }

        return [$rows, $violations];
    }

    private static function violation(string $path, string $message, mixed $found): Violation
    {
        return new Violation('redirects', $path, 'argument', $message, $found);
    }
}
