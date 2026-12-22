<?php

namespace App;

use App\Http\Requests\Admin\MediaUploadRequest;
use App\Models\Media;
use GdImage;
use Illuminate\Support\Facades\Storage;
use Imagick;
use RuntimeException;
use Throwable;

/**
 * Smaller WebP copies of an uploaded image, without its metadata, for the browser to choose from.
 */
final class MediaVariants
{
    /** In pixels. An image narrower than the last one also gets a copy at its own width, when that is over the first. */
    public const array WIDTHS = [480, 960, 1600];

    private const int QUALITY = 80;

    /**
     * Make the copies and record them. When that fails the image keeps the ones it had: they may be all that is left of
     * it. With none the site shows the original.
     *
     * @throws Throwable
     */
    public function generate(Media $media): void
    {
        $disk = Storage::disk('public');
        $recorded = array_column($media->variants ?? [], 'path');
        $written = [];

        try {
            $bytes = $disk->get($media->path);

            // Deleted before the copies were made: there is nothing to do.
            if ($bytes === null && Media::query()->whereKey($media->id)->doesntExist()) {
                return;
            }

            $bytes ?? throw new RuntimeException('The file is missing or cannot be read.');
            $values = ['variants' => []];

            if (! self::mustStayAsUploaded($media->mime_type, $bytes)) {
                $library = self::library($media->mime_type) ?? throw new RuntimeException("Neither GD nor Imagick can turn $media->mime_type into WebP on this server.");
                $image = self::$library($media->mime_type, $bytes);
                $values += ['width' => $image['width'], 'height' => $image['height']];

                foreach ($image['copies'] as $width => $webp) {
                    $written[] = $path = preg_replace('/\.\w+$/', "-$width.webp", $media->path);

                    if (! $disk->put($path, $webp)) {
                        throw new RuntimeException("Could not write [$path].");
                    }

                    $values['variants'][] = ['width' => $width, 'path' => $path, 'bytes' => strlen($webp)];
                }
            }

            // Deleted in the meantime: the files made here belong to nobody.
            if (Media::query()->whereKey($media->id)->update($values) === 0) {
                $disk->delete([...$recorded, ...$written]);
            }
        } catch (Throwable $exception) {
            $disk->delete(array_diff($written, $recorded));

            if (! array_any($recorded, $disk->exists(...))) {
                Media::query()->whereKey($media->id)->update(['variants' => null]);
            }

            throw $exception;
        }
    }

    /**
     * What can read this type of image and write WebP on this server.
     *
     * @return 'gd'|'imagick'|null
     */
    public static function library(string $mimeType): ?string
    {
        if (extension_loaded('gd')) {
            $needed = IMG_WEBP | ['image/jpeg' => IMG_JPG, 'image/png' => IMG_PNG, 'image/webp' => IMG_WEBP, 'image/gif' => IMG_GIF, 'image/avif' => IMG_AVIF][$mimeType];

            if ((imagetypes() & $needed) === $needed) {
                return 'gd';
            }
        }

        return extension_loaded('imagick') && Imagick::queryFormats('WEBP') !== [] && Imagick::queryFormats(self::format($mimeType)) !== []
            ? 'imagick'
            : null;
    }

    /**
     * @return array{width: int, height: int, copies: array<int, string>} the size as it is shown, and the WebP by width
     */
    public static function gd(string $mimeType, string $bytes): array
    {
        [$width, $height] = self::size($bytes);

        // Running out of memory cannot be caught, so ask first: 4 bytes for each pixel of the original and of the
        // two largest copies it works on. About 420 MB at most, for 8192 x 8192 pixels.
        $needed = memory_get_usage() + 4 * $width * $height + 128 * 1024 ** 2;

        if (self::memoryLimit() < $needed) {
            @ini_set('memory_limit', (string) $needed);

            if (self::memoryLimit() < $needed) {
                throw new RuntimeException("An image of $width x $height pixels needs more memory than PHP may use: see memory_limit.");
            }
        }

        // Silenced: a browser shows an image with a small defect too, and what cannot be read is false.
        $image = @imagecreatefromstring($bytes) ?: throw new RuntimeException('GD cannot read the image.');

        $orientation = self::orientation($mimeType, $bytes);
        $isTurned = $orientation >= 5;
        [$width, $height] = $isTurned ? [$height, $width] : [$width, $height];
        $copies = [];

        // From the largest, and each from the one before: turning and shrinking the original every time is slow.
        foreach (array_reverse(self::widths($width)) as $target) {
            $targetHeight = max(1, (int) round($height * $target / $width));

            if ($copies === []) {
                $image = $isTurned ? self::resample($image, $targetHeight, $target) : self::resample($image, $target, $targetHeight);

                if (in_array($orientation, [2, 4, 5, 7], true)) {
                    imageflip($image, IMG_FLIP_HORIZONTAL);
                }

                // Counterclockwise.
                $angle = [3 => 180, 4 => 180, 5 => 90, 8 => 90, 6 => 270, 7 => 270][$orientation] ?? 0;
                $image = $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: throw new RuntimeException('GD cannot turn the image.'));
            } else {
                $image = self::resample($image, $target, $targetHeight);
            }

            $stream = fopen('php://memory', 'w+') ?: throw new RuntimeException('PHP cannot write to memory.');

            if (! imagewebp($image, $stream, self::QUALITY)) {
                throw new RuntimeException('GD cannot write WebP.');
            }

            $copies[$target] = (string) stream_get_contents($stream, offset: 0);
        }

