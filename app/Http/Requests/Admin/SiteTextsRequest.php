<?php

namespace App\Http\Requests\Admin;

use App\Site;
use Narvi\Core\Pages\PageValidator;

/**
 * The translated texts of the header, of the footer and of the templates, as "texts" of save_site of the MCP server takes them.
 */
class SiteTextsRequest extends PageBlocksRequest
{
    public function rules(): array
    {
        return ['revision' => ['required', 'integer']];
    }

    protected function lists(): array
    {
        return ['texts'];
    }

    protected function violations(string $list, PageValidator $pages): array
    {
        return Site::violations([$list => $this->texts()], $pages);
    }

    /**
     * What to store, once validated.
     */
    public function texts(): mixed
    {
        return Site::current()->withTexts($this->blocks('texts'));
    }
}
