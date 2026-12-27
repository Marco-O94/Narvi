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
 * Copies of an uploaded image without its metadata: smaller ones in WebP for the browser to choose from, a JPEG for links to a
 * page and for the channels of a shop, and the icons of the site in PNG. The JPEG says how the picture was made, when that is known.
 */
final class MediaVariants
{
    /** In pixels. An image narrower than the last one also gets a copy at its own width, when that is over the first. */
    public const array WIDTHS = [480, 960, 1600, 2560];

    /** In pixels, the sides of the PNG copies of the icon of the site: for the browser tab and search results, and for a phone. */
    public const array ICONS = [48, 180];

    /** In pixels, the most that the JPEG for links to a page is wide: what the networks and the chats ask for. */
    private const int SHARE_WIDTH = 1200;

    private const int QUALITY = 80;

    /** Of the copy as wide as the image itself, which is drawn dot for dot: nothing hides what a stronger compression takes away. */
    private const int OWN_QUALITY = 92;

    /**
     * Make the copies and record them. When that fails the image keeps the ones it had: they may be all that is left of
     * it. With none the site shows the original.
     *
     * @throws Throwable
     */
    public function generate(Media $media): void
    {
        $disk = Storage::disk('public');
        $recorded = self::recorded($media);
        $written = [];

        try {
            $bytes = $disk->get($media->path);

            // Deleted before the copies were made: there is nothing to do.
            if ($bytes === null && Media::query()->whereKey($media->id)->doesntExist()) {
                return;
            }

            $bytes ?? throw new RuntimeException('The file is missing or cannot be read.');
            $values = ['variants' => [], 'share' => []];

            if (! self::mustStayAsUploaded($media->mime_type, $bytes)) {
                $library = self::library($media->mime_type) ?? throw new RuntimeException("Neither GD nor Imagick can turn $media->mime_type into WebP on this server.");
                $image = self::$library($media->mime_type, $bytes);
                $values += ['width' => $image['width'], 'height' => $image['height']];

                foreach ($image['copies'] as $name => $copy) {
                    $isShare = $name === 'share';
                    $copy = $isShare ? self::marked($copy, $media->digital_source_type) : $copy;
                    $written[] = $path = (string) preg_replace('/\.\w+$/', $isShare ? '-share.jpg' : "-$name.webp", $media->path);

                    if (! $disk->put($path, $copy)) {
                        throw new RuntimeException("Could not write [$path].");
                    }

                    if ($isShare) {
                        [$width, $height] = self::size($copy);
                        $values['share'] = ['path' => $path, 'width' => $width, 'height' => $height, 'bytes' => strlen($copy)];
                    } else {
                        $values['variants'][] = ['width' => $name, 'path' => $path, 'bytes' => strlen($copy)];
                    }
                }
            }

            // Deleted in the meantime: the files made here belong to nobody.
            if (Media::query()->whereKey($media->id)->update($values) === 0) {
                $disk->delete([...$recorded, ...$written]);
            }
        } catch (Throwable $exception) {
            $disk->delete(array_diff($written, $recorded));

            if (! array_any($recorded, $disk->exists(...))) {
                Media::query()->whereKey($media->id)->update(['variants' => null, 'share' => null]);
            }

            throw $exception;
        }
    }

    /**
     * Write how the picture was made in its JPEG again, after a person said it. The picture in it and its address stay.
     */
    public function mark(Media $media): void
    {
        $disk = Storage::disk('public');
        $path = $media->share['path'] ?? null;
        $jpeg = $path === null ? null : $disk->get($path);

        if ($path !== null && $jpeg !== null) {
            $jpeg = self::marked($jpeg, $media->digital_source_type);
            $disk->put($path, $jpeg) ?: throw new RuntimeException("Could not write [$path].");
            $media->forceFill(['share' => [...(array) $media->share, 'bytes' => strlen($jpeg)]])->save();
        }
    }

