<?php

namespace App;

use App\Mcp\Tools\SavePage;
use App\Mcp\Tools\SaveSite;
use App\Models\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Modules\Modules;
use RuntimeException;
use stdClass;

/**
 * The header, the footer and the draft pages a new site can start from, in resources/starter/.
 *
 * It saves them with the tools an agent uses, and never replaces what the site already has.
 */
final readonly class StarterSite
{
    public function __construct(
        private SavePage $savePage,
        private SaveSite $saveSite,
        private BlockRegistry $registry,
        private Modules $modules,
    ) {}

    /**
     * Create all that is missing, or nothing when a part is not valid.
     *
     * @param  string|null  $language  one of the other languages of the site: then the header and the footer are those of its pages, which are at /en and
     *                                 under it for "en", each tied to the page of the site at the same path. The texts are in English all the same
     * @return array{created: list<string>, kept: list<string>, violations: list<Violation>}
     */
    public function create(bool $dryRun = false, ?string $language = null): array
    {
        $site = Site::current();
        $language = $language === $site->language ? null : $language;

        if ($language !== null && ! property_exists($site->languages, $language)) {
            throw new RuntimeException("\"$language\" is not a language of the site. Add it first: in the admin panel, under Site, or with save_site.");
        }

        $start = $language === null ? '' : '/'.strtolower($language);
        $own = $language === null ? null : $site->languages->{$language};
        $lists = array_filter(
            ['header' => $this->header($start, $site), 'footer' => $this->blocks('footer', $start)],
            fn (string $list): bool => $own === null ? $site->{$list} === [] : ! property_exists($own, $list),
            ARRAY_FILTER_USE_KEY,
        );
        $settings = $own === null || $lists === [] ? $lists : ['languages' => (object) [$language => (object) $lists]];

        $starter = [];
        $taken = [];

        $more = array_map(
            fn (array $page): array => ['title' => $page['title'], 'blocks' => $this->read($page['file'], $start)],
            array_merge([], ...array_values($this->modules->starterPages)),
        );

        foreach ([
            '/' => ['title' => 'Home', 'blocks' => $this->blocks('home', $start)],
            '/about' => ['title' => 'About us', 'blocks' => $this->blocks('about', $start)],
            '/contact' => ['title' => 'Contact us', 'blocks' => $this->contact($start)],
        ] + $more as $path => $page) {
            $first = $language === null ? null : Page::query()->firstWhere('path', $path);
            $at = $start === '' ? $path : rtrim("$start$path", '/');
            $starter[$at] = [...$page, ...$language === null ? [] : ['language' => $language], ...$first === null ? [] : ['translation_of' => $path]];

            // The translation may be at another path.
            if (Page::query()->where('path', $at)->exists() || in_array($language, array_column($first?->versions($site) ?? [], 'language'), true)) {
                $taken[$at] = true;
            }
        }

        $pages = array_diff_key($starter, $taken);

        $violations = $this->save($settings, $pages, $site->revision, dryRun: true);

        if ($violations === [] && ! $dryRun) {
            try {
                DB::transaction(function () use ($settings, $pages, $site): void {
                    if (($violations = $this->save($settings, $pages, $site->revision, dryRun: false)) !== []) {
                        throw ValidationException::withMessages(array_column($violations, 'message'));
                    }
                });
            } catch (ValidationException) {
                throw new RuntimeException('The site changed in the meantime. Nothing was created: run the command again.');
            }
        }

        return [
            'created' => $violations === [] ? [...array_keys($lists), ...array_keys($pages)] : [],
            'kept' => [...array_values(array_diff(Site::BLOCKS, array_keys($lists))), ...array_keys(array_diff_key($starter, $pages))],
            'violations' => $violations,
        ];
    }

    /**
     * @param  array<string, list<stdClass>|stdClass>  $settings
     * @param  array<string, array{title: string, blocks: list<stdClass>, language?: string, translation_of?: string}>  $pages  by path
     * @return list<Violation>
     */
    private function save(array $settings, array $pages, int $revision, bool $dryRun): array
    {
        $violations = $settings === [] ? [] : $this->call($this->saveSite, [...$settings, 'revision' => $revision, 'dry_run' => $dryRun]);

        foreach ($pages as $path => $page) {
            foreach ($this->call($this->savePage, ['path' => $path, ...$page, 'dry_run' => $dryRun]) as $violation) {
                $violations[] = new Violation("page $path", $violation->path, $violation->rule, $violation->message, $violation->found);
            }
        }

        return $violations;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<Violation>
     */
    private function call(SavePage|SaveSite $tool, array $arguments): array
    {
        return app()->call([$tool, 'run'], ['request' => new Request($arguments)])->getStructuredContent()['violations'] ?? [];
    }

    /**
     * The header, which on a site with more than one language ends with the change of language.
     *
     * @return list<stdClass>
     */
    private function header(string $start, Site $site): array
    {
        $blocks = $this->blocks('header', $start);

        if ((array) $site->languages !== []) {
            $row = $blocks[0]->children[0];
            // Columns would give the languages as much room as the links.
            $row->type = 'core/stack';
            $row->props = (object) ['direction' => 'row', 'gap' => 'lg', 'grow' => 'first'];
            $row->children[] = (object) ['id' => 'languages', 'type' => 'core/language-switch', 'version' => 1, 'props' => new stdClass, 'children' => []];
        }

        return $blocks;
    }

    /**
     * The contact page, with the form only when its module is installed and its block is published.
     *
     * @return list<stdClass>
     */
    private function contact(string $start): array
    {
        $hasForm = in_array('contact', $this->modules->names(), true) && isset($this->registry->blocks['contact/form']);

        $blocks = $this->blocks('contact', $start);

        if (! $hasForm) {
            $row = $blocks[0]->children[0];
            $row->children = array_values(array_filter($row->children, fn (stdClass $block): bool => $block->id !== 'form'));
        }

        return $blocks;
    }

    /**
     * @param  string  $start  of the paths that the links lead to, such as "/en"
     * @return list<stdClass>
     */
    private function blocks(string $name, string $start): array
    {
        return $this->read(resource_path("starter/$name.json"), $start);
    }

    /**
     * @return list<stdClass>
     */
    private function read(string $file, string $start): array
    {
        $json = File::get($file);

        if ($start !== '') {
            $json = (string) preg_replace(['~(href": "/)~i', '~(href": "/[^"]+)/"~i'], ['$1'.substr($start, 1).'/', '$1"'], $json);
        }

        return json_decode($json, flags: JSON_THROW_ON_ERROR);
    }
}
