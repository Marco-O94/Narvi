<?php

namespace Narvi\Core\Modules;

use Closure;
use Illuminate\Container\Attributes\Singleton;
use InvalidArgumentException;
use Laravel\Mcp\Server\Tool;
use LogicException;

/**
 * What the installed modules add to Narvi. A module calls these methods from the boot() of its service provider,
 * with the name it declares in its composer.json.
 *
 * An attribute and not a binding in a provider: the providers of packages are registered before those of the application.
 */
#[Singleton]
final class Modules
{
    /** @var array<string, string> by module, the directory that holds <module>/<block>/ */
    public private(set) array $blocks = [];

    /** @var array<string, string> by module, the directory of its Inertia pages */
    public private(set) array $pages = [];

    /** @var array<string, list<class-string<Tool>>> */
    public private(set) array $tools = [];

    /** @var array<string, array<string, array{title: string, route: string, gate: string|null}>> by module and route */
    public private(set) array $navigation = [];

    /** @var array<string, array<string, array{title: string, route: string, value: Closure(): array{total: int, detail: string}}>> by module and title */
    public private(set) array $summaries = [];

    /** @var array<string, array<string, array{label: string, route: string, done: Closure(): bool}>> by module and label */
    public private(set) array $setupSteps = [];

    /** @var array<string, class-string<AccountPolicy>> at most one */
    public private(set) array $accountPolicy = [];

    /**
     * Add the blocks in $directory/<module>/<block>/. No other source can install a block in the namespace <module>.
     */
    public function blocks(string $module, string $directory): void
    {
        $this->refuseUnless(! isset($this->blocks[$this->name($module)]), $module, 'a directory of blocks');
        $this->blocks[$module] = $directory;
    }

    /**
     * Add Inertia pages: $directory/<page>.tsx is rendered as "modules/<module>/<page>" once published.
     */
    public function pages(string $module, string $directory): void
    {
        $this->refuseUnless(! isset($this->pages[$this->name($module)]), $module, 'a directory of pages');
        $this->pages[$module] = $directory;
    }

    /**
     * Add a tool to the MCP server, under the same scopes as the tools of the core.
     *
     * @param  class-string<Tool>  $tool
     */
    public function tool(string $module, string $tool): void
    {
        $this->refuseUnless(! in_array($tool, array_merge([], ...array_values($this->tools)), true), $module, "the tool $tool");
        $this->tools[$this->name($module)][] = $tool;
    }

    /**
     * Add an entry to the menu of the panel.
     *
     * @param  string  $route  the name of a route of the module, without parameters
     * @param  string|null  $gate  who sees the entry. It does not protect the route: its middleware does
     */
    public function navigation(string $module, string $title, string $route, ?string $gate = null): void
    {
        $this->refuseUnless(! isset($this->navigation[$this->name($module)][$route]), $module, "a menu entry for $route");
        $this->navigation[$module][$route] = ['title' => $title, 'route' => $route, 'gate' => $gate];
    }

    /**
     * Add a number to the dashboard. Every approved user sees it.
     *
     * @param  Closure(): array{total: int, detail: string}  $value
     */
    public function summary(string $module, string $title, string $route, Closure $value): void
    {
        $this->refuseUnless(! isset($this->summaries[$this->name($module)][$title]), $module, "the summary \"$title\"");
        $this->summaries[$module][$title] = ['title' => $title, 'route' => $route, 'value' => $value];
    }

    /**
     * Add a step to the setup checklist of the dashboard, which administrators see until every step is done.
     *
     * @param  Closure(): bool  $done
     */
    public function setupStep(string $module, string $label, string $route, Closure $done): void
    {
        $this->refuseUnless(! isset($this->setupSteps[$this->name($module)][$label]), $module, "the setup step \"$label\"");
        $this->setupSteps[$module][$label] = ['label' => $label, 'route' => $route, 'done' => $done];
    }

    /**
     * Replace the policy of the core on new accounts. Only one module can.
     *
     * @param  class-string<AccountPolicy>  $policy
     */
    public function accountPolicy(string $module, string $policy): void
    {
        $this->refuseUnless($this->accountPolicy === [], $module, 'an account policy');
        $this->accountPolicy[$this->name($module)] = $policy;
    }

    /**
     * The Composer packages that say they are a module, by the name they declare.
     *
     * @return array<string, list<array{package: string, version: string}>> more than one when two claim the same name
     */
    public static function packages(string $vendor): array
    {
        $packages = [];

        foreach (json_decode((string) file_get_contents("$vendor/composer/installed.json"), true, flags: JSON_THROW_ON_ERROR)['packages'] as $package) {
            if (isset($package['extra']['narvi']['module'])) {
                $packages[(string) $package['extra']['narvi']['module']][] = ['package' => $package['name'], 'version' => $package['version']];
            }
        }

        return $packages;
    }

    /**
     * The modules that added something, by name.
     *
     * @return list<string>
     */
    public function names(): array
    {
        $names = array_keys([...$this->blocks, ...$this->pages, ...$this->tools, ...$this->navigation, ...$this->summaries, ...$this->setupSteps, ...$this->accountPolicy]);
        sort($names);

        return $names;
    }

    /**
     * The directories of the composite blocks, which are read from the module. Its keys are the reserved namespaces.
     *
     * @return array<string, list<string>>
     */
    public function composites(): array
    {
        return array_map(
            fn (array $directories): array => array_values(array_filter($directories, fn (string $directory): bool => ! self::isPrimitive($directory))),
            $this->blockDirectories(),
        );
    }

    /**
     * The directories of the primitive blocks, which reach the build only once published.
     *
     * @return array<string, list<string>>
     */
    public function primitives(): array
    {
        return array_map(
            fn (array $directories): array => array_values(array_filter($directories, self::isPrimitive(...))),
            $this->blockDirectories(),
        );
    }

    /**
     * @return array<string, list<string>>
     */
    private function blockDirectories(): array
    {
        $directories = [];

        // Also the modules without blocks: their namespace is reserved for when they have some.
        foreach ($this->names() as $module) {
            $directories[$module] = isset($this->blocks[$module]) ? (glob("{$this->blocks[$module]}/$module/*", GLOB_ONLYDIR) ?: []) : [];
        }

        return $directories;
    }

    private static function isPrimitive(string $directory): bool
    {
        // The loader refuses a composite with a component, and a primitive without one.
        return is_file("$directory/index.tsx");
    }

    private function name(string $module): string
    {
        // "core" is for the blocks of Narvi, and "site" for those of each site.
        if (preg_match('~^[a-z][a-z0-9-]{0,49}$~D', $module) !== 1 || in_array($module, ['core', 'site'], true)) {
            throw new InvalidArgumentException("A module cannot be named \"$module\": use lowercase letters, digits and hyphens, and neither \"core\" nor \"site\".");
        }

        return $module;
    }

    private function refuseUnless(bool $free, string $module, string $what): void
    {
        if (! $free) {
            throw new LogicException("The module \"$module\" cannot add $what: it was already added.");
        }
    }
}