    /**
     * A JPEG of this class with the "Digital Source Type" of the IPTC in its XMP, or without any.
     *
     * @see https://iptc.org/std/photometadata/specification/IPTC-PhotoMetadata#digital-source-type
     */
    private static function marked(string $jpeg, ?string $type): string
    {
        // Each segment has two bytes for its name, and two for the length of what follows, themselves included.
        $length = fn (int $at, string $name): int => substr($jpeg, $at, 2) === $name ? 2 + (unpack('n', $jpeg, $at + 2)[1] ?? 0) : 0;
        // After the start of the image, and after the segment of JFIF, which must be the first.
        $at = 2 + $length(2, "\xFF\xE0");
        $before = $length($at, "\xFF\xE1");
        $xmp = $type === null ? '' : "http://ns.adobe.com/xap/1.0/\0<?xpacket begin=\"\u{FEFF}\" id=\"W5M0MpCehiHzreSzNTczkc9d\"?>".'<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            .'<rdf:Description rdf:about="" xmlns:Iptc4xmpExt="http://iptc.org/std/Iptc4xmpExt/2008-02-29/">'
            ."<Iptc4xmpExt:DigitalSourceType>http://cv.iptc.org/newscodes/digitalsourcetype/$type</Iptc4xmpExt:DigitalSourceType></rdf:Description></rdf:RDF></x:xmpmeta><?xpacket end=\"w\"?>";

        return substr($jpeg, 0, $at).($xmp === '' ? '' : "\xFF\xE1".pack('n', strlen($xmp) + 2).$xmp).substr($jpeg, $at + $before);
    }

    /**
     * The files of the copies that the image has, but those of an icon.
     *
     * @return list<string>
     */
    public static function recorded(Media $media): array
    {
        return array_column([...$media->variants ?? [], $media->share ?? []], 'path');
    }

    /**
     * Whether its copies come from a version that made none as wide as the last of WIDTHS. One without copies needs none.
     */
    public static function lacksTheLargest(Media $media): bool
    {
        $widths = array_column($media->variants ?? [], 'width');

        return $widths !== [] && max($widths) < min($media->width, max(self::WIDTHS));
    }

    /**
     * Make the PNG copies of the icon of the site. They are not recorded: iconPath() tells where each one is.
     *
     * @throws Throwable
     */
    public function generateIcons(Media $media): void
    {
        $disk = Storage::disk('public');
        $bytes = $disk->get($media->path) ?? throw new RuntimeException('The file is missing or cannot be read.');

        if (self::mustStayAsUploaded($media->mime_type, $bytes)) {
            return;
        }

        $library = self::library($media->mime_type) ?? throw new RuntimeException("Neither GD nor Imagick can read $media->mime_type on this server.");

        $copies = self::$library($media->mime_type, $bytes, self::ICONS)['copies'];

        foreach (self::ICONS as $side) {
            if (! $disk->put(self::iconPath($media, $side), $copies[$side])) {
                // A disk that fills up keeps the part that was written.
                $disk->delete(self::iconPath($media, $side));

                throw new RuntimeException('Could not write ['.self::iconPath($media, $side).'].');
            }
        }
    }

    /**
     * The colours of an image, as the averages of 16 by 16 parts of it. What is transparent has the colour given.
     *
     * @param  array{int, int, int}  $under
     * @param  'gd'|'imagick'|null  $library  null for the one that library() gives
     * @return list<array{int, int, int}>
     *
     * @throws Throwable
     */
    public static function shades(Media $media, array $under, ?string $library = null): array
    {
        // The smallest copy: what counts are large areas, and not the grain.
        $copy = $media->variants[0]['path'] ?? null;
        $mimeType = $copy === null ? $media->mime_type : 'image/webp';
        $bytes = Storage::disk('public')->get($copy ?? $media->path) ?? throw new RuntimeException('The file is missing or cannot be read.');
        $size = self::size($bytes);
        $side = 16;

        // Its first picture says nothing about the others. An AVIF that stays as uploaded may be one that is only turned.
        if ($mimeType !== 'image/avif' && self::mustStayAsUploaded($mimeType, $bytes)) {
            throw new RuntimeException('The image moves.');
        }

        if (($library ?? self::library($mimeType)) === 'imagick') {
            $image = self::read($mimeType, $bytes);
            $image->setImageBackgroundColor(vsprintf('rgb(%d,%d,%d)', $under));
            $image->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
            $image->resizeImage($side, $side, Imagick::FILTER_BOX, 1);

            /** @var list<array{int, int, int}> */
            return array_chunk($image->exportImagePixels(0, 0, $side, $side, 'RGB', Imagick::PIXEL_CHAR), 3);
        }

        self::makeRoom($size, 0);
        $image = @imagecreatefromstring($bytes) ?: throw new RuntimeException('GD cannot read the image.');
        $small = imagecreatetruecolor($side, $side);
        imagefill($small, 0, 0, (int) imagecolorallocate($small, ...array_map(fn (int $channel): int => max(0, min(255, $channel)), $under)));
        imagecopyresampled($small, $image, 0, 0, 0, 0, $side, $side, imagesx($image), imagesy($image));
        $shades = [];

        for ($at = 0; $at < $side ** 2; $at++) {
            $colour = (int) imagecolorat($small, $at % $side, intdiv($at, $side));
            $shades[] = [($colour >> 16) & 255, ($colour >> 8) & 255, $colour & 255];
        }

        return $shades;
    }

