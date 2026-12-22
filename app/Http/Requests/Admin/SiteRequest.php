<?php

namespace App\Http\Requests\Admin;

use App\Site;
use App\Theme;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Narvi\Core\Pages\PageValidator;

class SiteRequest extends PageBlocksRequest
{
    protected const array LISTS = Site::BLOCKS;

    public function rules(): array
    {
        return ['revision' => ['required', 'integer'], ...Site::rules()];
    }

    /**
     * The blocks as in a page, and the theme when it is sent, under keys such as "theme/band/light".
     *
     * @return list<Closure(Validator): void>
     */
    public function after(PageValidator $pages): array
    {
        return [...parent::after($pages), function (Validator $validator): void {
            foreach ($this->has('theme') ? Theme::violations($this->blocks('theme')) : [] as $violation) {
                $validator->errors()->add('theme'.$violation->path, $violation->message);
            }
        }];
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
            ...$this->has('theme') ? ['theme' => $this->blocks('theme')] : [],
        ];
    }
}
