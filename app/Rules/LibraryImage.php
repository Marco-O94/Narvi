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
            $fail(__('rules.library_image'));
        } elseif ($this->square !== null && ($media->width !== $media->height || $media->width < $this->square)) {
            $fail(__('rules.square_image', ['side' => $this->square, 'width' => $media->width, 'height' => $media->height]));
        }
    }
}
