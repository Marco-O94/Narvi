<?php

namespace App\Http\Requests\Settings;

use App\Models\AuthProvider;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class AuthProviderUpdateRequest extends FormRequest
{
    /**
     * Accept the domains as one string ("acme.com, example.org") and normalise them.
     */
    protected function prepareForValidation(): void
    {
        $domains = $this->input('allowed_domains', []);

        if (is_string($domains)) {
            $domains = preg_split('/[\s,;]+/', $domains, flags: PREG_SPLIT_NO_EMPTY) ?: [];
        }

        if (is_array($domains)) {
            $domains = array_values(array_unique(array_map(
                fn (mixed $domain): mixed => is_string($domain) ? Str::lower(ltrim(trim($domain), '@')) : $domain,
                $domains,
            )));
        }

        $this->merge([
            'allowed_domains' => $domains,
            'enabled' => $this->boolean('enabled'),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $hasSecret = filled(
            AuthProvider::query()->where('driver', $this->route('driver'))->first()?->client_secret
        );

        return [
            'enabled' => ['boolean'],
            'client_id' => ['nullable', 'required_if_accepted:enabled', 'string', 'max:255'],
            // Left empty, the stored secret is kept.
            'client_secret' => ['nullable', $hasSecret ? 'sometimes' : 'required_if_accepted:enabled', 'string', 'max:1000'],
            // An enabled provider with no domains would let nobody in; one with any domain would let everybody in.
            'allowed_domains' => ['array', 'max:50', 'required_if_accepted:enabled'],
            'allowed_domains.*' => ['string', 'max:253', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'allowed_domains.*.regex' => __('Each domain must look like example.com.'),
            'allowed_domains.required_if_accepted' => __('Add at least one allowed email domain before enabling the provider.'),
        ];
    }
}
