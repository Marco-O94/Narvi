<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MediaUploadRequest;
use App\Installation\Checks;
use App\Listing;
use App\MediaUses;
use App\MediaVariants;
use App\Models\Media;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Modules\Modules;
use RuntimeException;
use Throwable;

class MediaController extends Controller
{
    public function index(Request $request, Modules $modules): Response
    {
        [$view, $sort] = [self::chosen($request, 'view', Media::VIEWS), self::chosen($request, 'sort', Media::SORTS)];
        $images = Media::listed($view, $sort);

        return Inertia::render('admin/media/index', [
            ...$this->media($request, $images->clone()),
            'view' => $view,
            'sort' => $sort,
            'counts' => [
                ...collect(['all', 'without-alt', 'ai'])->mapWithKeys(fn (string $view): array => [$view => Media::listed($view)->count()]),
                // To know it is to read every page: only who opens the view waits for that.
                ...$view === 'unused' ? ['unused' => $images->count()] : [],
            ],
            'modulesOff' => $view === 'unused' ? self::modulesOff($modules) : [],
            // PHP may accept less than Narvi does.
            'maxBytes' => (int) min(MediaUploadRequest::MAX_KILOBYTES * 1024, UploadedFile::getMaxFilesize()),
        ]);
    }

    /**
     * The same list as JSON, for the image picker of the builder.
     */
    public function library(Request $request): JsonResponse
    {
        return response()->json($this->media($request, Media::listed()));
    }

    /**
     * Where one image is used, as JSON for its details: to know it is to read every page, so the list does not say it.
     */
    public function uses(Media $media, MediaUses $uses, Modules $modules): JsonResponse
    {
        return response()->json([
            'uses' => array_map(fn (array $use): array => Arr::only($use, ['name', 'href']), $uses->of($media)),
            'modulesOff' => self::modulesOff($modules),
        ]);
    }

    /**
     * Nobody can ask these what they use.
     *
     * @return list<string> their titles
     */
    private static function modulesOff(Modules $modules): array
    {
        return array_column(array_filter($modules->all(), fn (array $module): bool => ! $module['on']), 'title');
    }

    /**
     * Store one image. The panel sends one request per file, so a refused file does not affect the others. The image picker of the
     * builder asks for JSON, and gets the image.
     */
    public function store(MediaUploadRequest $request, MediaVariants $variants): JsonResponse|RedirectResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $mimeType = (string) $file->getMimeType();
        [$width, $height] = $file->dimensions() ?? throw new RuntimeException('Could not read the dimensions of a validated image.');

        $path = 'media/'.Str::random(40).'.'.Media::EXTENSIONS[$mimeType];

        if ($file->storeAs('', $path, 'public') === false) {
            // A disk that fills up keeps the part that was written.
            Storage::disk('public')->delete($path);

            throw ValidationException::withMessages(['file' => __('The image could not be stored. Check that storage/app/public is writable and that the disk is not full.')]);
        }

        try {
            $media = Media::query()->create([
                'path' => $path,
                // PostgreSQL refuses NUL characters and text that is not UTF-8.
                'name' => mb_substr(str_replace("\0", '', mb_scrub($file->getClientOriginalName(), 'UTF-8')), 0, 255),
                'mime_type' => $mimeType,
                'size' => $file->getSize(),
                'width' => $width,
                'height' => $height,
                'digital_source_type' => Media::sourceTypeIn($file->getContent()),
                'uploaded_by' => $request->user()?->id,
            ]);
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($path);

            throw $exception;
        }

        // Once the answer is sent. Until then, and when it fails, which goes to the log, the site shows the original.
        defer(fn () => $variants->generate($media));

