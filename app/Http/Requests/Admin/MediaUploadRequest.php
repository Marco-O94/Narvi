<?php

namespace App\Http\Requests\Admin;

use App\Models\Media;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class MediaUploadRequest extends FormRequest
{
    public const int MAX_KILOBYTES = 10240;

    /** The longest side, in pixels: a small file can hold an image that takes gigabytes to show. */
    public const int MAX_SIDE = 8192;

    /**
     * Every rule reads the content: the name and the MIME type sent by the client say nothing.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $side = self::MAX_SIDE;

        return ['file' => [
            'bail',
            'required',
            'file',
            'max:'.self::MAX_KILOBYTES,
            'mimetypes:'.implode(',', array_keys(Media::EXTENSIONS)),
            "dimensions:min_width=1,min_height=1,max_width=$side,max_height=$side",
            // An image can hold markup too. What makes it harmless is the extension the server gives it, but
            // no photo needs this.
            function (string $attribute, UploadedFile $value, Closure $fail): void {
                if (preg_match('~<(?:!doctype|html|head|body|script|svg|iframe)\b|<\?php~i', $value->getContent()) !== 0) {
                    $fail(__('The image contains HTML or code.'));
                }
            },
        ]];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.uploaded' => __('The upload failed. The file may be larger than PHP accepts: see upload_max_filesize.'),
            'file.max' => __('The image must be 10 MB at most.'),
            'file.mimetypes' => __('The file must be a JPEG, PNG, WebP, GIF or AVIF image.'),
            'file.dimensions' => __('The image must be readable, and :side pixels at most on each side.', ['side' => self::MAX_SIDE]),
        ];
    }
}
