<?php

namespace App\Console\Commands;

use App\Installation\Check;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;

trait ReportsChecks
{
    /**
     * @param  list<Check>  $checks
     */
    private function report(array $checks): int
    {
        $ok = ! array_any($checks, fn (Check $check): bool => $check->status === 'failed');

        if ($this->option('json')) {
            // Raw: the console would otherwise read "<...>" in the report as a style tag and drop it.
            $this->output->writeln((string) json_encode(['ok' => $ok, 'checks' => $checks], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), OutputInterface::OUTPUT_RAW);

            return $ok ? self::SUCCESS : self::FAILURE;
        }

        foreach ($checks as $check) {
            $color = ['ok' => 'green', 'warning' => 'yellow', 'failed' => 'red', 'skipped' => 'yellow'][$check->status];

            $this->line("<fg=$color>".str_pad($check->status, 7)."</> $check->name: ".OutputFormatter::escape($check->message));

            if ($check->fix !== null) {
                $this->line('        Fix: '.OutputFormatter::escape($check->fix));
            }
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
