<?php

namespace App;

use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Adds an image to the library, for the panel and for the MCP server. The rules of App\Http\Requests\Admin\MediaUploadRequest come first.
 */
final readonly class MediaUpload
{
    public function __construct(private MediaVariants $variants) {}

    /**
     * @param  UploadedFile  $file  one that passed the rules
     * @param  bool  $dryRun  gives what would be stored, and writes nothing
     *
     * @throws ValidationException when the file cannot be written
     */
    public function store(UploadedFile $file, ?int $userId, ?string $alt = null, bool $dryRun = false): Media
    {
        $mimeType = (string) $file->getMimeType();
        [$width, $height] = $file->dimensions() ?? throw new RuntimeException('Could not read the dimensions of a validated image.');

        $path = 'media/'.Str::random(40).'.'.Media::EXTENSIONS[$mimeType];
        $media = new Media([
            'path' => $path,
            // PostgreSQL refuses NUL characters and text that is not UTF-8.
            'name' => mb_substr(str_replace("\0", '', mb_scrub($file->getClientOriginalName(), 'UTF-8')), 0, 255),
            'mime_type' => $mimeType,
            'size' => $file->getSize(),
            'width' => $width,
            'height' => $height,
            'alt' => $alt,
            'digital_source_type' => Media::sourceTypeIn($file->getContent()),
            'uploaded_by' => $userId,
        ]);

        if ($dryRun) {
            return $media;
        }

        if ($file->storeAs('', $path, 'public') === false) {
            // A disk that fills up keeps the part that was written.
            Storage::disk('public')->delete($path);

            throw ValidationException::withMessages(['file' => __('The image could not be stored. Check that storage/app/public is writable and that the disk is not full.')]);
        }

        try {
            $media->save();
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($path);

            throw $exception;
        }

        // A call of the MCP server over HTTP is taken back when it cannot be written in the audit log.
        DB::afterRollBack(fn () => Storage::disk('public')->delete($path));

        // Once the answer is sent. Until then, and when it fails, which goes to the log, the site shows the original.
        defer(fn () => $this->variants->generate($media));

        return $media;
    }
}