    /**
     * The name, without the extension, of the file that a copy with this path was made from. The name of any other file as it is.
     */
    public static function original(string $path): string
    {
        return (string) preg_replace('/-(?:\d+|share|icon-\d+)$/D', '', pathinfo($path, PATHINFO_FILENAME));
    }

    /**
     * The files of the library that belong to no image, neither as the upload nor as a copy, such as those left by a database that was emptied or
     * restored. Not those of the last hour: the row of an upload comes after its file.
     *
     * @return list<string>
     */
    public static function orphans(): array
    {
        $disk = Storage::disk('public');
        $names = Media::query()->pluck('path')->flip()->mapWithKeys(fn (int $_, string $path): array => [pathinfo($path, PATHINFO_FILENAME) => true])->all();

        return array_values(array_filter($disk->files('media'), fn (string $file): bool => ! str_starts_with(basename($file), '.')
            && ! isset($names[pathinfo($file, PATHINFO_FILENAME)]) && ! isset($names[self::original($file)])
            && $disk->lastModified($file) < now()->subHour()->getTimestamp()));
    }

    public static function iconPath(Media $media, int $side): string
    {
        return (string) preg_replace('/\.\w+$/', "-icon-$side.png", $media->path);
    }

    /**
     * The address of the copy of the icon with this side, or of the image itself when there is none.
     */
    public static function iconSrc(Media $media, int $side): string
    {
        $path = self::iconPath($media, $side);

        return Storage::disk('public')->exists($path) ? "/storage/$path" : $media->src();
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
     * @param  list<int>|null  $icons  the sides of square PNG copies, in place of the others
     * @return array{width: int, height: int, copies: array<int|string, string>} the size as it is shown, and the copies as copies() names them
     */
    public static function gd(string $mimeType, string $bytes, ?array $icons = null): array
    {
        [$width, $height] = self::size($bytes);

        // For the two largest copies it works on. About 430 MB in all at most, for 8192 x 8192 pixels.
        self::makeRoom([$width, $height], 128 * 1024 ** 2);

        // Silenced: a browser shows an image with a small defect too, and what cannot be read is false.
        $image = @imagecreatefromstring($bytes) ?: throw new RuntimeException('GD cannot read the image.');

        $orientation = self::orientation($mimeType, $bytes);
        $isTurned = $orientation >= 5;
        [$width, $height] = $isTurned ? [$height, $width] : [$width, $height];
        $copies = [];
        $wanted = self::copies($width, $icons);

        // GD may be built without JPEG. The smaller copies are worth having alone.
        if ((imagetypes() & IMG_JPG) === 0) {
            unset($wanted['share']);
        }

        // From the largest, and each from the one before: turning and shrinking the original every time is slow.
        foreach (array_reverse($wanted, true) as $name => [$target, $format]) {
            $targetHeight = max(1, (int) round($height * $target / $width));
            $larger = $image;

            if ($copies === []) {
                $image = $isTurned ? self::resample($image, $targetHeight, $target, $format) : self::resample($image, $target, $targetHeight, $format);

                if (in_array($orientation, [2, 4, 5, 7], true)) {
                    imageflip($image, IMG_FLIP_HORIZONTAL);
                }

                // Counterclockwise.
                $angle = [3 => 180, 4 => 180, 5 => 90, 8 => 90, 6 => 270, 7 => 270][$orientation] ?? 0;
                $image = $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: throw new RuntimeException('GD cannot turn the image.'));
            } else {
                $image = self::resample($image, $target, $targetHeight, $format);
            }

            $stream = fopen('php://memory', 'w+') ?: throw new RuntimeException('PHP cannot write to memory.');

            if (! match ($format) {
                'webp' => imagewebp($image, $stream, $target === $width ? self::OWN_QUALITY : self::QUALITY),
                'jpeg' => imagejpeg($image, $stream, self::QUALITY),
                'png' => imagepng($image, $stream),
            }) {
                throw new RuntimeException('GD cannot write the copy.');
            }

            $copies[$name] = (string) stream_get_contents($stream, offset: 0);
            // A smaller copy would inherit the white background.
            $image = $format === 'jpeg' ? $larger : $image;
        }

        return ['width' => $width, 'height' => $height, 'copies' => array_reverse($copies, true)];
    }

