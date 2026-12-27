<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TokenRequest extends FormRequest
{
    /** What the token of each scope can do. The last one names the scope. */
    public const array SCOPES = [
        'read' => ['read'],
        'write' => ['read', 'write'],
        'admin' => ['read', 'write', 'admin'],
    ];

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $scopes = array_keys(self::SCOPES);

        return [
            // PostgreSQL refuses NUL characters in text.
            'name' => ['required', 'string', 'max:255', 'not_regex:/\x00/'],
            'scope' => ['required', Rule::in($this->user()?->can('administer') ? $scopes : array_diff($scopes, ['admin']))],
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['expires_on.after_or_equal' => __('Choose today or a later day.')];
    }
}
