<?php

namespace App\Console\Commands;

use App\Mcp\Tools\NarviTool;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Modules\Publisher;
use Symfony\Component\Console\Output\OutputInterface;

#[Signature('narvi:modules {--json : Print the report as JSON}')]
#[Description('List the modules, which are on, what each adds, and what is wrong with them')]
class ListModules extends Command
{
    public function handle(Modules $modules): int
    {
        $states = array_column($modules->all(), null, 'name');
        $modules->loadAll($this->laravel);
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

            foreach ($modules->tools[$name] ?? [] as $tool) {
                if (! is_subclass_of($tool, NarviTool::class)) {
                    $problems[] = "The tool $tool of \"$name\" does not extend ".NarviTool::class.', so it would change the public site also where only a person may.';
                }
            }

            foreach (['measurement' => array_column($modules->measurement[$name] ?? [], 'adapter'), 'integration' => $modules->integrations[$name] ?? []] as $kind => $adapters) {
                foreach ($adapters as $adapter) {
                    try {
                        $schema = app($adapter)->schema();
                    } catch (QueryException) {
                        // The build of a release has no database, and a schema may read the site: the tests check it.
                        continue;
                    }

                    foreach ((new SchemaValidator)->check(json_decode((string) json_encode($schema)), SchemaValidator::SCHEMA_PREFIX.'props.json', $adapter) as $violation) {
                        $problems[] = "The schema of the $kind $adapter of \"$name\" is not valid. At \"$violation->path\": $violation->message";
                    }
                }
            }

            $list[] = [
                'name' => $name,
                'package' => $claims[0]['package'] ?? null,
                'version' => $claims[0]['version'] ?? null,
                'title' => $states[$name]['title'] ?? null,
                'on' => $states[$name]['on'] ?? false,
                'switchable' => $states[$name]['switchable'] ?? false,
                'blocks' => array_map(fn (string $directory): string => "$name/".basename($directory), [...$primitives[$name] ?? [], ...$composites[$name] ?? []]),
                'pages' => isset($modules->pages[$name]),
                'page_templates' => array_keys($modules->pageTemplates[$name] ?? []),
                'tools' => array_map(fn (string $tool): string => app($tool)->name(), $modules->tools[$name] ?? []),
                'navigation' => array_values($modules->navigation[$name] ?? []),
                'summaries' => array_keys($modules->summaries[$name] ?? []),
                'setup_steps' => array_keys($modules->setupSteps[$name] ?? []),
                'dashboard_lists' => array_keys($modules->dashboardLists[$name] ?? []),
                'account_policy' => $modules->accountPolicy[$name] ?? null,
                'consent_policy' => $modules->consentPolicy[$name] ?? null,
                'structured_data' => isset($modules->structuredData[$name]),
                'head' => isset($modules->head[$name]),
                'starter_pages' => array_keys($modules->starterPages[$name] ?? []),
                'sources' => array_keys($modules->sources[$name] ?? []),
                'page_tab' => isset($modules->pageTabs[$name]),
                'sitemap' => isset($modules->sitemap[$name]),
                'measurement' => array_keys($modules->measurement[$name] ?? []),
                'integrations' => array_keys($modules->integrations[$name] ?? []),
            ];
        }

        if ($this->option('json')) {
            $this->output->writeln((string) json_encode(['ok' => $problems === [], 'modules' => $list, 'problems' => $problems], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), OutputInterface::OUTPUT_RAW);

            return $problems === [] ? self::SUCCESS : self::FAILURE;
        }

        foreach ($list as $module) {
            $this->info("{$module['name']} ({$module['package']} {$module['version']}): ".($module['on'] ? 'on' : 'off'));

            foreach (['blocks' => $module['blocks'], 'tools' => $module['tools'], 'sources' => $module['sources'], 'measurement' => $module['measurement'], 'integrations' => $module['integrations'], 'menu' => array_column($module['navigation'], 'title'), 'dashboard' => [...$module['summaries'], ...$module['setup_steps'], ...$module['dashboard_lists']], 'account policy' => array_filter([$module['account_policy']]), 'consent policy' => array_filter([$module['consent_policy']])] as $what => $items) {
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
