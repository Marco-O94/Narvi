<?php

namespace App;

use App\Models\Page;
use Illuminate\Support\Facades\Log;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Pages\PageValidator;
use stdClass;

/**
 * The header and the footer of the site as they are shown around a page, on the public site and in the builder.
 */
final readonly class SiteFrame
{
    public function __construct(private PageValidator $validator, private LiveData $liveData, private Modules $modules) {}

    /**
     * @param  Site  $site  in the language of the page: see Site::in()
     * @param  Page|null  $page  the one that they are around, for the blocks with a source
     * @return array{header: list<stdClass>, footer: list<stdClass>} with composites expanded
     */
    public function of(Site $site, ?Page $page = null): array
    {
        return [
            'header' => $this->liveData->expand($this->validBlocks('header', $site->header), $site->language, $page),
            'footer' => $this->liveData->expand($this->validBlocks('footer', $site->footer), $site->language, $page),
        ];
    }

    /**
     * The blocks that are still valid: one may have been changed or removed since they were saved,
     * and losing one block is better for a visitor than losing the page. One that is not there stays, for LiveData to
     * leave out with what holds nothing else.
     *
     * @param  string  $owner  where the blocks are stored, for the log
     * @param  list<stdClass>  $blocks
     * @return list<stdClass>
     */
    public function validBlocks(string $owner, array $blocks): array
    {
        $violations = $this->validator->check($blocks);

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
