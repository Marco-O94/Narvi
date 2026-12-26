<?php

namespace App\Rules;

use App\Languages;
use App\Site;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * One of App\Languages, or a tag that the site already has: it may be from before that list.
 */
class LanguageTag implements ValidationRule
{
    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || (! isset(Languages::names()[$value]) && ! in_array($value, Site::current()->allLanguages(), true))) {
            $fail('The :attribute must be one of these language tags: '.implode(', ', array_keys(Languages::names())).'.');
        }
    }
}