        return $request->expectsJson() ? response()->json(['image' => self::row($media)], 201) : redirect()->route('admin.media.index');
    }

    public function update(Request $request, Media $media, MediaVariants $variants): RedirectResponse
    {
        // PostgreSQL refuses NUL characters in text.
        $noNul = 'not_regex:/\x00/';

        $media->update($request->validate([
            'alt' => ['present', 'nullable', 'string', 'max:'.Media::MAX_ALT, $noNul],
            'creator' => ['nullable', 'string', 'max:255', $noNul],
            'credit' => ['nullable', 'string', 'max:255', $noNul],
            'taken_on' => ['nullable', 'date_format:Y-m-d', 'after:1800-01-01', 'before_or_equal:tomorrow'],
            'license_url' => ['nullable', 'string', 'max:2048', 'url:https'],
            'digital_source_type' => ['nullable', Rule::in(Media::SOURCE_TYPES)],
        ]));

        if ($media->wasChanged('digital_source_type')) {
            $variants->mark($media);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Image saved.')]);

        return back(fallback: route('admin.media.index'));
    }

    public function destroy(Media $media, MediaUses $uses): RedirectResponse
    {
        return $this->deleteUnused([$media], $uses);
    }

    public function destroyMany(Request $request, MediaUses $uses): RedirectResponse
    {
        ['ids' => $ids] = $request->validate(['ids' => ['required', 'array', 'max:'.Listing::PER_PAGE], 'ids.*' => ['integer']]);

        return $this->deleteUnused(Media::query()->findMany($ids), $uses, areMany: true);
    }

    /**
     * Delete the images that nothing uses, and say of each of the others what does.
     *
     * shortcut: a page saved at this very moment is not seen, lock the pages when many people edit at once
     *
     * @param  iterable<Media>  $images
     * @param  bool  $areMany  the person chose them from the list, so the answer names them
     */
    private function deleteUnused(iterable $images, MediaUses $uses, bool $areMany = false): RedirectResponse
    {
        $uses = $uses->all();
        $deleted = 0;
        $refused = [];

        foreach ($images as $media) {
            foreach ($own = $uses[pathinfo($media->path, PATHINFO_FILENAME)] ?? [] as $use) {
                $refused[] = ['says' => ($areMany ? "$media->name: " : '').$use['says'], 'href' => $use['href']];
            }

            if ($own === []) {
                $this->delete($media);
                $deleted++;
            }
        }

        if ($deleted > 0) {
            Inertia::flash('toast', ['type' => 'success', 'message' => $deleted === 1 ? __('Image deleted.') : __(':count images deleted.', ['count' => $deleted])]);
        }

        if ($refused !== []) {
            // One key per use: Inertia sends the browser only the first message of a key.
            $keys = array_map(fn (int $index): string => "usages/$index", array_keys($refused));
            // Where to change it, by the same keys. An error holds only text.
            Inertia::flash('usedAt', array_filter(array_combine($keys, array_column($refused, 'href'))));

            throw ValidationException::withMessages(array_combine($keys, array_column($refused, 'says')));
        }

        return back(fallback: route('admin.media.index'));
    }

    private function delete(Media $media): void
    {
        DB::transaction(function () use ($media): void {
            // Read again, because narvi:media:variants may be adding files at this moment.
            $media = Media::query()->lockForUpdate()->find($media->id);

            // Somebody else deleted it a moment ago.
            if ($media === null) {
                return;
            }

            $media->delete();

            // The original last: when a file cannot be deleted the image is still there.
            if (! Storage::disk('public')->delete([
                ...MediaVariants::recorded($media),
                ...array_map(fn (int $side): string => MediaVariants::iconPath($media, $side), MediaVariants::ICONS),
                $media->path,
            ])) {
                throw new RuntimeException("Could not delete [$media->path].");
            }
        });
    }

    /**
     * What the address asks for, or the first of what there is: somebody may have typed it.
     *
     * @param  non-empty-list<string>  $values
     */
    private static function chosen(Request $request, string $name, array $values): string
    {
        $value = $request->query($name);

        return is_string($value) && in_array($value, $values, true) ? $value : $values[0];
    }

    /**
     * @param  Builder<Media>  $images
     * @return array{linked: bool, media: array<string, mixed>}
     */
    private function media(Request $request, Builder $images): array
    {
        return [
            'linked' => Checks::storageIsLinked(),
            'media' => Listing::page($request, $images, ['name', 'alt'], self::row(...)),
        ];
    }

    /**
     * An image as the panel shows it: MediaItem in resources/js/types/media.ts.
     *
     * @return array<string, mixed>
     */
    private static function row(Media $media): array
    {
        return [
            'id' => $media->id,
            'src' => $media->src(),
            'thumbnail' => isset($media->variants[0]) ? "/storage/{$media->variants[0]['path']}" : $media->src(),
            'name' => $media->name,
            'alt' => $media->alt,
            'creator' => $media->creator,
            'credit' => $media->credit,
            'taken_on' => $media->taken_on?->toDateString(),
            'license_url' => $media->license_url,
            'digital_source_type' => $media->digital_source_type,
            'size' => $media->size,
            'width' => $media->width,
            'height' => $media->height,
        ];
    }
}
