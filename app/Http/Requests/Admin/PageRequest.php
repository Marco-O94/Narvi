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
        $page = $this->route('page');

        return [
            ...($page === null ? [] : ['revision' => ['required', 'integer']]),
            ...self::written($page instanceof Page ? $page : null),
            'noindex' => ['boolean:strict'],
            'layout' => ['sometimes', 'required', Rule::in(Page::LAYOUTS)],
            'keep_redirect' => ['boolean:strict'],
        ];
    }

    /**
     * The rules of what is written about a page, which the builder also checks before a save.
     *
     * @return array<string, list<mixed>>
     */
    public static function written(?Page $page): array
    {
        // PostgreSQL refuses NUL characters in text.
        $noNul = 'not_regex:/\x00/';

        return [
            'title' => ['required', 'string', 'max:255', $noNul],
            'seo_title' => ['nullable', 'string', 'max:255', $noNul],
            'path' => ['bail', 'required', new PagePath, Rule::unique('pages')->ignore($page)->withoutTrashed()],
            'description' => ['nullable', 'string', $noNul],
            'share_image' => ['nullable', new LibraryImage],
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
        return [...$this->safe()->only(['title', 'seo_title', 'path', 'description', 'share_image', 'noindex', 'layout']), 'blocks' => $this->stored];
    }
}
