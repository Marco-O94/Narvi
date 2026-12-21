<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A well-formed BCP 47 language tag. That its parts are registered is not checked.
 */
class LanguageTag implements ValidationRule
{
    private const string PATTERN = '/^
        (?:[a-z]{2,3}(?:-[a-z]{3}){0,3}|[a-z]{4,8})   # language
        (?:-[a-z]{4})?                                # script
        (?:-(?:[a-z]{2}|\d{3}))?                      # region
        (?:-(?:[a-z\d]{5,8}|\d[a-z\d]{3}))*           # variants
        (?:-[a-wyz\d](?:-[a-z\d]{2,8})+)*             # extensions
        (?:-x(?:-[a-z\d]{1,8})+)?                     # private use
    $/xiD';

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || strlen($value) > 35 || preg_match(self::PATTERN, $value) !== 1) {
            $fail('The :attribute must be a language tag, such as "en", "it" or "pt-BR", up to 35 characters.');
        }
    }
}
