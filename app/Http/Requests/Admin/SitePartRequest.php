<?php

namespace App\Http\Requests\Admin;

/**
 * The header or the footer of the site, whichever the address names, under its own name as in save_site of the MCP server.
 */
class SitePartRequest extends PageBlocksRequest
{
    public function rules(): array
    {
        return ['revision' => ['required', 'integer']];
    }

    protected function lists(): array
    {
        return [$this->route('part')];
    }
}
