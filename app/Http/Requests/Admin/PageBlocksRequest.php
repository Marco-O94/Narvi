<?php

namespace App\Http\Requests\Admin;

use App\StoredText;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;

abstract class PageBlocksRequest extends FormRequest
{
    /**
     * @return list<string> the fields that are lists of blocks
     */
    protected function lists(): array
    {
        return ['blocks'];
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * Report each violation under the name of its list followed by its JSON Pointer, such as "blocks/0/props/level".
     *
     * @return list<Closure(Validator): void>
     */
    public function after(PageValidator $pages): array
    {
        return [function (Validator $validator) use ($pages): void {
            foreach ($this->lists() as $list) {
                foreach ($this->violations($list, $pages) as $violation) {
                    $validator->errors()->add($list.$violation->path, StoredText::ofViolation($violation->message));
                }
            }
        }];
    }

    /**
     * @return list<Violation>
     */
    protected function violations(string $list, PageValidator $pages): array
    {
        return $pages->check($this->blocks($list));
    }

    /**
     * The submitted blocks. Read from the raw body because input() turns {} into [], trims strings and
     * replaces empty ones with null.
     */
    public function blocks(string $list = 'blocks'): mixed
    {
        return json_decode($this->getContent())->{$list} ?? null;
    }
}
