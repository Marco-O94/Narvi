<?php

namespace Narvi\Core\Modules;

use App\Models\Page;
use App\Site;
use Closure;
use DateTimeInterface;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Mcp\Server\Tool;
use LogicException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

/**
 * What the installed modules add to Narvi. A module calls these methods from the boot() of its service provider,
 * with the name it declares in its composer.json.
 *
 * A module that is off is in $off and nowhere else: its provider is never registered, so nothing it would add is there.
 *
 * An attribute and not a binding in a provider: the providers of packages are registered before those of the application.
 *
 * @phpstan-type Manifest array{provider: class-string<ServiceProvider>, title: string, icon: string|null, position: int|null, description: string, adds: list<string>, on: bool}
 */
#[Singleton]
final class Modules
{
    /** @var array<string, Manifest> by module, what the packages declare in extra.laravel.narvi. Each of these can be on or off */
    public private(set) array $included = [];

    /** @var list<string> the included modules that are off */
    public private(set) array $off = [];

    /** @var array<string, string> by module, the directory that holds <module>/<block>/ */
    public private(set) array $blocks = [];

    /** @var array<string, string> by module, the directory of its Inertia pages */
    public private(set) array $pages = [];

    /** @var array<string, list<class-string<Tool>>> */
    public private(set) array $tools = [];

    /** @var array<string, array<string, array{title: string, route: string, gate: string|null}>> by module and route */
    public private(set) array $navigation = [];

    /** @var array<string, array<string, array{title: string, route: string, value: Closure(): array{total: int, detail: string}, query: array<string, string>}>> by module and title */
    public private(set) array $summaries = [];

    /** @var array<string, array<string, array{label: string, route: string, done: Closure(): bool}>> by module and label */
    public private(set) array $setupSteps = [];

    /** @var array<string, array<string, array{title: string, description: string, route: string, rows: Closure(): iterable<array{title: string, detail: string, href?: string|null, at?: DateTimeInterface|null}>, gate: string|null}>> by module and name */
    public private(set) array $dashboardLists = [];

    /** @var array<string, class-string<AccountPolicy>> at most one */
    public private(set) array $accountPolicy = [];

    /** @var array<string, class-string<ConsentPolicy>> at most one */
    public private(set) array $consentPolicy = [];

    /** @var array<string, Closure(Page, Site): list<array<string, mixed>>> by module */
    public private(set) array $structuredData = [];

    /** @var array<string, Closure(Page, Site): array{properties?: array<string, string>, feeds?: array<string, string>}> by module */
    public private(set) array $head = [];

    /** @var array<string, array<string, array{title: string, file: string}>> by module and path */
    public private(set) array $starterPages = [];

    /** @var array<string, array<string, Closure(stdClass, string, Page|null): mixed>> by module and name */
    public private(set) array $sources = [];

    /** @var array<string, array{component: string, props: Closure(Page): array<string, mixed>, last: bool}> by module */
    public private(set) array $pageTabs = [];

    /** @var array<string, array<string, array{title: string, route: string, blocks: Closure(string): list<stdClass>, wears: Closure(array<int, Page>): array<int, Page>, example: Closure(): (Page|null)}>> by module and name */
    public private(set) array $pageTemplates = [];

    /** @var array<string, Closure(): iterable<array{path: string, changed_at?: DateTimeInterface|null, title?: string}>> by module */
    public private(set) array $sitemap = [];

    /** @var array<string, array<string, array{adapter: class-string<MeasurementAdapter>, script: string}>> by module and name of the script */
    public private(set) array $measurement = [];

    /** @var array<string, array<string, class-string<IntegrationAdapter>>> by module and name */
    public private(set) array $integrations = [];

    /** @var array<string, array<string, Closure(string): bool>> by module and how the names of the routes start */
    public private(set) array $sharedRoutes = [];

    /** @var array<string, array{answer: Closure(Request): (Response|null), isTaken: Closure(string): bool}> by module */
    public private(set) array $publicAddresses = [];

