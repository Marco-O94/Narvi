<?php

namespace App\Http\Requests\Admin;

use App\Models\Page;
use App\Rules\LibraryImage;
use App\Rules\PagePath;
use App\StoredText;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use Narvi\Core\Pages\PageValidator;
use stdClass;

class PageRequest extends PageBlocksRequest
{
    private ?Page $page = null;

    /** PostgreSQL refuses NUL characters in text. */
    private const string NO_NUL = 'not_regex:/\x00/';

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
            'appearance' => ['sometimes', 'required', Rule::in(Page::APPEARANCES)],
            'theme' => ['nullable', 'array'],
            'keep_redirect' => ['boolean:strict'],
            'language' => ['nullable', 'string'],
            'translation_of' => ['nullable', 'string', self::NO_NUL],
        ];
    }

    /**
     * The rules of what is written about a page, which the builder also checks before a save.
     *
     * @return array<string, list<mixed>>
     */
    public static function written(?Page $page): array
    {
        return [
            'title' => ['required', 'string', 'max:255', self::NO_NUL],
            'seo_title' => ['nullable', 'string', 'max:255', self::NO_NUL],
            'path' => ['bail', 'required', new PagePath, Rule::unique('pages')->ignore($page)->withoutTrashed()],
            'description' => ['nullable', 'string', self::NO_NUL],
            'share_image' => ['nullable', new LibraryImage],
        ];
    }

    public function after(PageValidator $pages): array
    {
        return [...parent::after($pages), function (Validator $validator): void {
            $page = clone $this->target();
            // Not safe(), which stops here when another field is wrong, and says nothing of what is checked below.
            $page->fill([...in_array($layout = $this->input('layout'), Page::LAYOUTS, true) ? ['layout' => $layout] : [], ...$this->theme()]);

            foreach ($page->themeViolations() as $violation) {
                $validator->errors()->add($violation->file.$violation->path, StoredText::ofViolation($violation->message));
            }

            if ($validator->errors()->hasAny(['language', 'translation_of'])) {
                return;
            }

            foreach ($this->target()->placeInGroup($this->only(['language', 'translation_of'])) as $name => $message) {
                $validator->errors()->add($name, $message);
            }
        }];
    }

    /** The page that this request changes, or a new one. */
    private function target(): Page
    {
        $page = $this->route('page');

        return $this->page ??= $page instanceof Page ? $page : new Page;
    }

    /**
     * A draft may be unfinished, and a public page may not.
     */
    protected function violations(string $list, PageValidator $pages): array
    {
        $blocks = $this->blocks($list);
        $violations = $this->target()->blockViolations($blocks, $pages);

        if ($violations === []) {
            [$this->stored, , $violations] = $pages->inSections($blocks, ($this->input('layout') ?? $this->target()->layout) === 'blank');
        }

        return $violations;
    }

    /**
     * @return array{theme?: stdClass|null}
     */
    private function theme(): array
    {
        $theme = $this->blocks('theme');

        return $this->has('theme') ? ['theme' => $theme instanceof stdClass ? $theme : null] : [];
    }

    /**
     * What to store, once validated.
     *
     * @return array<string, mixed>
     */
    public function page(): array
    {
        return [...$this->safe()->only(['title', 'seo_title', 'path', 'description', 'share_image', 'noindex', 'layout', 'appearance']), ...$this->theme(), 'blocks' => $this->stored, ...$this->target()->only(['language', 'translation_group'])];
    }
}
