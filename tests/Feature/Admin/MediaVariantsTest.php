<?php

namespace Tests\Feature\Admin;

use App\MediaVariants;
use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use App\Site;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class MediaVariantsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /**
     * @param  list<int>  $widths
     */
    #[DataProvider('widths')]
    public function test_an_upload_gets_smaller_copies_and_never_larger_ones(int $width, array $widths): void
    {
        $media = $this->upload(self::image($width, 100));

        $this->assertSame($widths, array_column($media->variants ?? [], 'width'));
        $this->assertCount(count($widths) + 1, Storage::disk('public')->allFiles());

        foreach ($media->variants ?? [] as ['width' => $target, 'path' => $path, 'bytes' => $bytes]) {
            $content = (string) Storage::disk('public')->get($path);
            $size = getimagesizefromstring($content) ?: [];

            $this->assertSame([$target, (int) round(100 * $target / $width), 'image/webp'], [$size[0], $size[1], $size['mime']]);
            $this->assertSame(strlen($content), $bytes);
        }
    }

    /**
     * @return list<array{int, list<int>}>
     */
    public static function widths(): array
    {
        return [[480, []], [481, [480, 481]], [1000, [480, 960, 1000]], [1600, [480, 960, 1600]], [2000, [480, 960, 1600]]];
    }

    #[DataProvider('orientations')]
    public function test_each_library_turns_the_image_and_removes_its_metadata(string $library, string $format, int $orientation, string $corners): void
    {
        if (! extension_loaded($library)) {
            $this->markTestSkipped("The $library extension is not installed.");
        }

        $bytes = self::withOrientation(self::image(1000, 600, $format), $orientation);
        $this->assertStringContainsString('SECRET', $bytes);

        $image = $library === 'gd' ? MediaVariants::gd("image/$format", $bytes) : MediaVariants::imagick("image/$format", $bytes);

        $this->assertSame($orientation >= 5 ? [600, 1000, [480, 600]] : [1000, 600, [480, 960, 1000]], [$image['width'], $image['height'], array_keys($image['copies'])]);

        foreach ($image['copies'] as $width => $webp) {
            $this->assertStringNotContainsString('SECRET', $webp);
            $this->assertStringNotContainsString('EXIF', $webp);

            $copy = imagecreatefromstring($webp) ?: throw new RuntimeException('Not an image.');
            $height = (int) round($image['height'] * $width / $image['width']);
            $this->assertSame([$width, $height], [imagesx($copy), imagesy($copy)]);
            $found = '';

            foreach ([[10, 10], [$width - 10, 10], [10, $height - 10], [$width - 10, $height - 10]] as [$x, $y]) {
                $color = imagecolorsforindex($copy, (int) imagecolorat($copy, $x, $y));
                $found .= match ([$color['red'] > 128, $color['green'] > 128, $color['blue'] > 128]) {
                    [true, false, false] => 'r',
                    [false, true, false] => 'g',
                    [false, false, true] => 'b',
                    [true, true, true] => 'w',
                    default => '?',
                };
            }

            $this->assertSame($corners, $found);
        }
    }

    /**
     * The corners as they are shown: top left, top right, bottom left, bottom right. Stored: red, green, blue, white.
     *
     * @return iterable<string, array{string, string, int, string}>
     */
    public static function orientations(): iterable
    {
        foreach (['gd', 'imagick'] as $library) {
            foreach ([1 => 'rgbw', 'grwb', 'wbgr', 'bwrg', 'rbgw', 'brwg', 'wgbr', 'gwrb'] as $orientation => $corners) {
                yield "$library jpeg $orientation" => [$library, 'jpeg', $orientation, $corners];
            }

            yield "$library png 6" => [$library, 'png', 6, 'brwg'];
        }
    }

    #[DataProvider('libraries')]
    public function test_each_library_keeps_transparency(string $library): void
    {
        if (! extension_loaded($library)) {
            $this->markTestSkipped("The $library extension is not installed.");
        }

        $image = imagecreatetruecolor(1000, 10);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();

        $copies = ($library === 'gd' ? MediaVariants::gd('image/png', $bytes) : MediaVariants::imagick('image/png', $bytes))['copies'];

        $copy = imagecreatefromstring($copies[480]) ?: throw new RuntimeException('Not an image.');
        $this->assertSame(127, imagecolorsforindex($copy, (int) imagecolorat($copy, 5, 2))['alpha']);
    }

    /**
     * @return list<array{string}>
     */
    public static function libraries(): array
    {
        return [['gd'], ['imagick']];
    }

    public function test_the_recorded_size_is_the_one_shown(): void
    {
        $media = $this->upload(self::withOrientation(self::image(1000, 600, 'jpeg'), 6));

        $this->assertSame([600, 1000], [$media->width, $media->height]);
    }

    public function test_an_animation_is_served_as_uploaded(): void
    {
        $frame = "\x21\xF9\x04\x00\x0A\x00\x00\x00".substr(self::image(600, 10, 'gif'), 13 + 3 * 256, -1);
        $gif = substr(self::image(600, 10, 'gif'), 0, 13 + 3 * 256);

        foreach ([$gif.$frame.$frame.';', substr_replace(self::image(600, 10), pack('N', 8).'acTL'.pack('NN', 2, 0).pack('N', crc32('acTL'.pack('NN', 2, 0))), 33, 0)] as $bytes) {
            $this->assertSame([], $this->upload($bytes)->variants);
        }
    }

    public function test_an_upload_whose_copies_fail_is_kept_as_it_is(): void
    {
        Exceptions::fake();
        // The header is right, the pixels are not there.
        $bytes = substr(self::image(1000, 600), 0, 60);

        $media = $this->upload($bytes);

        $this->assertNull($media->variants);
        $this->assertSame([$media->path], Storage::disk('public')->allFiles());
        $this->assertSame($bytes, Storage::disk('public')->get($media->path));
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_the_copies_are_made_after_the_answer_and_a_page_shows_the_original_until_then(): void
    {
        $deferred = $this->holdDeferred();

        $media = $this->upload(self::image(1000, 100));
        Page::factory()->create(['path' => '/about', 'blocks' => [self::block($media->path)]]);

        $this->assertNull($media->variants);
        $this->assertSame([$media->path], Storage::disk('public')->allFiles());
        $this->get('/about')->assertInertia(fn (Assert $page) => $page->where('images', [$media->src() => ['width' => 1000, 'height' => 100, 'variants' => []]]));
        $this->get(route('admin.media.index'))->assertInertia(fn (Assert $page) => $page->where('media.data.0.thumbnail', $media->src()));

        $this->assertCount(1, $deferred);
        ($deferred->first())();
        $this->get('/about')->assertInertia(fn (Assert $page) => $page->where('images', fn ($images): bool => count($images[$media->src()]['variants']) === 3));
        $this->get(route('admin.media.index'))->assertInertia(fn (Assert $page) => $page->where('media.data.0.thumbnail', substr($media->src(), 0, -4).'-480.webp'));
    }

    public function test_an_image_deleted_before_its_copies_are_made_is_not_a_failure(): void
    {
        $deferred = $this->holdDeferred();
        $media = $this->upload(self::image(1000, 100));
        $this->delete(route('admin.media.destroy', $media))->assertSessionHasNoErrors();

        ($deferred->first())();

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertDatabaseEmpty('media');
    }

    public function test_an_image_too_large_to_decode_is_refused_from_its_header(): void
    {
        $bomb = substr_replace(self::image(600, 10), pack('NN', 50000, 50000), 16, 8);

        foreach (['gd', 'imagick'] as $library) {
            try {
                $library === 'gd' ? MediaVariants::gd('image/png', $bomb) : MediaVariants::imagick('image/png', $bomb);
                $this->fail('It was decoded.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('50000 x 50000 pixels', $exception->getMessage());
            }
        }
    }

    public function test_deleting_an_image_deletes_its_copies(): void
    {
        $media = $this->upload(self::image(1000, 100));
        $page = Page::factory()->create(['blocks' => [self::block($media->variants[0]['path'] ?? '')]]);

        $this->delete(route('admin.media.destroy', $media))->assertSessionHasErrors('usages/0');
        $this->assertCount(4, Storage::disk('public')->allFiles());
        $page->delete();

        // It may come back.
        $this->delete(route('admin.media.destroy', $media))->assertSessionHasErrors(['usages/0' => "The page \"$page->title\" ($page->path), in the trash, uses this image."]);
        $page->forceDelete();

        $this->delete(route('admin.media.destroy', $media))->assertSessionHasNoErrors();
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_the_command_completes_the_library_and_then_changes_nothing(): void
    {
        $media = $this->upload(self::image(1000, 100));
        $expected = Storage::disk('public')->allFiles();
        Storage::disk('public')->delete($media->variants[1]['path'] ?? '');
        $old = $this->media('media/old.jpg', self::withOrientation(self::image(1000, 600, 'jpeg'), 6));
        $small = $this->media('media/small.png', self::image(3, 2));

        $this->assertSame([0, ['ok' => true, 'generated' => 3, 'unchanged' => 0, 'failed' => []]], $this->command());

        $this->assertSame([], array_diff($expected, Storage::disk('public')->allFiles()));
        $this->assertSame([600, 1000, ['media/old-480.webp', 'media/old-600.webp']], [$old->refresh()->width, $old->height, array_column($old->variants ?? [], 'path')]);
        $this->assertSame([], $small->refresh()->variants);

        $files = Storage::disk('public')->allFiles();
        $rows = DB::table('media')->orderBy('id')->get();
        $this->assertSame([0, ['ok' => true, 'generated' => 0, 'unchanged' => 3, 'failed' => []]], $this->command());
        $this->assertSame($files, Storage::disk('public')->allFiles());
        $this->assertEquals($rows, DB::table('media')->orderBy('id')->get());
    }

    public function test_the_command_names_the_images_it_cannot_read_and_goes_on(): void
    {
        $this->media('media/broken.png', substr(self::image(1000, 600), 0, 60));
        $this->media('media/bomb.png', substr_replace(self::image(600, 10), pack('NN', 50000, 50000), 16, 8));
        $good = $this->media('media/good.png', self::image(1000, 600));

        [$status, $report] = $this->command();

        $this->assertSame([1, false, 1], [$status, $report['ok'], $report['generated']]);
        $this->assertSame(['/storage/media/broken.png', '/storage/media/bomb.png'], array_column($report['failed'], 'src'));
        $this->assertCount(3, $good->refresh()->variants ?? []);
    }

    public function test_a_failure_keeps_the_copies_that_are_there(): void
    {
        $disk = Storage::disk('public');
        $media = $this->upload(self::image(1000, 100));
        $variants = $media->variants ?? [];
        $disk->delete([$media->path, $variants[0]['path']]);

        $this->assertSame(1, $this->command()[0]);
        $this->assertSame([$variants[2]['path'], $variants[1]['path']], $disk->allFiles());
        $this->assertSame($variants, $media->refresh()->variants);

        // Nothing is left to show, so the page asks for the original.
        $disk->delete($disk->allFiles());
        $this->assertSame(1, $this->command()[0]);
        $this->assertNull($media->refresh()->variants);
    }

    public function test_a_page_carries_what_its_images_need_with_one_query(): void
    {
        $photo = $this->upload(self::image(1000, 100));
        $logo = $this->upload(self::image(3, 2));
        $this->upload(self::image(4, 2));
        Site::current()->save(['header' => [self::block($logo->path)]]);
        Page::factory()->create(['path' => '/about', 'blocks' => [
            (object) ['id' => 'h', 'type' => 'core/hero-with-image', 'version' => 1, 'props' => (object) [
                'title' => 'Oak', 'text' => 'Tables.', 'buttonLabel' => 'Visit', 'buttonHref' => '/', 'src' => $photo->src(), 'alt' => '',
            ], 'children' => []],
            self::block($photo->path),
            self::block('media/unknown.png'),
            (object) ['id' => 'e', 'type' => 'core/image', 'version' => 1, 'props' => (object) ['src' => "https://example.com{$photo->src()}", 'alt' => ''], 'children' => []],
        ]]);
        Page::factory()->create(['path' => '/text']);
        $stem = substr($photo->src(), 0, -4);

        DB::enableQueryLog();
        $response = $this->get('/about')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('blocks.1.props', ['src' => $photo->src(), 'alt' => ''])
            ->where('images', fn ($images): bool => $images->sortKeys()->all() === collect([
                $photo->src() => ['width' => 1000, 'height' => 100, 'variants' => [
                    ['src' => "$stem-480.webp", 'width' => 480], ['src' => "$stem-960.webp", 'width' => 960], ['src' => "$stem-1000.webp", 'width' => 1000],
                ]],
                $logo->src() => ['width' => 3, 'height' => 2, 'variants' => []],
            ])->sortKeys()->all()));
        $this->assertCount(1, array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], '"media"')));
        $response->assertOk();

        Site::current()->save(['header' => []]);
        DB::flushQueryLog();
        $this->assertStringContainsString('"images":{}', (string) $this->get('/text')->assertOk()->getContent());
        $this->assertSame([], array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], '"media"')));
    }

    private function holdDeferred(): DeferredCallbackCollection
    {
        // Laravel runs what is in it once the answer is sent: here the test does.
        $this->app->instance(DeferredCallbackCollection::class, $deferred = new class extends DeferredCallbackCollection
        {
            public function invokeWhen(?Closure $when = null): void {}
        });

        return $deferred;
    }

    private function upload(string $bytes): Media
    {
        $path = storage_path('upload');
        File::put($path, $bytes);

        $this->actingAs(User::factory()->create())
            ->post(route('admin.media.store'), ['file' => new UploadedFile($path, 'photo.png', 'image/png', test: true)])
            ->assertRedirect(route('admin.media.index'))
            ->assertSessionHasNoErrors();
        File::delete($path);

        return Media::query()->latest('id')->firstOrFail();
    }

    /** An image uploaded before the copies existed. */
    private function media(string $path, string $bytes): Media
    {
        Storage::disk('public')->put($path, $bytes);
        $size = getimagesizefromstring($bytes) ?: throw new RuntimeException('Not an image.');

        return Media::query()->create([
            'path' => $path, 'name' => 'photo', 'mime_type' => $size['mime'], 'size' => strlen($bytes), 'width' => $size[0], 'height' => $size[1],
        ]);
    }

    /**
     * @return array{int, array<string, mixed>}
     */
    private function command(): array
    {
        return [Artisan::call('narvi:media:variants', ['--json' => true]), json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)];
    }

    private static function block(string $path): object
    {
        return (object) ['id' => 'i'.md5($path), 'type' => 'core/image', 'version' => 1, 'props' => (object) ['src' => "/storage/$path", 'alt' => ''], 'children' => []];
    }

    /**
     * Four quarters: red and green above, blue and white below.
     */
    private static function image(int $width, int $height, string $format = 'png'): string
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        [$x, $y] = [intdiv($width, 2), intdiv($height, 2)];
        imagefilledrectangle($image, 0, 0, $x, $y, 0xFF0000);
        imagefilledrectangle($image, $x, 0, $width, $y, 0x00FF00);
        imagefilledrectangle($image, 0, $y, $x, $height, 0x0000FF);
        imagefilledrectangle($image, $x, $y, $width, $height, 0xFFFFFF);
        ob_start();
        match ($format) {
            'jpeg' => imagejpeg($image),
            'gif' => imagegif($image),
            default => imagepng($image),
        };

        return (string) ob_get_clean();
    }

    /**
     * The same file with EXIF data: the maker of the camera, "SECRET", and the orientation.
     */
    private static function withOrientation(string $bytes, int $orientation): string
    {
        $exif = "MM\0*".pack('N', 8).pack('n', 2)
            .pack('nnNN', 0x010F, 2, 7, 38)
            .pack('nnNnn', 0x0112, 3, 1, $orientation, 0)
            .pack('N', 0)."SECRET\0";

        return str_starts_with($bytes, "\xFF\xD8")
            ? substr_replace($bytes, "\xFF\xE1".pack('n', strlen($exif) + 8)."Exif\0\0".$exif, 2, 0)
            : substr_replace($bytes, pack('N', strlen($exif)).'eXIf'.$exif.pack('N', crc32('eXIf'.$exif)), 33, 0);
    }
}
