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
     * @param  int|null  $square  the least side in pixels of an image that must be square, or null for any image
     */
    public function __construct(private readonly ?int $square = null) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $media = is_string($value) ? Media::findBySrc($value) : null;

        if ($media === null) {
            $fail('The :attribute must be the address of an image of the media library, such as "/storage/media/photo.jpg".');
        } elseif ($this->square !== null && ($media->width !== $media->height || $media->width < $this->square)) {
            $fail("The :attribute must be a square image of at least $this->square x $this->square pixels: this one has $media->width x $media->height.");
        }
    }
}
