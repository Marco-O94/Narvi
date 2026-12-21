<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class BlockPackageRequest extends FormRequest
{
    /**
     * No rule on the name or the MIME type: BlockPackage decides whether the file is a package.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['package' => ['required', 'file', 'max:2048']];
    }
}
