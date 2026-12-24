<?php

namespace App\Models;

use App\Site;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use stdClass;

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
 * @property array{path: string, width: int, height: int, bytes: int}|array{}|null $share the JPEG for links to a page, on the same disk; [] and null as in $variants
 * @property string|null $credit who to name with the image, such as an agency
 * @property string|null $creator who made it
 * @property Carbon|null $taken_on the day it was made
 * @property string|null $license_url the page that says how others may use it
 * @property string|null $digital_source_type how it was made, one of SOURCE_TYPES. Null when nobody said it
 * @property int|null $uploaded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['path', 'name', 'mime_type', 'size', 'width', 'height', 'alt', 'credit', 'creator', 'taken_on', 'license_url', 'digital_source_type', 'uploaded_by'])]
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
     * The words of the IPTC for how a picture was made, of which channels want "trainedAlgorithmicMedia" kept: it was made with generative AI.
     *
     * @see https://cv.iptc.org/newscodes/digitalsourcetype/
     */
    public const array SOURCE_TYPES = [
        'trainedAlgorithmicMedia', 'compositeWithTrainedAlgorithmicMedia', 'algorithmicMedia', 'algorithmicallyEnhanced', 'compositeSynthetic', 'compositeCapture', 'composite',
        'digitalCapture', 'computationalCapture', 'digitalCreation', 'digitalArt', 'dataDrivenMedia', 'humanEdits', 'minorHumanEdits', 'virtualRecording', 'screenCapture',
        'negativeFilm', 'positiveFilm', 'print', 'softwareImage',
    ];

    /** Those that the Media page calls made with AI, all of it or a part. */
    public const array OF_AI = ['trainedAlgorithmicMedia', 'compositeWithTrainedAlgorithmicMedia'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['variants' => 'array', 'share' => 'array', 'taken_on' => 'date'];
    }

    /**
     * The address of the file on the site: what a block stores.
     */
    public function src(): string
    {
        return "/storage/$this->path";
    }

    /**
     * The whole address of what a shared link shows: the JPEG made for it, or the original when there is none.
     */
    public function shareUrl(): string
    {
        return Site::url(isset($this->share['path']) ? "/storage/{$this->share['path']}" : $this->src());
    }

    /**
     * How the file says that it was made, in its XMP or in its C2PA manifest. Null when it says nothing, or more than one thing: only a person
     * knows then.
     */
    public static function sourceTypeIn(string $bytes): ?string
    {
        // The longest first: in a C2PA manifest the next word follows at once.
        $types = collect(self::SOURCE_TYPES)->sortByDesc(fn (string $type): int => strlen($type))->implode('|');
        preg_match_all("~DigitalSourceType.{1,200}?cv\.iptc\.org/newscodes/digitalsourcetype/($types)~is", $bytes, $found);
        $said = array_unique($found[1]);

        return count($said) === 1 ? array_find(self::SOURCE_TYPES, fn (string $type): bool => strcasecmp($type, $said[0]) === 0) : null;
    }

    /**
     * The image at an address that src() gives, or null.
     */
    public static function findBySrc(?string $src): ?self
    {
        return preg_match('~^/storage/(media/[\w.-]+)$~D', $src ?? '', $match) === 1 ? self::query()->firstWhere('path', $match[1]) : null;
    }

    /**
     * What the browser needs to choose a file, and whom to credit, for each image of the library that is a value somewhere in
     * these blocks. The credit is missing where nobody wrote who made the image, and where no block shows it: visitors can
     * read all of this in the source of the page.
     *
     * @param  array<string, list<stdClass>>  $blocks  by the part of the page
     * @param  string  $language  of the day in a credit
     * @param  array<string, mixed>  $props  what else the page shows, as a page of a module does
     * @return array<string, array{width: int, height: int, variants: list<array{src: string, width: int}>, credit?: array<string, string|null>}> by address
     */
    public static function images(array $blocks, string $language, array $props = []): array
    {
        $paths = self::pathsIn([$blocks, $props]);
        $credited = self::pathsIn(self::propsWithCredit(array_merge(...array_values($blocks))));

        return $paths === [] ? [] : self::query()
            ->whereIn('path', $paths)
            ->get(['path', 'width', 'height', 'variants', 'credit', 'creator', 'taken_on', 'license_url'])
            ->mapWithKeys(fn (self $media): array => [$media->src() => [
                'width' => $media->width,
                'height' => $media->height,
                'variants' => array_map(fn (array $variant): array => ['src' => "/storage/{$variant['path']}", 'width' => $variant['width']], $media->variants ?? []),
                ...($media->credit === null && $media->creator === null) || ! in_array($media->path, $credited, true) ? [] : ['credit' => [
                    'text' => $media->credit,
                    'creator' => $media->creator,
                    'date' => $media->taken_on?->toDateString(),
                    // Empty in a language that Carbon does not have.
                    'day' => $media->taken_on?->settings(['locale' => $language])->isoFormat('LL') ?: $media->taken_on?->toDateString(),
                    'license' => $media->license_url,
                ]],
            ]])
            ->all();
    }

    /**
     * @param  array<mixed>  $value
     * @return list<string>
     */
    private static function pathsIn(array $value): array
    {
        preg_match_all('~"/storage/(media/[\w.-]+)"~', (string) json_encode($value, JSON_UNESCAPED_SLASHES), $paths);

        return array_values(array_unique($paths[1]));
    }

    /**
     * The props of the blocks, at any depth, that show who made their images, with their data.
     *
     * @param  list<stdClass>  $blocks
     * @return list<stdClass|null>
     */
    private static function propsWithCredit(array $blocks): array
    {
        return array_merge(...array_map(fn (stdClass $block): array => [
            ...($block->props->showCredit ?? false) === true ? [$block->props, $block->data ?? null] : [],
            ...self::propsWithCredit($block->children),
        ], $blocks));
    }
}
