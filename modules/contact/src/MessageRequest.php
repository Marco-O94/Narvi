<?php

namespace Narvi\Contact;

use App\PublicPage;
use Illuminate\Foundation\Http\FormRequest;

class MessageRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        // PostgreSQL refuses NUL characters and text that is not UTF-8, which does not match a pattern with /u.
        $text = 'regex:/^[^\x00]*$/Du';

        return [
            'name' => ['bail', 'required', 'string', $text, 'max:255'],
            'email' => ['bail', 'required', 'string', $text, 'email', 'max:255'],
            'message' => ['bail', 'required', 'string', $text, 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return app(PublicPage::class)->formMessages();
    }

    /**
     * Whether the field that people cannot see was filled in, as programs that fill in every field do. The assistant or the
     * browser extension of a person can do it too.
     */
    public function isSuspected(): bool
    {
        return $this->filled('website');
    }
}
