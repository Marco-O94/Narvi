<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Modules\Publisher;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[Signature('narvi:modules:publish {--json : Print the result as JSON}')]
#[Description('Copy the primitive blocks and the pages of the modules into the repository, where the build sees them')]
class PublishModules extends Command
{
    private const string NEXT = 'Run php artisan narvi:verify, then npm run build, and commit the copies.';

    public function handle(Modules $modules): int
    {
        try {
            $modules->loadAll($this->laravel);
            $changes = (new Publisher(base_path(), $modules))->publish();
            $result = ['ok' => true, 'modules' => (object) $changes, 'next' => self::NEXT];
        } catch (Throwable $exception) {
            // Whatever goes wrong, an agent reading --json must get JSON.
            $changes = [];
            $result = ['ok' => false, 'error' => $exception->getMessage()];
        }

        if ($this->option('json')) {
            $this->output->writeln((string) json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), OutputInterface::OUTPUT_RAW);
        } elseif (isset($result['error'])) {
            $this->error($result['error']);
        } else {
            foreach ($changes as $module) {
                foreach ($module as $change => $files) {
                    foreach ($files as $file) {
                        $this->line($change === 'extra' ? "<fg=yellow>not in the module</> $file" : "<fg=green>$change</> $file");
                    }
                }
            }

            $this->info(array_filter(array_merge([], ...array_map(fn (array $module): array => [...$module['created'], ...$module['updated']], array_values($changes)))) === []
                ? 'The copies are up to date.'
                : self::NEXT);
        }

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
