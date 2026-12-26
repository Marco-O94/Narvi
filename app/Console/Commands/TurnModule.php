<?php

namespace App\Console\Commands;

use App\ModuleSwitch;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Narvi\Core\Modules\Modules;

#[Signature('narvi:modules:turn
    {module : The name of the module, as narvi:modules gives it}
    {state : on or off}
    {--force : Turn it off also when pages use its blocks}')]
#[Description('Turn an included module on or off. Its tables and its data stay')]
class TurnModule extends Command
{
    public function handle(Modules $modules, ModuleSwitch $switch): int
    {
        $module = (string) $this->argument('module');
        $state = (string) $this->argument('state');

        if (! in_array($state, ['on', 'off'], true)) {
            $this->error("\"$state\" is not a state. Use on or off.");

            return self::FAILURE;
        }

        if (! isset($modules->included[$module])) {
            $this->error("No module \"$module\" can be turned on or off. These can: ".(implode(', ', array_keys($modules->included)) ?: 'none').'.');

            return self::FAILURE;
        }

        // Before the lists: they read as if the module were turned off.
        if ($state === 'off' && ($reason = ($modules->staysOn[$module] ?? fn (): ?string => null)()) !== null) {
            $this->error($reason);

            return self::FAILURE;
        }

        $says = $state === 'off' ? $modules->turningOff[$module]['says'] ?? [] : [];

        foreach (['deleted' => 'Deleted for good:', 'stays' => 'Stays, and is there again when you turn it back on:', 'notes' => 'While it is off:'] as $list => $heading) {
            if (($says[$list] ?? []) !== []) {
                $this->line($heading);

                foreach ($says[$list] as $item) {
                    $this->line("- $item");
                }
            }
        }

        $usages = $state === 'off' && ! $this->option('force') ? $switch->usages($module) : [];

        if ($usages !== []) {
            $this->warn('These use its blocks or its data, drafts included: '.implode(', ', $usages).'. Visitors would no longer see those blocks. The pages keep them, and they come back with the module.');

            if (! $this->confirm('Turn it off?')) {
                $this->line('Nothing was changed. Without a terminal to ask, add --force.');

                return self::FAILURE;
            }
        }

        try {
            $switch->turn($module, $state === 'on');
        } catch (ValidationException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("\"$module\" is $state.");

        return self::SUCCESS;
    }
}
