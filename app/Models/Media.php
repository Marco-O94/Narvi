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
 * @property int $width as the image is shown, once it has variants
 * @property int $height
 * @property string|null $alt
 * @property list<array{width: int, path: string, bytes: int}>|null $variants smaller copies on the same disk, made by App\MediaVariants; null when they could not be made or nobody tried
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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['variants' => 'array'];
    }

    /**
     * The address of the file on the site: what a block stores.
     */
    public function src(): string
    {
        return "/storage/$this->path";
    }

    /**
     * The image at an address that src() gives, or null.
     */
    public static function findBySrc(?string $src): ?self
    {
        return preg_match('~^/storage/(media/[\w.-]+)$~D', $src ?? '', $match) === 1 ? self::query()->firstWhere('path', $match[1]) : null;
    }

    /**
     * What the browser needs to choose a file, for each image of the library that is a value somewhere in these blocks.
     *
     * @param  array<mixed>  $blocks
     * @return array<string, array{width: int, height: int, variants: list<array{src: string, width: int}>}> by address
     */
    public static function images(array $blocks): array
    {
        preg_match_all('~"/storage/(media/[\w.-]+)"~', (string) json_encode($blocks, JSON_UNESCAPED_SLASHES), $paths);

        return $paths[1] === [] ? [] : self::query()
            ->whereIn('path', array_values(array_unique($paths[1])))
            ->get(['path', 'width', 'height', 'variants'])
            ->mapWithKeys(fn (self $media): array => [$media->src() => [
                'width' => $media->width,
                'height' => $media->height,
                'variants' => array_map(fn (array $variant): array => ['src' => "/storage/{$variant['path']}", 'width' => $variant['width']], $media->variants ?? []),
            ]])
            ->all();
    }
}
