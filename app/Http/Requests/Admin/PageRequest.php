<?php

namespace App\Http\Requests\Admin;

use App\Models\Page;
use App\Rules\LibraryImage;
use App\Rules\PagePath;
use Illuminate\Validation\Rule;
use Narvi\Core\Pages\PageValidator;
use stdClass;

class PageRequest extends PageBlocksRequest
{
    /** @var list<stdClass> the blocks to store, once validated */
    private array $stored = [];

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
            'layout' => ['sometimes', 'required', Rule::in(Page::LAYOUTS)],
            'keep_redirect' => ['boolean:strict'],
        ];
    }

    /**
     * A draft may be unfinished, and a public page may not.
     */
    protected function violations(string $list, PageValidator $pages): array
    {
        $blocks = $this->blocks($list);
        $page = $this->route('page');
        $violations = ($page instanceof Page ? $page : new Page)->blockViolations($blocks, $pages);

        if ($violations === []) {
            [$this->stored, , $violations] = $pages->inSections($blocks);
        }

        return $violations;
    }

    /**
     * What to store, once validated.
     *
     * @return array<string, mixed>
     */
    public function page(): array
    {
        return [...$this->safe()->only(['title', 'path', 'description', 'share_image', 'noindex', 'layout']), 'blocks' => $this->stored];
    }
}
