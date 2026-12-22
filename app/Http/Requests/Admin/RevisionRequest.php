<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A change without content: publish, unpublish, delete or restore. See App\RevisionConflict.
 */
class RevisionRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['revision' => ['required', 'integer']];
    }
}