    /**
     * @param  list<int>|null  $icons  the sides of square PNG copies, in place of the others
     * @return array{width: int, height: int, copies: array<int|string, string>} the size as it is shown, and the copies as copies() names them
     */
    public static function imagick(string $mimeType, string $bytes, ?array $icons = null): array
    {
        self::size($bytes);

        $image = self::read($mimeType, $bytes);
        $image->setImageOrientation(self::orientation($mimeType, $bytes));
        $image->autoOrient();

        [$width, $height] = [$image->getImageWidth(), $image->getImageHeight()];
        $copies = [];

        foreach (self::copies($width, $icons) as $name => [$target, $format]) {
            $copy = clone $image;
            $copy->resizeImage($target, max(1, (int) round($height * $target / $width)), Imagick::FILTER_TRIANGLE, 1);

            if ($format === 'jpeg') {
                $copy->setImageBackgroundColor('white');
                $copy->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
            }

            $copy->stripImage();
            $copy->setImageFormat($format);

            if ($format !== 'png') {
                $copy->setImageCompressionQuality($format === 'webp' && $target === $width ? self::OWN_QUALITY : self::QUALITY);
            }

            $copies[$name] = $copy->getImageBlob();
        }

        return ['width' => $width, 'height' => $height, 'copies' => $copies];
    }

    private static function read(string $mimeType, string $bytes): Imagick
    {
        // The header that size() reads can lie about what a frame of a GIF holds.
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_WIDTH, MediaUploadRequest::MAX_SIDE);
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_HEIGHT, MediaUploadRequest::MAX_SIDE);
        // It takes up to 16 bytes for each pixel: over this it works in a temporary file.
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_MEMORY, 256 * 1024 ** 2);
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_MAP, 0);

        $image = new Imagick;
        // Naming the format keeps ImageMagick from guessing one that runs other programs: only here, because it guesses in spite of the
        // name that readImageBlob() takes. And only the first picture: a small GIF can hold hundreds that fill the disk.
        $image->setFilename(self::format($mimeType).':image[0]');
        $image->readImageBlob($bytes);
        // It would also name the format of the copies.
        $image->setFilename('');

        // The picture of a GIF can be smaller than the GIF.
        $image = $mimeType === 'image/gif' ? $image->coalesceImages() : $image;

        if ($image->getImageColorspace() === Imagick::COLORSPACE_CMYK) {
            $image->transformImageColorspace(Imagick::COLORSPACE_SRGB);
        }

        return $image;
    }

    /**
     * Running out of memory cannot be caught, so ask before GD reads an image: it takes 4 bytes for each pixel, and some for the reading.
     *
     * @param  array{int, int}  $size
     * @param  int  $besides  in bytes, what is made of the image
     *
     * @throws RuntimeException
     */
    private static function makeRoom(array $size, int $besides): void
    {
        [$width, $height] = $size;
        $needed = memory_get_usage() + 4 * $width * $height + 16 * 1024 ** 2 + $besides;

        if (self::memoryLimit() < $needed) {
            @ini_set('memory_limit', (string) $needed);

            if (self::memoryLimit() < $needed) {
                throw new RuntimeException("An image of $width x $height pixels needs more memory than PHP may use: see memory_limit.");
            }
        }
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
     * The copies to make of an image this wide, from the smallest: the width and the format of each, by its name.
     *
     * @param  list<int>|null  $icons
     * @return array<int|string, array{int, 'jpeg'|'png'|'webp'}>
     */
    private static function copies(int $width, ?array $icons): array
    {
        if ($icons !== null) {
            return array_combine($icons, array_map(fn (int $side): array => [$side, 'png'], $icons));
        }

        $copies = ['share' => [min(self::SHARE_WIDTH, $width), 'jpeg']];

        foreach ($width <= self::WIDTHS[0] ? [] : self::WIDTHS as $target) {
            $target = min($target, $width);
            $copies[$target] = [$target, 'webp'];
        }

        uasort($copies, fn (array $one, array $other): int => $one[0] <=> $other[0]);

        return $copies;
    }

    /**
     * @param  'jpeg'|'png'|'webp'  $format  a JPEG has no transparency: it gets a white background
     */
    private static function resample(GdImage $image, int $width, int $height, string $format): GdImage
    {
        $copy = imagecreatetruecolor(max(1, $width), max(1, $height));

        if ($format === 'jpeg') {
            imagefill($copy, 0, 0, 0xFFFFFF);
        } else {
            imagealphablending($copy, false);
            imagesavealpha($copy, true);
        }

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
