<?php

namespace App\Console\Commands;

use App\Models\Page;
use App\Site;
use App\StarterSite;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Narvi\Core\Blocks\Violation;
use RuntimeException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[Signature('narvi:starter
    {--dry-run : Check everything and write nothing}
    {--force : Run also when the site has pages. What exists is kept, never replaced}
    {--language= : One of the other languages of the site, such as en: creates its header, its footer and its pages, at /en and under it, each tied to the page of the site at the same path. The texts are in English}
    {--json : Print the result as JSON}')]
#[Description('Create a header, a footer and three draft pages to start a site from')]
class Starter extends Command
{
    private const string NEXT = 'Replace the text of the pages with your own, then publish them. Until then the links of the header and the footer lead to pages that visitors cannot open.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        try {
            // The pages in the language of the site are stored without one.
            $language = $this->option('language') === Site::current()->language ? null : $this->option('language');

            // A site that adds a language has pages already.
            if (! $this->option('force') && Page::query()->when($language !== null, fn (Builder $pages) => $pages->where('language', $language))->exists()) {
                throw new RuntimeException('The site already has pages. Use --force to add what is missing: what exists is kept.');
            }

            // Here and not a parameter of handle(): it reads the blocks, which asks the database when one of them waits for an approval.
            $created = $this->laravel->make(StarterSite::class)->create($dryRun, $language);
            $result = ['ok' => $created['violations'] === [], 'dry_run' => $dryRun, ...$created];
        } catch (Throwable $exception) {
            // Whatever goes wrong, an agent reading --json must get JSON.
            $result = ['ok' => false, 'error' => $exception instanceof QueryException
                ? $exception->getPrevious()?->getMessage().' Run "php artisan narvi:doctor" to see what the site needs.'
                : $exception->getMessage()];
        }

        if ($this->option('json')) {
            // Raw: the console would otherwise read "<...>" in the result as a style tag and drop it.
            $this->output->writeln((string) json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), OutputInterface::OUTPUT_RAW);
        } elseif (isset($result['error'])) {
            $this->error(OutputFormatter::escape($result['error']));
        } else {
            $this->describe($result['created'], $result['kept'], $result['violations'], $dryRun);
        }

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  list<string>  $created
     * @param  list<string>  $kept
     * @param  list<Violation>  $violations
     */
    private function describe(array $created, array $kept, array $violations, bool $dryRun): void
    {
        foreach ($violations as $violation) {
            $this->error(OutputFormatter::escape("$violation->file $violation->path [$violation->rule] $violation->message".($violation->found === null ? '' : ' Found: '.json_encode($violation->found, JSON_UNESCAPED_SLASHES))));
        }

        foreach ($created as $part) {
            $this->line(($dryRun ? 'Would create' : 'Created')." $part");
        }

        foreach ($kept as $part) {
            $this->line("Kept $part, which the site already has");
        }

        if ($created !== [] && ! $dryRun) {
            $this->info(self::NEXT);
        }
    }
}
