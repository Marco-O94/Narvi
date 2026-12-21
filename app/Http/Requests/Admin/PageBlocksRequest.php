<?php

namespace App\Http\Requests\Admin;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Narvi\Core\Pages\PageValidator;

class PageBlocksRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * Report each violation under "blocks" followed by its JSON Pointer, such as "blocks/0/props/level".
     *
     * @return list<Closure(Validator): void>
     */
    public function after(PageValidator $pages): array
    {
        return [function (Validator $validator) use ($pages): void {
            foreach ($pages->check($this->blocks()) as $violation) {
                $validator->errors()->add('blocks'.$violation->path, $violation->message);
            }
        }];
    }

    /**
     * The submitted blocks. Read from the raw body because input() turns {} into [], trims strings and
     * replaces empty ones with null.
     */
    public function blocks(): mixed
    {
        return json_decode($this->getContent())->blocks ?? null;
    }
}
