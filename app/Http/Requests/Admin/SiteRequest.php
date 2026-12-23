<?php

namespace App\Http\Requests\Admin;

use App\Site;
use App\Theme;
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
     * The header, the footer and the theme when they are sent, under keys such as "theme/band/light".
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
            ...array_map($this->blocks(...), array_combine($this->lists(), $this->lists())),
            ...$this->has('theme') ? ['theme' => $this->blocks('theme')] : [],
        ];
    }
}
