<?php

namespace App;

use Illuminate\Support\Facades\Log;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Pages\PageValidator;
use stdClass;

/**
 * The header and the footer of the site as they are shown around a page, on the public site and in the page editor.
 */
final readonly class SiteFrame
{
    public function __construct(private PageValidator $validator, private BlockRegistry $registry) {}

    /**
     * @return array{header: list<stdClass>, footer: list<stdClass>} with composites expanded
     */
    public function of(Site $site): array
    {
        return [
            'header' => array_map($this->registry->expand(...), $this->validBlocks('header', $site->header)),
            'footer' => array_map($this->registry->expand(...), $this->validBlocks('footer', $site->footer)),
        ];
    }

    /**
     * The blocks that are still valid: one may have been changed or removed since they were saved,
     * and losing one block is better for a visitor than losing the page.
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

        Log::error("The $owner has blocks that are not valid, left out of the public site.", ['violations' => $violations]);

        return array_values(array_filter(
            $blocks,
            fn (int $index): bool => ! array_any(
                $violations,
                fn ($violation): bool => $violation->path === '' || str_starts_with($violation->path.'/', "/$index/"),
            ),
            ARRAY_FILTER_USE_KEY,
        ));
    }
}
