<?php

namespace App\Console\Commands;

use App\LiveData;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Narvi\Core\Blocks\Verifier;
use Narvi\Core\Modules\Modules;
use Symfony\Component\Console\Output\OutputInterface;

#[Signature('narvi:verify
    {directory=blocks : Directory holding the blocks, as namespace/name}
    {--json : Print the report as JSON}
    {--no-execute : Skip the checks that run component code (types, render, accessibility), and without Node also those that parse it}')]
#[Description('Check every block of the site, and the composites and markup blocks of its modules, against the block contract')]
class VerifyBlocks extends Command
{
    public function handle(Modules $modules): int
    {
        $modules->loadAll($this->laravel);
        $directory = (string) $this->argument('directory');
        $directory = preg_match('~^(/|[a-z]:[\\\\/])~i', $directory) === 1 ? $directory : base_path($directory);

        $report = (new Verifier(base_path()))->verify(
            $directory,
            ! $this->option('no-execute'),
            composites: realpath($directory) === realpath(base_path('blocks')) ? array_merge([], ...array_values(array_filter($modules->composites()))) : [],
            sources: [...array_keys(LiveData::SOURCES), ...$modules->sourceNames()],
        );

        if ($this->option('json')) {
            // Raw: the console would otherwise read "<...>" in the report as a style tag and drop it.
            $this->output->writeln((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), OutputInterface::OUTPUT_RAW);

            return $report->passed() ? self::SUCCESS : self::FAILURE;
        }

        foreach ($report->violations as $violation) {
            $this->line("<fg=red>$violation->file</> $violation->path <fg=yellow>[$violation->rule]</>");
            $this->line('  '.$violation->message.($violation->found === null ? '' : ' Found: '.json_encode($violation->found, JSON_UNESCAPED_SLASHES)));
        }

        foreach ($report->skipped as $skipped) {
            $this->warn('Skipped. '.$skipped);
        }

        $blocks = count($report->blocks);

        if (! $report->passed()) {
            $this->error(count($report->violations)." violation(s) in $blocks block(s).");

            return self::FAILURE;
        }

        $this->info($blocks === 0 ? 'No blocks found.' : "$blocks block(s) verified.");

        return self::SUCCESS;
    }
}