    /** @var array<string, Closure(Page, string, bool): (string|null)> by module */
    public private(set) array $translations = [];

    /** @var array<string, Closure(): iterable<array{name: string, href: string|null, holds: mixed}>> by module */
    public private(set) array $images = [];

    /** @var array<string, array{delete: Closure(): void, says: array{deleted: list<string>, stays: list<string>, notes: list<string>}|null}> by module */
    public private(set) array $turningOff = [];

    /** @var array<string, Closure(): (string|null)> by module */
    public private(set) array $staysOn = [];

    /**
     * Say which modules there are. All are off until load().
     *
     * @param  array<string, array<string, mixed>>  $manifests  by module
     */
    public function include(array $manifests): void
    {
        foreach ($manifests as $module => $manifest) {
            /** @var Manifest $manifest */
            $manifest += ['title' => Str::headline($module), 'icon' => null, 'position' => null, 'description' => '', 'adds' => [], 'on' => false];
            $this->included[$this->name($module)] = $manifest;
            $this->off[] = $module;
        }
    }

    /**
     * Let an included module add what it adds, in this process. App\ModuleSwitch turns one on for the site.
     */
    public function load(Application $app, string $module): void
    {
        $this->off = array_values(array_diff($this->off, [$module]));
        $app->register($this->included[$module]['provider']);

        // Laravel lists the names of the routes once, when it has started. A test loads a module later.
        if ($app->isBooted()) {
            $app->make('router')->getRoutes()->refreshNameLookups();
            $app->make('router')->getRoutes()->refreshActionLookups();
        }
    }

    /**
     * For a command that looks at every module, on or off: a release holds the blocks and the pages of all of them, and one that is off
     * still needs its images. Never while a visitor or a person of the panel waits: the module would be on for them.
     */
    public function loadAll(Application $app): void
    {
        foreach ($this->off as $module) {
            $this->load($app, $module);
        }
    }

    /**
     * Every module, for people and agents. One whose provider Laravel finds by itself is always on.
     *
     * @return list<array{name: string, title: string, icon: string|null, description: string, adds: list<string>, on: bool, switchable: bool}>
     */
    public function all(): array
    {
        $names = array_unique([...array_keys($this->included), ...$this->names()]);
        sort($names);

        return array_map(fn (string $name): array => [
            'name' => $name,
            'title' => $this->title($name),
            'icon' => $this->included[$name]['icon'] ?? null,
            'description' => $this->included[$name]['description'] ?? '',
            'adds' => $this->included[$name]['adds'] ?? [],
            'on' => ! in_array($name, $this->off, true),
            'switchable' => isset($this->included[$name]),
        ], $names);
    }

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
     * Add an entry to the menu of the panel. The entries of a module with more than one are in a group with its title and its icon.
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
     * The menu entries of the modules that a person may see, by the "position" of the module in the menu.
     *
     * @param  Closure(string): bool  $passes  whether that person passes a gate
     * @param  bool  $counts  whether to ask the modules how many wait
     * @return list<array{title: string, href: string, group: string|null, icon: string|null, waiting: int}> "group" is null for the only entry of a module
     */
    public function menu(Closure $passes, bool $counts): array
    {
        $names = array_keys($this->navigation);
        usort($names, fn (string $one, string $other): int => [$this->included[$one]['position'] ?? PHP_INT_MAX, $one] <=> [$this->included[$other]['position'] ?? PHP_INT_MAX, $other]);
        $items = [];

        foreach ($names as $name) {
            foreach ($this->navigation[$name] as ['title' => $title, 'route' => $route, 'gate' => $gate]) {
                if ($gate !== null && ! $passes($gate)) {
                    continue;
                }

                $summaries = $counts ? array_filter($this->summaries[$name] ?? [], fn (array $summary): bool => $summary['route'] === $route) : [];

                $items[] = [
                    'title' => $title,
                    'href' => route($route, absolute: false),
                    'group' => count($this->navigation[$name]) > 1 ? $this->title($name) : null,
                    'icon' => $this->included[$name]['icon'] ?? null,
                    // A number that cannot be read must not take every screen of the panel with it.
                    'waiting' => array_sum(array_map(fn (array $summary): int => rescue(fn (): int => $summary['value']()['total'], 0), $summaries)),
                ];
            }
        }

        return $items;
    }

