<?php

namespace App\Http\Requests\Admin;

use Narvi\Core\Pages\PageValidator;
use stdClass;

/**
 * The template of pages that the address names, as "template".
 */
class SiteTemplateRequest extends PageBlocksRequest
{
    /** @var list<stdClass> the blocks to store, once validated */
    public private(set) array $stored = [];

    public function rules(): array
    {
        return ['revision' => ['required', 'integer']];
    }

    protected function lists(): array
    {
        return ['template'];
    }

    protected function violations(string $list, PageValidator $pages): array
    {
        $blocks = $this->blocks($list);
        $violations = $pages->checkTemplate($blocks);

        if ($violations === []) {
            [$this->stored, , $violations] = $pages->inSections($blocks);
        }

        return $violations;
    }
}
