<?php

namespace App\Http\Requests\Admin;

use App\Rules\PagePath;
use Illuminate\Validation\Rule;

class PageRequest extends PageBlocksRequest
{
    public function rules(): array
    {
        // PostgreSQL refuses NUL characters in text.
        $noNul = 'not_regex:/\x00/';

        return [
            'title' => ['required', 'string', 'max:255', $noNul],
            'path' => ['bail', 'required', new PagePath, Rule::unique('pages')->ignore($this->route('page'))],
            'description' => ['nullable', 'string', $noNul],
        ];
    }

    /**
     * What to store, once validated.
     *
     * @return array<string, mixed>
     */
    public function page(): array
    {
        return [...$this->safe()->only(['title', 'path', 'description']), 'blocks' => $this->blocks()];
    }
}
