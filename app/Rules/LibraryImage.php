<?php

namespace App\Rules;

use App\Models\Media;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * The address of an image of the media library, as Media::src() gives it.
 */
class LibraryImage implements ValidationRule
{
    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || Media::findBySrc($value) === null) {
            $fail('The :attribute must be the address of an image of the media library, such as "/storage/media/photo.jpg".');
        }
    }
}
