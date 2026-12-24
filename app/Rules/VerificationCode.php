<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * The code by which a search engine knows the owner of a site: never the tag around it.
 */
class VerificationCode implements ValidationRule
{
    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^[A-Za-z0-9_=-]{1,255}$/D', $value) !== 1) {
            $fail('The :attribute must be only the code: what is between the quotes of content="..." in the tag, and not the tag. It has letters, digits, "-", "_" and "=".');
        }
    }
}