    /**
     * Add a number to the dashboard, for every approved user: how many of something wait for a person. The menu shows it too, next to the entry
     * for the same route.
     *
     * @param  Closure(): array{total: int, detail: string}  $value
     * @param  array<string, string>  $query  what makes the screen show those that are counted, such as ['state' => 'requests']
     */
    public function summary(string $module, string $title, string $route, Closure $value, array $query = []): void
    {
        $this->refuseUnless(! isset($this->summaries[$this->name($module)][$title]), $module, "the summary \"$title\"");
        $this->summaries[$module][$title] = ['title' => $title, 'route' => $route, 'value' => $value, 'query' => $query];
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
     * Add a list that administrators can place on the dashboard, such as the latest orders. It is not there until they do. The core shows it: a
     * module gives texts, never HTML.
     *
     * @param  string  $name  "<module>/<name>" is what the layout of the dashboard calls it from then on, so never change it
     * @param  string  $description  what it shows, for the administrator or the agent that chooses it
     * @param  string  $route  the name of the route of the screen with all of them, without parameters
     * @param  Closure(): iterable<array{title: string, detail: string, href?: string|null, at?: DateTimeInterface|null}>  $rows  the first five. Only asked while the list is on the dashboard
     * @param  string|null  $gate  who sees it
     */
    public function dashboardList(string $module, string $name, string $title, string $description, string $route, Closure $rows, ?string $gate = null): void
    {
        $this->refuseUnless(! isset($this->dashboardLists[$this->name($module)][$name]), $module, "the list \"$name\" of the dashboard");
        $this->dashboardLists[$module][$name] = ['title' => $title, 'description' => $description, 'route' => $route, 'rows' => $rows, 'gate' => $gate];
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
     * Say how visitors are asked before a tool measures them. Only one module can, and without one no tool of measurement() is loaded.
     *
     * @param  class-string<ConsentPolicy>  $policy
     */
    public function consentPolicy(string $module, string $policy): void
    {
        $this->refuseUnless($this->consentPolicy === [], $module, 'a consent policy');
        $this->consentPolicy[$this->name($module)] = $policy;
    }

    /**
     * Add structured data to the public pages that search engines may list. The core encodes it: a module gives arrays, never HTML.
     *
     * @param  Closure(Page, Site): list<array<string, mixed>>  $data  nodes of schema.org, each with its "@type". The site is in the language of the page
     */
    public function structuredData(string $module, Closure $data): void
    {
        $this->refuseUnless(! isset($this->structuredData[$this->name($module)]), $module, 'structured data');
        $this->structuredData[$module] = $data;
    }

    /**
     * Add to the head of the public pages. The core writes the tags: a module gives texts, never HTML.
     *
     * @param  Closure(Page, Site): array{properties?: array<string, string>, feeds?: array<string, string>}  $head  "properties" by name: "og:type" and those of the type, such as "article:published_time".
     *                                                                                                               "feeds" are the names of RSS feeds by path. The site is in the language of the page
     */
    public function head(string $module, Closure $head): void
    {
        $this->refuseUnless(! isset($this->head[$this->name($module)]), $module, 'to the head of the pages');
        $this->head[$module] = $head;
    }

    /**
     * Add a draft to what narvi:starter creates.
     *
     * @param  string  $file  a JSON file with the blocks of the page
     */
    public function starterPage(string $module, string $path, string $title, string $file): void
    {
        $this->refuseUnless(! isset($this->starterPages[$this->name($module)][$path]), $module, "the starter page $path");
        $this->starterPages[$module][$path] = ['title' => $title, 'file' => $file];
    }

    /**
     * Answer the blocks whose block.json names "<module>/<name>" as the source of their data, on each view of a page.
     *
     * @param  Closure(stdClass, string, Page|null): mixed  $answer  gets the props of the block, the language of the page, such as "en", and the page, and gives what json_encode() turns into the
     *                                                               object that block.json describes, or null when there is nothing to show. The page is null while the builder has none yet
     */
    public function source(string $module, string $name, Closure $answer): void
    {
        $this->refuseUnless(! isset($this->sources[$this->name($module)][$name]), $module, "the source \"$name\"");
        $this->sources[$module][$name] = $answer;
    }

    /**
     * Add a part to the Page tab of the builder, for what the module stores about a page. It saves on its own, with a route of
     * the module.
     *
     * @param  string  $component  the name of a file in the directory builder/ of pages(), without .tsx
     * @param  Closure(Page): array<string, mixed>  $props  for a page that was saved: a new one shows no part
     * @param  bool  $last  under all that a person can change, for a part that is only read
     */
    public function pageTab(string $module, string $component, Closure $props, bool $last = false): void
    {
        $this->refuseUnless(! isset($this->pageTabs[$this->name($module)]), $module, 'a part to the Page tab');
        $this->pageTabs[$module] = ['component' => $component, 'props' => $props, 'last' => $last];
    }

    /**
     * Put the same blocks around the content of some pages, such as a title above and a signature below. The site has one of each name, which an administrator
     * or an agent changes as they change the header: App\Site keeps it, and App\SiteFrame puts it around the page. Never around a page with the layout "blank".
     *
     * @param  string  $name  "<module>/<name>" is what the settings of the site call it from then on, so never change it
     * @param  string  $title  what the panel calls it, in English
     * @param  string  $route  the name of the route of the screen from which people open it, without parameters
     * @param  Closure(string): list<stdClass>  $blocks  gets a language, such as "en", and gives the template of a site that saved none, with one Sections::CONTENT at the top level
     * @param  Closure(array<int, Page>): array<int, Page>  $wears  those of these pages that are inside it, by the same keys. Many at once, for a check of the whole site, and also one that is not stored yet
     * @param  Closure(): (Page|null)  $example  a page to show inside it while a person changes it
     */
    public function pageTemplate(string $module, string $name, string $title, string $route, Closure $blocks, Closure $wears, Closure $example): void
    {
        // It is a part of an address.
        if (preg_match('~^[a-z][a-z0-9-]*$~D', $name) !== 1) {
            throw new InvalidArgumentException("The template \"$name\" must be named with lowercase letters, digits and hyphens.");
        }

        $this->refuseUnless(! isset($this->pageTemplates[$this->name($module)][$name]), $module, "the template \"$name\"");
        $this->pageTemplates[$module][$name] = ['title' => $title, 'route' => $route, 'blocks' => $blocks, 'wears' => $wears, 'example' => $example];
    }

    /**
     * Every template of pages, by "<module>/<name>".
     *
     * @return array<string, array{title: string, route: string, blocks: Closure(string): list<stdClass>, wears: Closure(array<int, Page>): array<int, Page>, example: Closure(): (Page|null)}>
     */
    public function templates(): array
    {
        $templates = [];

        foreach ($this->pageTemplates as $module => $named) {
            foreach ($named as $name => $template) {
                $templates["$module/$name"] = $template;
            }
        }

        return $templates;
    }

    /**
     * Add the public addresses of the module to /sitemap.xml.
     *
     * @param  Closure(): iterable<array{path: string, changed_at?: DateTimeInterface|null, title?: string}>  $addresses  without those that search engines should leave out. One with a "title" is
     *                                                                                                                    also in /llms.txt, and must answer as Markdown with ".md" at the end
     */
    public function sitemap(string $module, Closure $addresses): void
    {
        $this->refuseUnless(! isset($this->sitemap[$this->name($module)]), $module, 'addresses to the sitemap');
        $this->sitemap[$module] = $addresses;
    }

    /**
     * Leave the addresses of some routes free while nothing of the module is there, for a page of the site or a redirect. The controller then
     * gives such a request to App\Http\Controllers\Site\PageController.
     *
     * @param  string  $names  how the names of these routes start, such as "shop.site."
     * @param  Closure(string): bool  $isTaken  whether visitors find something of the module at a path
     */
    public function sharedRoutes(string $module, string $names, Closure $isTaken): void
    {
        $this->refuseUnless(str_starts_with($names, "{$this->name($module)}.") && ! isset($this->sharedRoutes[$module][$names]), $module, "the shared routes \"$names\"");
        $this->sharedRoutes[$module][$names] = $isTaken;
    }

    /**
     * Answer public addresses that no route of the module can name, because somebody chooses their words in the panel: a route is registered
     * without the database. Asked for each address that no route answers, before the pages of the site.
     *
     * @param  Closure(Request): (Response|null)  $answer  null for what is not of the module. It runs on most visits: look at the form of the path before any query
     * @param  Closure(string): bool  $isTaken  whether visitors find something of the module at a path, so that no page and no redirect gets it
     */
    public function publicAddresses(string $module, Closure $answer, Closure $isTaken): void
    {
        $this->refuseUnless(! isset($this->publicAddresses[$this->name($module)]), $module, 'public addresses');
        $this->publicAddresses[$module] = ['answer' => $answer, 'isTaken' => $isTaken];
    }

    /**
     * Say where a public page of the module is in another language, for the visitors who change it and for search engines. The core knows the versions
     * of the pages of the site, and leads to the home page of a language when nobody says where.
     *
     * @param  Closure(Page, string, bool): (string|null)  $pathIn  gets the page that a module gave to App\PublicPage, one of the other languages of the site, and whether search engines ask. Null when
     *                                                              the page is not of this module, visitors do not find it in that language, or search engines ask and may not list it there
     */
    public function translations(string $module, Closure $pathIn): void
    {
        $this->refuseUnless(! isset($this->translations[$this->name($module)]), $module, 'where its pages are in another language');
        $this->translations[$module] = $pathIn;
    }

    /**
     * Add a tool that measures the visits. A page names its script only while the adapter gives settings, and loads it once the visitor agrees: see
     * consentPolicy().
     *
     * @param  class-string<MeasurementAdapter>  $adapter
     * @param  string  $script  the path of the TypeScript file, which reaches the build once published
     */
    public function measurement(string $module, string $adapter, string $script): void
    {
        $name = basename($script, '.ts');

        // It becomes the name of a file in the repository, and the browser asks for it by that name.
        if (preg_match('~^[a-z][a-z0-9-]*\.ts$~D', basename($script)) !== 1) {
            throw new InvalidArgumentException("The script \"$script\" must be a .ts file named with lowercase letters, digits and hyphens.");
        }

        $this->refuseUnless(! isset($this->measurement[$this->name($module)][$name]), $module, "the measurement \"$name\"");
        $this->measurement[$module][$name] = ['adapter' => $adapter, 'script' => $script];
    }

    /**
     * Add a service that administrators connect in the panel, under Integrations. "<module>/<name>" is what it is called from
     * then on: App\Models\Integration::connected() gives what was connected.
     *
     * @param  class-string<IntegrationAdapter>  $adapter
     */
    public function integration(string $module, string $name, string $adapter): void
    {
        // It is a part of an address.
        if (preg_match('~^[a-z][a-z0-9-]*$~D', $name) !== 1) {
            throw new InvalidArgumentException("The integration \"$name\" must be named with lowercase letters, digits and hyphens.");
        }

        $this->refuseUnless(! isset($this->integrations[$this->name($module)][$name]), $module, "the integration \"$name\"");
        $this->integrations[$module][$name] = $adapter;
    }

    /**
     * Say which images of the media library the module uses outside the pages, so that the Media page tells where each one is and nobody deletes it.
     *
     * @param  Closure(): iterable<array{name: string, href: string|null, holds: mixed}>  $uses  each thing of the module that can have images: what it is, such as 'product "Chair"', the address of the
     *                                                                                           screen that changes it, and the addresses of its images, inside anything that json_encode() can write
     */
    public function images(string $module, Closure $uses): void
    {
        $this->refuseUnless(! isset($this->images[$this->name($module)]), $module, 'the images it uses');
        $this->images[$module] = $uses;
    }

    /**
     * Delete what must not stay while the module is off, when nothing of it runs: personal data that its schedule deletes after some days. What
     * else it stored stays.
     *
     * @param  Closure(): void  $delete  in the transaction that turns it off
     * @param  list<string>  $deleted  what is deleted for good, for the question before it. None of the lists when nobody would miss it
     * @param  list<string>  $stays  what is there again when the module is turned back on
     * @param  list<string>  $notes  what to know while it is off, in whole sentences
     */
    public function turningOff(string $module, Closure $delete, array $deleted = [], array $stays = [], array $notes = []): void
    {
        $this->refuseUnless(! isset($this->turningOff[$this->name($module)]), $module, 'what it deletes when it is turned off');
        $this->turningOff[$module] = [
            'delete' => $delete,
            'says' => [...$deleted, ...$stays, ...$notes] === [] ? null : ['deleted' => $deleted, 'stays' => $stays, 'notes' => $notes],
        ];
    }

    /**
     * Refuse to be turned off for a while, such as when somebody waits for an answer that only the module can give.
     *
     * @param  Closure(): (string|null)  $reason  why not now, for whoever tries, or null
     */
    public function staysOn(string $module, Closure $reason): void
    {
        $this->refuseUnless(! isset($this->staysOn[$this->name($module)]), $module, 'when it stays on');
        $this->staysOn[$module] = $reason;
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
            $names = array_keys($package['extra']['laravel']['narvi'] ?? []);

            foreach (array_unique(array_filter([$package['extra']['narvi']['module'] ?? null, ...$names])) as $name) {
                $packages[(string) $name][] = ['package' => $package['name'], 'version' => $package['version']];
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
        $names = array_keys([...$this->blocks, ...$this->pages, ...$this->tools, ...$this->navigation, ...$this->summaries, ...$this->setupSteps, ...$this->dashboardLists, ...$this->accountPolicy, ...$this->consentPolicy, ...$this->structuredData, ...$this->head, ...$this->starterPages, ...$this->sources, ...$this->pageTabs, ...$this->pageTemplates, ...$this->sitemap, ...$this->sharedRoutes, ...$this->publicAddresses, ...$this->translations, ...$this->measurement, ...$this->integrations, ...$this->images, ...$this->turningOff, ...$this->staysOn]);
        sort($names);

        return $names;
    }

    /**
     * What a block.json can name as the source of its data.
     *
     * @return list<string>
     */
    public function sourceNames(): array
    {
        return array_merge([], ...array_map(
            fn (string $module, array $sources): array => array_map(fn (string $name): string => "$module/$name", array_keys($sources)),
            array_keys($this->sources),
            $this->sources,
        ));
    }

    /**
     * The directories of the composite and the markup blocks, which are read from the module. Its keys are the reserved namespaces. Null for a
     * module that is off: its blocks are not there, and neither are the published copies.
     *
     * @return array<string, list<string>|null>
     */
    public function composites(): array
    {
        // What is off wins: another package can add an integration under the name of a module that is off.
        return array_fill_keys($this->off, null) + array_map(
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

    private function title(string $module): string
    {
        return $this->included[$module]['title'] ?? Str::headline($module);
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
