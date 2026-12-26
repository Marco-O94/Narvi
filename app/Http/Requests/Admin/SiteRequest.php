<?php

namespace App\Http\Requests\Admin;

use App\Site;
use App\StoredText;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Narvi\Core\Pages\PageValidator;

class SiteRequest extends PageBlocksRequest
{
    /**
     * The screen of the settings sends neither: each has its own. See SitePartRequest.
     */
    protected function lists(): array
    {
        return array_values(array_filter(Site::BLOCKS, $this->has(...)));
    }

    public function rules(): array
    {
        return ['revision' => ['required', 'integer'], ...Site::rules()];
    }

    /**
     * The header, the footer, the other languages and the theme when they are sent, under keys such as "theme/band/light".
     *
     * @return list<Closure(Validator): void>
     */
    public function after(PageValidator $pages): array
    {
        return [...parent::after($pages), function (Validator $validator) use ($pages): void {
            $values = [
                'language' => $this->input('language'),
                ...$this->languages(),
                ...$this->has('theme') ? ['theme' => $this->blocks('theme')] : [],
            ];

            foreach (Site::violations($values, $pages) as $violation) {
                $validator->errors()->add($violation->file.$violation->path, StoredText::ofViolation($violation->message));
            }
        }];
    }

    /**
     * What changes of the other languages, as save_site of the MCP server takes it.
     *
     * @return array<string, mixed>
     */
    private function languages(): array
    {
        return $this->has('languages') ? ['languages' => Site::current()->withLanguages($this->blocks('languages'))] : [];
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
            ...array_map($this->blocks(...), array_combine($this->lists(), $this->lists())),
            ...$this->languages(),
            ...$this->has('theme') ? ['theme' => $this->blocks('theme')] : [],
        ];
    }
}
