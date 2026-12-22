<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MediaUploadRequest;
use App\Installation\Checks;
use App\Models\Media;
use App\Models\Page;
use App\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Blocks\BlockRegistry;
use RuntimeException;
use Throwable;

class MediaController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/media/index', [
            ...$this->media(),
            // PHP may accept less than Narvi does.
            'maxBytes' => (int) min(MediaUploadRequest::MAX_KILOBYTES * 1024, UploadedFile::getMaxFilesize()),
        ]);
    }

    /**
     * The same list as JSON, for the image picker of the page editor.
     */
    public function library(): JsonResponse
    {
        return response()->json($this->media());
    }

    /**
     * Store one image. The panel sends one request per file, so a refused file does not affect the others.
     */
    public function store(MediaUploadRequest $request): RedirectResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $mimeType = (string) $file->getMimeType();
        [$width, $height] = $file->dimensions() ?? throw new RuntimeException('Could not read the dimensions of a validated image.');

        $path = $file->storeAs('media', Str::random(40).'.'.Media::EXTENSIONS[$mimeType], 'public');

        if ($path === false) {
            throw ValidationException::withMessages(['file' => 'The image could not be stored. Check that storage/app/public is writable.']);
        }

        try {
            Media::query()->create([
                'path' => $path,
                // PostgreSQL refuses NUL characters and text that is not UTF-8.
                'name' => mb_substr(str_replace("\0", '', mb_scrub($file->getClientOriginalName(), 'UTF-8')), 0, 255),
                'mime_type' => $mimeType,
                'size' => $file->getSize(),
                'width' => $width,
                'height' => $height,
                'uploaded_by' => $request->user()?->id,
            ]);
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($path);

            throw $exception;
        }

        return redirect()->route('admin.media.index');
    }

    public function update(Request $request, Media $media): RedirectResponse
    {
        $media->update($request->validate(['alt' => ['present', 'nullable', 'string', 'max:1000', 'not_regex:/\x00/']]));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Alternative text saved.')]);

        return redirect()->route('admin.media.index');
    }

    public function destroy(Media $media, BlockRegistry $registry): RedirectResponse
    {
        if (($usages = $this->usages($media, $registry)) !== []) {
            // One key per usage: Inertia sends the browser only the first message of a key.
            throw ValidationException::withMessages(array_combine(
                array_map(fn (int $index): string => "usages/$index", array_keys($usages)),
                $usages,
            ));
        }

        DB::transaction(function () use ($media): void {
            $media->delete();

            if (! Storage::disk('public')->delete($media->path)) {
                throw new RuntimeException("Could not delete [$media->path].");
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Image deleted.')]);

        return redirect()->route('admin.media.index');
    }

    /**
     * @return array{linked: bool, media: array<array<string, mixed>>}
     */
    private function media(): array
    {
        return [
            'linked' => Checks::storageIsLinked(),
            // shortcut: every image on one screen, paginate when a site has hundreds
            'media' => Media::query()->latest('id')->get()->map(fn (Media $media): array => [
                'id' => $media->id,
                'src' => $media->src(),
                'name' => $media->name,
                'alt' => $media->alt,
                'size' => $media->size,
                'width' => $media->width,
                'height' => $media->height,
            ])->all(),
        ];
    }

    /**
     * Where the image is used: in a stored page, in the header or footer of the site, or in the tree or the examples of a block.
     *
     * The random name of the file is searched, so an absolute URL counts too, and any of its characters may be
     * percent-encoded: the browser asks for the same file.
     *
     * shortcut: a page saved at this very moment is not seen, lock the pages when many people edit at once
     *
     * @return list<string>
     */
    private function usages(Media $media, BlockRegistry $registry): array
    {
        $file = implode('', array_map(
            fn (string $character): string => sprintf('(%s|%%%s|%%%s)', preg_quote($character), bin2hex($character), strtoupper(bin2hex($character))),
            str_split(basename($media->path)),
        ));
        $isUsed = fn (mixed $content): bool => preg_match("/$file/", (string) json_encode($content)) === 1;
        $site = Site::current();
        $usages = [];

        foreach (Page::query()->whereRaw('blocks::text ~ ?', [$file])->orderBy('path')->get(['title', 'path']) as $page) {
            $usages[] = "The page \"$page->title\" ($page->path) uses this image.";
        }

        foreach (Site::BLOCKS as $list) {
            if ($isUsed($site->{$list})) {
                $usages[] = "The $list of the site uses this image.";
            }
        }

        foreach ($registry->blocks as $block) {
            if ($isUsed([$block->tree, $block->fixtures])) {
                $usages[] = "The block \"$block->type\" uses this image.";
            }
        }

        return $usages;
    }
}
