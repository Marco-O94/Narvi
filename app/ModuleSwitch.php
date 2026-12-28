<?php

namespace App;

use App\Models\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockLoader;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Modules\Modules;

/**
 * Turns an included module on or off for the site, from the panel or from the terminal. The next request, or the next command,
 * has or has not what it adds: this process goes on as it started. Its tables and its data stay, but for what it deletes itself with
 * Modules::turningOff().
 */
final readonly class ModuleSwitch
{
    public function __construct(private Modules $modules, private Installer $installer, private BlockRegistry $registry, private SiteFrame $frame) {}

    /**
     * @param  string  $module  one of Modules::$included
     *
     * @throws ValidationException when the module cannot be turned off now, or the cached routes or configuration cannot be removed, and then nothing changed
     */
    public function turn(string $module, bool $on): void
    {
        if (in_array($module, $this->modules->off, true) !== $on) {
            return;
        }

        if (! $on && ($reason = ($this->modules->staysOn[$module] ?? fn (): ?string => null)()) !== null) {
            throw ValidationException::withMessages(['module' => $reason]);
        }

        DB::transaction(function () use ($module, $on): void {
            $site = Site::current();
            $site->save(
                ['modules' => [...$site->modules, $module => $on]],
                "module “{$this->modules->included[$module]['title']}” turned ".($on ? 'on' : 'off'),
            );

            if (! $on && isset($this->modules->turningOff[$module])) {
                $this->modules->turningOff[$module]['delete']();
            }

            // "php artisan optimize" wrote the routes and the configuration of the modules that were on then.
            foreach (array_filter([app()->getCachedRoutesPath(), app()->getCachedConfigPath()], file_exists(...)) as $file) {
                if (! File::delete($file)) {
                    throw ValidationException::withMessages(['module' => __('The cache in :file cannot be deleted, so nothing was changed. Do it in the terminal, as the user that owns that file: :command', ['file' => $file, 'command' => "php artisan narvi:modules:turn $module ".($on ? 'on' : 'off')])]);
                }
            }
        });
    }

    /**
     * What loses a block when the module is turned off, drafts included: one of the module, one of the site that shows its data, or the
     * template of the module around a page.
     *
     * shortcut: it reads every page, once for each block that holds one of the module. Ask for it when the dialog opens when a
     * site has tens of thousands.
     *
     * @return list<string> as Installer::usages() names them: "page /about", "proposed version of page /about", "header" or "site/hero/block.json"
     */
    public function usages(string $module): array
    {
        $owners = [];
        $types = [
            ...isset($this->modules->blocks[$module]) ? ["$module/*"] : [],
            ...array_keys(array_filter($this->registry->blocks, fn (BlockDefinition $block): bool => str_starts_with($block->data->source ?? '', "$module/")
                && ! str_starts_with($block->type, "$module/"))),
        ];

        while (($type = array_pop($types)) !== null) {
            foreach (array_diff(array_unique(array_column($this->installer->usages($type), 'file')), $owners) as $owner) {
                $owners[] = $owner;

                // A page with a block that holds one of the module loses it too.
                if (str_ends_with($owner, '/'.BlockLoader::MANIFEST)) {
                    $types[] = dirname($owner);
                }
            }
        }

        // Its own template is around no page while it is off, so what loses something is the pages inside it, also when the site saved none.
        $owners = array_filter($owners, fn (string $owner): bool => ! str_starts_with($owner, "template $module/"));
        $isOwn = fn (string $name): bool => str_starts_with($name, "$module/");

        if (array_any(array_keys($this->modules->templates()), $isOwn)) {
            $pages = Page::query()->get(['id', 'path', 'layout'])->keyBy('id')->all();

            foreach (array_keys(array_filter($this->frame->templatesOf($pages), $isOwn)) as $id) {
                $owners[] = "page {$pages[$id]->path}";
            }
        }

        $owners = array_values(array_unique($owners));
        sort($owners);

        return $owners;
    }
}
