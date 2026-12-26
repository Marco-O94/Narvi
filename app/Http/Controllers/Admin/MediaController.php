<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MediaUploadRequest;
use App\Installation\Checks;
use App\Listing;
use App\MediaVariants;
use App\Models\Media;
use App\Models\Page;
use App\Site;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Blocks\BlockRegistry;
use RuntimeException;
use Throwable;

class MediaController extends Controller
{
    public function index(Request $request): Response
    {
        $views = [
            'without-alt' => fn (Builder $images): Builder => $images->whereRaw("coalesce(alt, '') = ''"),
            'ai' => fn (Builder $images): Builder => $images->whereIn('digital_source_type', Media::OF_AI),
        ];
        $view = $request->query('view');
        $view = is_string($view) && isset($views[$view]) ? $view : 'all';

        return Inertia::render('admin/media/index', [
            ...$this->media($request, $view === 'all' ? Media::query() : $views[$view](Media::query())),
            'view' => $view,
            'counts' => ['all' => Media::query()->count(), ...array_map(fn (Closure $only): int => $only(Media::query())->count(), $views)],
            // PHP may accept less than Narvi does.
            'maxBytes' => (int) min(MediaUploadRequest::MAX_KILOBYTES * 1024, UploadedFile::getMaxFilesize()),
        ]);
    }

    /**
     * The same list as JSON, for the image picker of the builder.
     */
    public function library(Request $request): JsonResponse
    {
        return response()->json($this->media($request, Media::query()));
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

            throw ValidationException::withMessages(['file' => 'The image could not be stored. Check that storage/app/public is writable and that the disk is not full.']);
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
            'alt' => ['present', 'nullable', 'string', 'max:1000', $noNul],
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

    public function destroy(Media $media, BlockRegistry $registry): RedirectResponse
    {
        if (($usages = $this->usages($media, $registry)) !== []) {
            // One key per usage: Inertia sends the browser only the first message of a key.
            $keys = array_map(fn (int $index): string => "usages/$index", array_keys($usages));
            // Where to change it, by the same keys. An error holds only text.
            Inertia::flash('usedAt', array_filter(array_combine($keys, array_column($usages, 'href'))));

            throw ValidationException::withMessages(array_combine($keys, array_column($usages, 'says')));
        }

        DB::transaction(function () use ($media): void {
            // Read again, because narvi:media:variants may be adding files at this moment.
            $media = Media::query()->lockForUpdate()->findOrFail($media->id);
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

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Image deleted.')]);

        return back(fallback: route('admin.media.index'));
    }

    /**
     * @param  Builder<Media>  $images
     * @return array{linked: bool, media: array<string, mixed>}
     */
    private function media(Request $request, Builder $images): array
    {
        return [
            'linked' => Checks::storageIsLinked(),
            'media' => Listing::page($request, $images->latest('id'), ['name', 'alt'], self::row(...)),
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

    /**
     * Where the image is used: in a stored page, also one in the trash, which can come back, in the header, the footer or the settings of the site, or in the tree or the examples of a block.
     *
     * The random name of the file is searched, so an absolute URL and a smaller copy count too, and any of its characters may be
     * percent-encoded: the browser asks for the same file.
     *
     * shortcut: a page saved at this very moment is not seen, lock the pages when many people edit at once
     *
     * @return list<array{says: string, href: string|null}> the address is of the screen that changes a page
     */
    private function usages(Media $media, BlockRegistry $registry): array
    {
        $file = implode('', array_map(
            fn (string $character): string => sprintf('(%s|%%%s|%%%s)', preg_quote($character), bin2hex($character), strtoupper(bin2hex($character))),
            str_split(pathinfo($media->path, PATHINFO_FILENAME)),
        ));
        $isUsed = fn (mixed $content): bool => preg_match("/$file/", (string) json_encode($content)) === 1;
        $site = Site::current();
        $usages = [];

        foreach (Page::withTrashed()->whereRaw('blocks::text ~ ?', [$file])->orWhere('share_image', $media->src())->orderBy('path')->get(['id', 'title', 'path', 'deleted_at']) as $page) {
            $usages[] = [
                'says' => "The page \"$page->title\" ($page->path)".($page->trashed() ? ', in the trash,' : '').' uses this image.',
                'href' => $page->trashed() ? null : route('admin.pages.edit', $page, absolute: false),
            ];
        }

        foreach (Page::withTrashed()->whereHas('proposal', fn (Builder $proposal) => $proposal->whereRaw('content::text ~ ?', [$file]))->orderBy('path')->get(['id', 'title', 'path', 'deleted_at']) as $page) {
            $usages[] = [
                'says' => "The proposed version of \"$page->title\" ($page->path) uses this image.",
                'href' => $page->trashed() ? null : route('admin.pages.proposal.show', $page, absolute: false),
            ];
        }

        foreach ($site->lists() as $list => $blocks) {
            if ($isUsed($blocks)) {
                $usages[] = ['says' => "The $list of the site uses this image.", 'href' => null];
            }
        }

        if ($site->share_image === $media->src()) {
            $usages[] = ['says' => 'The site uses this image for links to its pages.', 'href' => null];
        }

        if ($site->icon === $media->src()) {
            $usages[] = ['says' => 'The site uses this image as its icon.', 'href' => null];
        }

        foreach ($registry->blocks as $block) {
            if ($isUsed([$block->tree, $block->fixtures])) {
                $usages[] = ['says' => "The block \"$block->type\" uses this image.", 'href' => null];
            }
        }

        return $usages;
    }
}