        return ['width' => $width, 'height' => $height, 'copies' => array_reverse($copies, true)];
    }

    /**
     * @return array{width: int, height: int, copies: array<int, string>} the size as it is shown, and the WebP by width
     */
    public static function imagick(string $mimeType, string $bytes): array
    {
        self::size($bytes);

        // The header that was just read can lie about what a frame of a GIF holds.
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_WIDTH, MediaUploadRequest::MAX_SIDE);
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_HEIGHT, MediaUploadRequest::MAX_SIDE);
        // It takes up to 16 bytes for each pixel: over this it works in a temporary file.
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_MEMORY, 256 * 1024 ** 2);
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_MAP, 0);

        $image = new Imagick;
        // Naming the format keeps ImageMagick from guessing one that runs other programs.
        $image->readImageBlob($bytes, self::format($mimeType).':image');
        $image->setImageOrientation(self::orientation($mimeType, $bytes));
        $image->autoOrient();

        if ($image->getImageColorspace() === Imagick::COLORSPACE_CMYK) {
            $image->transformImageColorspace(Imagick::COLORSPACE_SRGB);
        }

        [$width, $height] = [$image->getImageWidth(), $image->getImageHeight()];
        $copies = [];

        foreach (self::widths($width) as $target) {
            $copy = clone $image;
            $copy->resizeImage($target, max(1, (int) round($height * $target / $width)), Imagick::FILTER_TRIANGLE, 1);
            $copy->stripImage();
            $copy->setImageFormat('webp');
            $copy->setImageCompressionQuality(self::QUALITY);
            $copies[$target] = $copy->getImageBlob();
        }

        return ['width' => $width, 'height' => $height, 'copies' => $copies];
    }

    /**
     * An animation would stop, and AVIF has its own way to turn an image that GD ignores.
     */
    private static function mustStayAsUploaded(string $mimeType, string $bytes): bool
    {
        return match ($mimeType) {
            // One graphic control extension for each frame.
            'image/gif' => preg_match_all('/\x21\xF9\x04.{4}\x00/s', $bytes) > 1,
            'image/png' => str_contains($bytes, 'acTL'),
            // The animation flag of the extended header.
            'image/webp' => substr($bytes, 12, 4) === 'VP8X' && (ord($bytes[20] ?? "\0") & 2) !== 0,
            'image/avif' => str_contains(substr($bytes, 0, 64), 'avis') || str_contains($bytes, 'irot') || str_contains($bytes, 'imir'),
            default => false,
        };
    }

    /**
     * The size in the header, read before anything is decoded: a small file can hold an image that fills the memory.
     *
     * @return array{int, int}
     */
    private static function size(string $bytes): array
    {
        [$width, $height] = @getimagesizefromstring($bytes) ?: throw new RuntimeException('The file is not an image that can be read.');
        $side = MediaUploadRequest::MAX_SIDE;

        if ($width < 1 || $height < 1 || $width > $side || $height > $side) {
            throw new RuntimeException("The image has $width x $height pixels: $side at most on each side.");
        }

        return [$width, $height];
    }

    /**
     * @return list<int>
     */
    private static function widths(int $width): array
    {
        return $width <= self::WIDTHS[0] ? [] : array_values(array_unique(array_map(fn (int $target): int => min($target, $width), self::WIDTHS)));
    }

    private static function resample(GdImage $image, int $width, int $height): GdImage
    {
        $copy = imagecreatetruecolor(max(1, $width), max(1, $height));
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        return $copy;
    }

    /**
     * How a camera was held, 1 to 8, from the EXIF data. Read here because the exif extension reads only that of JPEG,
     * and only for the types that browsers turn: Chrome shows a WebP as it is stored.
     *
     * @return int<1, 8>
     */
    private static function orientation(string $mimeType, string $bytes): int
    {
        if (! in_array($mimeType, ['image/jpeg', 'image/png'], true)
            || preg_match('/(?:Exif\0\0|eXIf)\K(?:II\*\0|MM\0\*)/', $bytes, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return 1;
        }

        $exif = substr($bytes, $match[0][1], 65536);
        [$short, $long] = $exif[0] === 'I' ? ['v', 'V'] : ['n', 'N'];
        $read = fn (string $format, int $offset): int => $offset + 4 > strlen($exif) ? 0 : (unpack($format, $exif, $offset)[1] ?? 0);
        $directory = $read($long, 4);

        for ($entry = $directory + 2, $last = $entry + 12 * $read($short, $directory); $entry < $last; $entry += 12) {
            if ($read($short, $entry) === 0x0112) {
                $orientation = $read($short, $entry + 8);

                return $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
            }
        }

        return 1;
    }

    private static function format(string $mimeType): string
    {
        return strtoupper(substr($mimeType, strlen('image/')));
    }

    private static function memoryLimit(): int
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));

        return $limit === -1 ? PHP_INT_MAX : $limit;
    }
}
