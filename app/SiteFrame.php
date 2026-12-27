<?php

namespace App;

use App\Models\Page;
use Illuminate\Support\Facades\Log;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Pages\PageValidator;
use stdClass;

/**
 * The header and the footer of the site as they are shown around a page, on the public site and in the builder.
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
     * The texts of the header and of the footer that a language shows as the site has them, for who translates them: each once, in the order of the
     * blocks.
     *
     * @param  Site  $site  in one of its other languages: see Site::in()
     * @return list<array{part: string, text: string, translation: string|null, schemas: list<stdClass>}> with the schemas of the props that hold it
     */
    public function texts(Site $site): array
    {
        $texts = [];

        foreach ($site->borrowed() as $part) {
            foreach ($this->texts->in($this->validBlocks($part, $site->{$part})) as $text => $schemas) {
                $texts[$text] ??= ['part' => $part, 'text' => (string) $text, 'translation' => $site->texts->{$site->language}->{$text} ?? null, 'schemas' => []];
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
