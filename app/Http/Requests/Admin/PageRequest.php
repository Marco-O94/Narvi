<?php

namespace App\Http\Requests\Admin;

use App\Rules\LibraryImage;
use App\Rules\PagePath;
use Illuminate\Validation\Rule;

class PageRequest extends PageBlocksRequest
{
    public function rules(): array
    {
        // PostgreSQL refuses NUL characters in text.
        $noNul = 'not_regex:/\x00/';

        return [
            ...($this->route('page') === null ? [] : ['revision' => ['required', 'integer']]),
            'title' => ['required', 'string', 'max:255', $noNul],
            'path' => ['bail', 'required', new PagePath, Rule::unique('pages')->ignore($this->route('page'))->withoutTrashed()],
            'description' => ['nullable', 'string', $noNul],
            'share_image' => ['nullable', new LibraryImage],
            'noindex' => ['boolean:strict'],
            'keep_redirect' => ['boolean:strict'],
        ];
    }

    /**
     * What to store, once validated.
     *
     * @return array<string, mixed>
     */
    public function page(): array
    {
        return [...$this->safe()->only(['title', 'path', 'description', 'share_image', 'noindex']), 'blocks' => $this->blocks()];
    }
}
