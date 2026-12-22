<?php

namespace App\Http\Requests\Admin;

use App\Site;

class SiteRequest extends PageBlocksRequest
{
    protected const array LISTS = Site::BLOCKS;

    public function rules(): array
    {
        return ['revision' => ['required', 'integer'], ...Site::rules()];
    }

    /**
     * What to store, once validated.
     *
     * @return array<string, mixed>
     */
    public function site(): array
    {
        return [
            ...$this->safe()->only(array_keys(Site::rules())),
            'header' => $this->blocks('header'),
            'footer' => $this->blocks('footer'),
        ];
    }
}
