<?php

namespace App;

use App\Models\Page;
use Illuminate\Support\Facades\Log;
use Narvi\Core\Blocks\Actions;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Pages\PageValidator;
use Narvi\Core\Pages\Sections;
use stdClass;
use Throwable;

/**
 * The header and the footer of the site as they are shown around a page, on the public site and in the builder, and the template of a module that
 * goes around the content of some pages: see Modules::pageTemplate(). Whoever reads what a page shows, and not what it stores, asks here.
 */
final readonly class SiteFrame
{
    public function __construct(
        private PageValidator $validator,
        private LiveData $liveData,
        private Modules $modules,
        private BlockRegistry $registry,
        private BlockTexts $texts,
    ) {}

    /**
     * @param  Site  $site  in the language of the page: see Site::in()
     * @param  Page|null  $page  the one that they are around, for the blocks with a source
     * @param  bool  $runs  for a public page and for the builder: see BlockRegistry::expand()
     * @return array{header: list<stdClass>, footer: list<stdClass>} with composites expanded
     */
    public function of(Site $site, ?Page $page = null, bool $runs = false): array
    {
        $shown = function (string $part) use ($site, $page, $runs): array {
            // Expanded before, because the tree of a composite can hold texts too.
            $blocks = array_map($this->registry->expand(...), $this->validBlocks($part, $site->{$part}));

            return $this->liveData->expand(
                in_array($part, $site->borrowed(), true) ? $this->texts->translate($blocks, $site->texts->{$site->language} ?? new stdClass, $site->language) : $blocks,
                $site->language,
                $page,
                $runs,
            );
        };

        return ['header' => $shown('header'), 'footer' => $shown('footer')];
    }

    /**
     * What a header or a footer is built from: its own blocks, or all that the pages show now in a language that has none.
     *
     * @param  Site  $site  in the language of the pages: see Site::in()
     * @param  'header'|'footer'  $part
     * @return list<stdClass>
     */
    public function start(Site $site, string $part): array
    {
        return in_array($part, $site->borrowed(), true) ? $this->texts->start($site->{$part}, $site->texts->{$site->language} ?? new stdClass, $site->language) : $site->{$part};
    }

    /**
     * The template that a page is inside, as "<module>/<name>". Never for the layout "blank", where the page holds everything.
     */
    public function templateOf(Page $page): ?string
    {
        return $this->templatesOf([$page])[0] ?? null;
    }

    /**
     * The same for many pages, with one question to each module.
     *
     * @param  array<int, Page>  $pages
     * @return array<int, string> by the keys of the pages, without those that have none
     */
    public function templatesOf(array $pages): array
    {
        $pages = array_filter($pages, fn (Page $page): bool => $page->layout !== 'blank');
        $found = [];

        foreach ($this->modules->templates() as $name => $template) {
            try {
                $found += array_fill_keys(array_keys($template['wears']($pages)), $name);
            } catch (Throwable $exception) {
                // Losing the template is better for a visitor than losing the page.
                Theme::hourly("template-$name", fn () => report($exception));
            }
        }

        return $found;
    }

    /**
     * The blocks of a template as they are stored: those that the site saved, or else those that the module gives, in the language of the site.
     *
     * @param  string  $name  one of Modules::templates()
     * @param  Site  $site  in the language of the page: see Site::in()
     * @return list<stdClass>
     */
    public function templateBlocks(string $name, Site $site): array
    {
        return $site->templates->{$name} ?? $this->ofModule($name, $site->language);
    }

    /**
     * @return list<stdClass>
     */
    private function ofModule(string $name, string $language): array
    {
        return rescue(
            fn (): array => $this->modules->templates()[$name]['blocks']($language),
            function (Throwable $exception) use ($name): array {
                Theme::hourly("template-$name", fn () => report($exception));

                return [];
            },
            report: false,
        );
    }

    /**
     * The translations of the texts of a saved template: those of the site, and for the words that are still those of the module its own.
     *
     * @param  Site  $site  in one of its other languages: see Site::in()
     */
    private function translations(string $name, Site $site): stdClass
    {
        $words = $this->texts->pairs($this->ofModule($name, Site::current()->language), $this->ofModule($name, $site->language));

        // Not "...", which would count a text such as "24" from 0.
        return (object) array_replace($words, (array) ($site->texts->{$site->language} ?? []));
    }

    /**
     * What a template puts above and below the content of a page in this language, with composites expanded.
     *
     * @param  string  $name  one of Modules::templates()
     * @param  Site  $site  in the language of the page: see Site::in()
     * @return array{before: list<stdClass>, after: list<stdClass>}
     */
    public function template(string $name, Site $site): array
    {
        $blocks = array_map($this->registry->expand(...), $this->validBlocks("template $name", $this->templateBlocks($name, $site)));

        // Those of the module are written in the language already.
        if (isset($site->templates->{$name}, $site->languages->{$site->language})) {
            $blocks = $this->texts->translate($blocks, $this->translations($name, $site), $site->language);
        }

        $blocks = array_map(self::apart(...), $blocks);
        $place = array_search(Sections::CONTENT, array_column($blocks, 'type'), true);

        return $place === false ? ['before' => $blocks, 'after' => []] : ['before' => array_slice($blocks, 0, $place), 'after' => array_slice($blocks, $place + 1)];
    }

    /**
     * What is around the content of a page, inside the header and the footer: nothing for one without a template.
     *
     * @return array{before: list<stdClass>, after: list<stdClass>}
     */
    public function around(Page $page): array
    {
        $name = $this->templateOf($page);

        return $name === null ? ['before' => [], 'after' => []] : $this->template($name, Site::current()->in($page->language));
    }

    /**
     * All the blocks that a page shows between the header and the footer, for who reads them. Those of the template are expanded.
     *
     * @return list<stdClass>
     */
    public function dress(Page $page): array
    {
        ['before' => $before, 'after' => $after] = $this->around($page);

        return [...$before, ...$page->blocks, ...$after];
    }

    /**
     * The block of a template with ids that no block of a page can have, also when the page is a copy of the template. Its actions follow them.
     */
    private static function apart(stdClass $node): stdClass
    {
        // A "~" is in no id that a page can store.
        $apart = fn (string $id): string => "~template/$id";

        return (object) [
            ...(array) $node,
            ...isset($node->id) ? ['id' => $apart($node->id)] : [],
            'props' => Actions::retarget($node->props, $apart),
            'children' => array_map(self::apart(...), $node->children),
            ...isset($node->fallback) ? ['fallback' => self::apart($node->fallback)] : [],
        ];
    }

    /**
     * The texts of the header, of the footer and of the saved templates that a language shows as the site has them, for who translates them: each once,
     * in the order of the blocks. A word of the module that a template still has is translated already.
     *
     * @param  Site  $site  in one of its other languages: see Site::in()
     * @return list<array{part: string, text: string, translation: string|null, schemas: list<stdClass>}> with the schemas of the props that hold it. The part is "header", "footer" or "template"
     */
    public function texts(Site $site): array
    {
        $texts = [];

        $own = $site->texts->{$site->language} ?? new stdClass;
        $lists = array_combine($site->borrowed(), array_map(fn (string $part): array => [$site->{$part}, $own], $site->borrowed()));

        foreach (array_intersect_key((array) $site->templates, $this->modules->templates()) as $name => $blocks) {
            $lists["template $name"] = [$blocks, $this->translations($name, $site)];
        }

        foreach ($lists as $list => [$blocks, $translations]) {
            foreach ($this->texts->in($this->validBlocks($list, $blocks)) as $text => $schemas) {
                $texts[$text] ??= ['part' => explode(' ', $list)[0], 'text' => (string) $text, 'translation' => $translations->{$text} ?? null, 'schemas' => []];
                array_push($texts[$text]['schemas'], ...$schemas);
            }
        }

        return array_values($texts);
    }

    /**
     * The blocks that are still valid: one may have been changed or removed since they were saved,
     * and losing one block is better for a visitor than losing the page. One that is not there stays, for LiveData to
     * leave out with what holds nothing else.
     *
     * @param  string  $owner  where the blocks are stored, for the log
     * @param  list<stdClass>  $blocks
     * @param  bool  $isExample  of one block, where what a press acts on is not there
     * @return list<stdClass>
     */
    public function validBlocks(string $owner, array $blocks, bool $isExample = false): array
    {
        $violations = $isExample ? $this->validator->checkExample($blocks) : $this->validator->check($blocks);

        if ($violations === []) {
            return $blocks;
        }

        // Whoever turned a module off was told which pages lose a block.
        $unexpected = array_values(array_filter($violations, fn (Violation $violation): bool => $violation->rule !== 'reference'
            || ! in_array(explode('/', (string) $violation->found)[0], $this->modules->off, true)));

        if ($unexpected !== []) {
            Log::error("The $owner has blocks that are not valid, left out of the public site.", ['violations' => $unexpected]);
        }

        $violations = array_filter($violations, fn (Violation $violation): bool => $violation->rule !== 'reference');

        return array_values(array_filter(
            $blocks,
            fn (stdClass $block, int $index): bool => ! array_any(
                $violations,
                fn (Violation $violation): bool => $violation->path === '' || str_starts_with($violation->path.'/', "/$index/"),
            ),
            ARRAY_FILTER_USE_BOTH,
        ));
    }
}
