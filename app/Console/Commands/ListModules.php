<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Modules\Publisher;
use Symfony\Component\Console\Output\OutputInterface;

#[Signature('narvi:modules {--json : Print the report as JSON}')]
#[Description('List the installed modules, what each adds, and what is wrong with them')]
class ListModules extends Command
{
    public function handle(Modules $modules): int
    {
        $packages = Modules::packages(base_path('vendor'));
        $changes = (new Publisher(base_path(), $modules))->publish(write: false);
        $composites = $modules->composites();
        $primitives = $modules->primitives();
        $problems = [];
        $list = [];

        foreach (array_unique([...array_keys($packages), ...$modules->names()]) as $name) {
            $claims = $packages[$name] ?? [];
            $registered = in_array($name, $modules->names(), true);

            if ($claims === []) {
                $problems[] = "\"$name\" adds to Narvi, but no installed package declares it in extra.narvi.module.";
            } elseif (count($claims) > 1) {
                $problems[] = "More than one package is named \"$name\": ".implode(', ', array_column($claims, 'package')).'. Remove all but one.';
            }

            if (! $registered) {
                $problems[] = "\"$name\" is installed but adds nothing. Check that Laravel discovers its service provider.";
            } elseif ($changes[$name]['created'] !== [] || $changes[$name]['updated'] !== []) {
                $problems[] = "The build has old copies of \"$name\", or none. Run php artisan narvi:modules:publish, then build.";
            }

            if (($changes[$name]['extra'] ?? []) !== []) {
                $problems[] = "\"$name\" does not have these files, which are where its copies go. Delete them if nothing uses them: ".implode(', ', $changes[$name]['extra']).'.';
            }

            $list[] = [
                'name' => $name,
                'package' => $claims[0]['package'] ?? null,
                'version' => $claims[0]['version'] ?? null,
                'blocks' => array_map(fn (string $directory): string => "$name/".basename($directory), [...$primitives[$name] ?? [], ...$composites[$name] ?? []]),
                'pages' => isset($modules->pages[$name]),
                'tools' => array_map(fn (string $tool): string => app($tool)->name(), $modules->tools[$name] ?? []),
                'navigation' => array_values($modules->navigation[$name] ?? []),
                'summaries' => array_keys($modules->summaries[$name] ?? []),
                'setup_steps' => array_keys($modules->setupSteps[$name] ?? []),
                'account_policy' => $modules->accountPolicy[$name] ?? null,
            ];
        }

        if ($this->option('json')) {
            $this->output->writeln((string) json_encode(['ok' => $problems === [], 'modules' => $list, 'problems' => $problems], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), OutputInterface::OUTPUT_RAW);

            return $problems === [] ? self::SUCCESS : self::FAILURE;
        }

        foreach ($list as $module) {
            $this->info("{$module['name']} ({$module['package']} {$module['version']})");

            foreach (['blocks' => $module['blocks'], 'tools' => $module['tools'], 'menu' => array_column($module['navigation'], 'title'), 'dashboard' => [...$module['summaries'], ...$module['setup_steps']], 'account policy' => array_filter([$module['account_policy']])] as $what => $items) {
                if ($items !== []) {
                    $this->line("  $what: ".implode(', ', $items));
                }
            }
        }

        if ($list === []) {
            $this->info('No modules are installed.');
        }

        foreach ($problems as $problem) {
            $this->warn($problem);
        }

        return $problems === [] ? self::SUCCESS : self::FAILURE;
    }
}
