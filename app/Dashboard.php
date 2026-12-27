<?php

namespace App;

use App\Models\User;
use Closure;
use DateTimeInterface;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Modules\Modules;

/**
 * What the dashboard of the panel shows, and where: sections of one, two or three columns with components in them. One layout for the whole
 * site, which administrators change in the panel or through the MCP server.
 *
 * The components are a closed list: those below, which resources/js/components/dashboard/components.tsx shows, and the lists that the modules
 * add. A layout only names them, so it holds no code, no markup and no address. "wide" makes the first of two columns twice as wide as the other.
 *
 * @phpstan-type Section array{columns: list<list<string>>, wide?: true}
 */
final readonly class Dashboard
{
    public const int MAX_SECTIONS = 12;

    public const int MAX_COLUMNS = 3;

    /** What a site shows until somebody changes it. Read it with default(). */
    public const array DEFAULT = [
        ['columns' => [['core/at-a-glance']]],
        ['columns' => [['core/needs-attention', 'core/server-rendering', 'core/setup']]],
        ['columns' => [['core/recent-pages']]],
    ];

    private const array CORE = [
        'core/needs-attention' => ['title' => 'Needs attention', 'description' => 'What waits for a person: a new release, accounts and markup blocks to approve, versions that an agent proposes, unread messages. Not there while nothing waits.'],
        'core/server-rendering' => ['title' => 'Server-side rendering', 'description' => 'Warns administrators when the pages have no text without JavaScript. Not there while all is well. A local site starts without it.'],
        'core/setup' => ['title' => 'Set up your site', 'description' => 'The steps that are left to an administrator, those of the modules included. Not there once every step is done.'],
        'core/recent-pages' => ['title' => 'Recent pages', 'description' => 'The five pages that changed last.'],
        'core/at-a-glance' => ['title' => 'At a glance', 'description' => 'Counters that lead to their lists: how many pages, blocks and images there are, the changes by AI to check, and the numbers of the modules. In a row when it has a section of one column.'],
    ];

    public function __construct(private Modules $modules) {}

    /**
     * Every component that can be on the dashboard of this site now, by name. A module that is off adds none, but those of it that are there
     * already can stay: who changes the rest sees them, and does not lose their place without knowing.
     *
     * @return array<string, array{title: string, description: string, module: string|null}>
     */
    public function components(Site $site): array
    {
        $components = array_map(fn (array $component): array => [...$component, 'module' => null], self::CORE);

        foreach ($this->modules->dashboardLists as $module => $lists) {
            foreach ($lists as $name => $list) {
                $components["$module/$name"] = ['title' => $list['title'], 'description' => $list['description'], 'module' => $module];
            }
        }

        foreach (self::placed(self::stored($site)) as $name) {
            [$module, $list] = explode('/', $name, 2);

            if (in_array($module, $this->modules->off, true)) {
                $title = $this->modules->included[$module]['title'];
                $components[$name] = ['title' => __(':title (off): :list', ['title' => $title, 'list' => $list]), 'description' => __('Shows nothing while the module :title is off, and keeps its place for when it is on again.', ['title' => $title]), 'module' => $module];
            }
        }

        return $components;
    }

    /**
     * The layout that this site starts with, and goes back to. No crawler reads a local site, so there nobody is warned about it until an
     * administrator places the warning.
     *
     * @return list<Section>
     */
    public static function default(): array
    {
        return app()->isLocal() ? self::without(self::DEFAULT, 'core/server-rendering') : self::DEFAULT;
    }

    /**
     * The layout as it is now, without the components that no longer exist. One whose module was turned off since is there, and has no list.
     *
     * @return list<Section>
     */
    public function sections(Site $site): array
    {
        $sections = self::stored($site);
        $components = $this->components($site);

        return array_map(fn (array $section): array => [
            'columns' => array_map(fn (array $column): array => array_values(array_filter($column, fn (string $name): bool => isset($components[$name]))), $section['columns']),
        ] + $section, $sections);
    }

    /**
     * The names of the components in a layout.
     *
     * @param  list<Section>  $sections
     * @return list<string>
     */
    public static function placed(array $sections): array
    {
        return array_merge(...array_merge(...array_column($sections, 'columns')));
    }

    /**
     * @return list<Section>
     */
    private static function stored(Site $site): array
    {
        return $site->dashboard === null ? self::default() : json_decode((string) json_encode($site->dashboard), true);
    }

    /**
     * @param  list<Section>  $sections
     * @return list<Section>
     */
    private static function without(array $sections, string $component): array
    {
        return array_map(fn (array $section): array => [
            'columns' => array_map(fn (array $column): array => array_values(array_diff($column, [$component])), $section['columns']),
        ] + $section, $sections);
    }

    /**
     * What the lists of the modules that are on the dashboard show to a person, by the name of the component. Without those that this person
     * may not see, and those that cannot be read: one of them must not take the dashboard with it.
     *
     * @return array<string, array{title: string, icon: string|null, href: string, rows: list<array{title: string, detail: string, href: string|null, at: string|null}>}>
     */
    public function lists(Site $site, User $user): array
    {
        $shown = [];

        foreach (self::placed($this->sections($site)) as $component) {
            [$module, $name] = explode('/', $component, 2);
            $list = $this->modules->dashboardLists[$module][$name] ?? null;

            if ($list === null || ($list['gate'] !== null && $user->cannot($list['gate']))) {
                continue;
            }

            $rows = rescue(fn (): array => self::rows($list['rows']));

            if ($rows !== null) {
                $shown[$component] = [
                    'title' => $list['title'],
                    'icon' => $this->modules->included[$module]['icon'] ?? null,
                    'href' => route($list['route'], absolute: false),
                    'rows' => $rows,
                ];
            }
        }

        return $shown;
    }

    /**
     * @param  Closure(): iterable<array{title: string, detail: string, href?: string|null, at?: DateTimeInterface|null}>  $rows
     * @return list<array{title: string, detail: string, href: string|null, at: string|null}>
     */
    private static function rows(Closure $rows): array
    {
        return array_values(collect($rows())->map(fn (array $row): array => [
            'title' => $row['title'],
            'detail' => $row['detail'],
            'href' => $row['href'] ?? null,
            'at' => ($row['at'] ?? null)?->format(DateTimeInterface::ATOM),
        ])->all());
    }

    /**
     * Why a layout cannot be stored. Every writer asks here first.
     *
     * @param  mixed  $sections  decoded JSON, with objects as arrays
     * @return list<Violation> with "sections" as the file
     */
    public function violations(mixed $sections, Site $site): array
    {
        $refuse = fn (string $path, string $rule, string $message, mixed $found = null): Violation => new Violation('sections', $path, $rule, $message, $found);

        if (! is_array($sections) || ! array_is_list($sections) || $sections === [] || count($sections) > self::MAX_SECTIONS) {
            return [$refuse('', 'sections', __('A dashboard is a list of 1 to :max sections.', ['max' => self::MAX_SECTIONS]))];
        }

        $components = $this->components($site);
        $placed = [];
        $violations = [];

        foreach ($sections as $at => $section) {
            $columns = $section['columns'] ?? null;

            if (! is_array($section) || array_diff_key($section, ['columns' => null, 'wide' => null]) !== []
                || ! is_array($columns) || ! array_is_list($columns) || $columns === [] || count($columns) > self::MAX_COLUMNS
                || ! array_all($columns, fn (mixed $column): bool => is_array($column) && array_is_list($column))) {
                $violations[] = $refuse("/$at", 'columns', __('A section holds "columns", a list of 1 to :max columns that are each a list of names of components, and "wide" when the first of two is the wider one. Nothing else.', ['max' => self::MAX_COLUMNS]));

                continue;
            }

            if (array_key_exists('wide', $section) && (! is_bool($section['wide']) || ($section['wide'] && count($columns) !== 2))) {
                $violations[] = $refuse("/$at/wide", 'wide', __('"wide" is true or false, and only a section of two columns can have a wide one.'), $section['wide']);
            }

            foreach ($columns as $column => $names) {
                foreach ($names as $index => $name) {
                    $path = "/$at/columns/$column/$index";

                    if (! is_string($name) || ! isset($components[$name])) {
                        $violations[] = $refuse($path, 'component', $this->unknown($name, array_keys($components)), $name);
                    } elseif (isset($placed[$name])) {
                        $violations[] = $refuse($path, 'twice', __('":name" is on the dashboard twice, and would show the same both times. Leave one.', ['name' => $name]), $name);
                    } else {
                        $placed[$name] = true;
                    }
                }
            }
        }

        return $violations;
    }

    /**
     * @param  list<string>  $known
     */
    private function unknown(mixed $name, array $known): string
    {
        $module = is_string($name) ? explode('/', $name)[0] : null;

        return in_array($module, $this->modules->off, true)
            ? __('":name" would be of the module ":module", which is off. An administrator turns modules on in the panel, under Marketplace.', ['name' => $name, 'module' => $module])
            : __('The dashboard has no component with this name. Those it has are: :names.', ['names' => implode(', ', $known)]);
    }

    /**
     * Store a layout in which violations() found nothing. The one that every site starts with is not kept as a change, so that a site which
     * went back to it follows the next releases.
     *
     * @param  list<array{columns: list<list<string>>, wide?: bool}>  $sections
     * @return int the revision the site has now
     */
    public static function save(Site $site, array $sections): int
    {
        $sections = array_map(fn (array $section): array => ['columns' => $section['columns'], ...($section['wide'] ?? false) ? ['wide' => true] : []], $sections);

        return $site->save(['dashboard' => $sections === self::default() ? null : $sections]);
    }

    /**
     * Take a component off the dashboard, as Customise does, which can bring it back.
     */
    public static function close(Site $site, string $component): void
    {
        self::save($site, self::without(self::stored($site), $component));
    }
}
