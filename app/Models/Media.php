<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An uploaded image. The web server serves the file, so its name and extension are always chosen by the server.
 *
 * @property int $id
 * @property string $path on the "public" disk
 * @property string $name the client's file name, for display only
 * @property string $mime_type
 * @property int $size in bytes
 * @property int $width
 * @property int $height
 * @property string|null $alt
 * @property int|null $uploaded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['path', 'name', 'mime_type', 'size', 'width', 'height', 'alt', 'uploaded_by'])]
class Media extends Model
{
    /** The images accepted, with the extension each is stored under. SVG is left out: it can carry script. */
    public const array EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/avif' => 'avif',
    ];

    /**
     * The address of the file on the site: what a block stores.
     */
    public function src(): string
    {
        return "/storage/$this->path";
    }
}
