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
use Imagick;
use ImagickException;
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
        $this->assertCount(count($widths) + 2, Storage::disk('public')->allFiles());

        foreach ($media->variants ?? [] as ['width' => $target, 'path' => $path, 'bytes' => $bytes]) {
            $content = (string) Storage::disk('public')->get($path);
            $size = getimagesizefromstring($content) ?: [];

            $this->assertSame([$target, (int) round(100 * $target / $width), 'image/webp'], [$size[0], $size[1], $size['mime']]);
            $this->assertSame(strlen($content), $bytes);
        }
    }

    public function test_an_image_is_not_compressed_twice_at_its_own_width(): void
    {
        $webp = $this->media('media/small.webp', self::image(1000, 100, 'webp'));
        $png = $this->media('media/large.png', self::image(1000, 100));
        $this->command();

        $shown = Media::images([[(object) ['props' => (object) ['a' => $webp->src(), 'b' => $png->src()], 'children' => []]]], 'en');

        $this->assertSame(['/storage/media/small-480.webp', '/storage/media/small-960.webp', '/storage/media/small.webp'], array_column($shown[$webp->src()]['variants'], 'src'));
        $this->assertSame('/storage/media/large-1000.webp', $shown[$png->src()]['variants'][2]['src']);
    }

    public function test_one_that_is_much_heavier_than_its_copy_is_shown_as_the_copy(): void
    {
        $webp = $this->media('media/sky.webp', self::image(1000, 100, 'webp'));
        $this->command();
        $copy = $webp->refresh()->variants[2]['bytes'] ?? 0;
        // As one without loss.
        $webp->update(['size' => 2 * $copy + 1]);

        $shown = Media::images([], 'en', ['image' => $webp->src()])[$webp->src()];
        $this->assertSame('/storage/media/sky-1000.webp', $shown['variants'][2]['src']);

        // A drawing of few colours is the other way round.
        $drawing = $this->media('media/drawing.png', self::image(1000, 100));
        $this->command();
        $drawing->update(['size' => $drawing->refresh()->variants[2]['bytes'] ?? 0]);
        $this->assertSame($drawing->src(), Media::images([], 'en', ['image' => $drawing->src()])[$drawing->src()]['variants'][2]['src']);
    }

    public function test_there_is_room_for_an_image_before_its_colours_are_read(): void
    {
        $image = $this->media('media/large.png', self::image(3000, 2000));
        $before = (string) ini_get('memory_limit');

        try {
            ini_set('memory_limit', (string) (memory_get_usage(true) + 8 * 1024 ** 2));
            MediaVariants::shades($image, [255, 255, 255]);
            $this->assertGreaterThan(4 * 3000 * 2000 + memory_get_usage(), ini_parse_quantity((string) ini_get('memory_limit')));
        } finally {
            ini_set('memory_limit', $before);
        }
    }

    public function test_the_copy_as_wide_as_the_image_loses_less(): void
    {
        $image = imagecreatetruecolor(1000, 100);
        array_map(fn (int $x): bool => imageline($image, $x, 0, 999 - $x, 99, $x * 7919 % 0xFFFFFF), range(0, 999));
        ob_start();
        imagepng($image);
        $media = $this->upload((string) ob_get_clean());
        ob_start();
        imagewebp($image, quality: 80);

        $this->assertGreaterThan(1.2 * strlen((string) ob_get_clean()), collect($media->variants ?? [])->firstWhere('width', 1000)['bytes'] ?? 0);
    }

    public function test_the_command_adds_the_largest_copy_to_an_image_from_before_it(): void
    {
        $media = $this->upload(self::image(3000, 100));
        $media->forceFill(['variants' => array_slice($media->variants ?? [], 0, 3)])->save();

        $this->assertSame(1, $this->command()[1]['generated']);
        $this->assertSame([480, 960, 1600, 2560], array_column($media->refresh()->variants ?? [], 'width'));
        $this->assertSame(0, $this->command()[1]['generated']);
    }

    /**
     * @return list<array{int, list<int>}>
     */
    public static function widths(): array
    {
        return [[480, []], [481, [480, 481]], [1000, [480, 960, 1000]], [1600, [480, 960, 1600]], [2000, [480, 960, 1600, 2000]], [3000, [480, 960, 1600, 2560]]];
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

        $this->assertSame($orientation >= 5 ? [600, 1000, [480, 'share', 600]] : [1000, 600, [480, 960, 'share', 1000]], [$image['width'], $image['height'], array_keys($image['copies'])]);

        foreach ($image['copies'] as $name => $bytes) {
            $this->assertStringNotContainsString('SECRET', $bytes);
            $this->assertStringNotContainsStringIgnoringCase('EXIF', $bytes);
            $this->assertSame($name === 'share' ? 'image/jpeg' : 'image/webp', getimagesizefromstring($bytes)['mime'] ?? null);

            $width = $name === 'share' ? $image['width'] : $name;
            $copy = imagecreatefromstring($bytes) ?: throw new RuntimeException('Not an image.');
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

        // JPEG has none, so what was behind the image would be black.
        $share = imagecreatefromstring($copies['share']) ?: throw new RuntimeException('Not an image.');
        $this->assertSame(0xFFFFFF, imagecolorat($share, 5, 2));
    }

    #[DataProvider('libraries')]
    public function test_each_library_makes_a_jpeg_of_1200_pixels_at_most_for_shared_links(string $library): void
    {
        if (! extension_loaded($library)) {
            $this->markTestSkipped("The $library extension is not installed.");
        }

        foreach ([[3000, 1500, 1200, 600], [300, 200, 300, 200]] as [$width, $height, $shareWidth, $shareHeight]) {
            $bytes = self::image($width, $height);
            $copies = ($library === 'gd' ? MediaVariants::gd('image/png', $bytes) : MediaVariants::imagick('image/png', $bytes))['copies'];
            $size = getimagesizefromstring($copies['share']) ?: [];

            $this->assertSame([$shareWidth, $shareHeight, 'image/jpeg'], [$size[0], $size[1], $size['mime']]);
        }
    }

    /**
     * @param  'gd'|'imagick'  $library
     */
    #[DataProvider('libraries')]
    public function test_each_library_gives_the_same_colours_of_an_image(string $library): void
    {
        if (! extension_loaded($library)) {
            $this->markTestSkipped("The $library extension is not installed.");
        }

        $transparent = imagecreatetruecolor(64, 64);
        imagesavealpha($transparent, true);
        imagefill($transparent, 0, 0, (int) imagecolorallocatealpha($transparent, 0, 0, 0, 127));
        ob_start();
        imagepng($transparent);
        $quarters = [[255, 0, 0], [0, 255, 0], [0, 0, 255], [255, 255, 255]];
        $images = [['png', (string) ob_get_clean(), array_fill(0, 4, [252, 241, 226])]];

        foreach (['png', 'jpeg', 'webp', 'gif'] as $format) {
            $images[] = [$format, self::image(400, 400, $format), $quarters];
        }

        // As from a program for print.
        if (extension_loaded('imagick')) {
            $print = new Imagick;
            $print->readImageBlob(self::image(400, 400));
            $print->transformImageColorspace(Imagick::COLORSPACE_CMYK);
            $print->setImageFormat('jpeg');
            $images[] = ['jpeg', $print->getImageBlob(), $quarters];
        }

        foreach ($images as $at => [$format, $bytes, $expected]) {
            $shades = MediaVariants::shades($this->media("media/$at.$format", $bytes), [252, 241, 226], $library);
            $this->assertCount(256, $shades);

            foreach ([0, 15, 240, 255] as $corner => $part) {
                foreach ($expected[$corner] as $channel => $value) {
                    $this->assertEqualsWithDelta($value, $shades[$part][$channel], 6, "$library, image $at ($format), part $part");
                }
            }
        }
    }

    /**
     * @param  'gd'|'imagick'  $library
     */
    #[DataProvider('libraries')]
    public function test_an_image_that_moves_has_no_colours_to_check(string $library): void
    {
        $gif = self::image(48, 48, 'gif');
        $frame = "\x21\xF9\x04\x00\x0A\x00\x00\x00".substr($gif, 13 + 3 * 256, -1);

        $this->expectExceptionMessage('The image moves.');
        MediaVariants::shades($this->media('media/moves.gif', substr($gif, 0, 13 + 3 * 256).$frame.$frame.';'), [255, 255, 255], $library);
    }

    public function test_imagick_takes_the_first_picture_of_a_gif_in_the_size_of_the_gif(): void
    {
        if (! extension_loaded('imagick')) {
            $this->markTestSkipped('The imagick extension is not installed.');
        }

        $first = self::image(300, 200, 'gif');
        $head = 13 + 3 * 256;
        // Without the extension that says how long each one is shown, so that it does not count as an animation.
        $gif = substr($first, 0, $head).substr($first, $head, -1).substr(self::image(1, 1, 'gif'), $head);
        $image = MediaVariants::imagick('image/gif', substr_replace($gif, pack('vv', 600, 400), 6, 4));

        $this->assertSame([600, 400, [480, 'share', 600]], [$image['width'], $image['height'], array_keys($image['copies'])]);
        $copy = imagecreatefromstring($image['copies'][600]) ?: throw new RuntimeException('Not an image.');
        $this->assertGreaterThan(200, imagecolorsforindex($copy, (int) imagecolorat($copy, 280, 20))['green']);
    }

    public function test_imagick_reads_only_the_type_that_the_image_has_in_the_library(): void
    {
        if (! extension_loaded('imagick')) {
            $this->markTestSkipped('The imagick extension is not installed.');
        }

        foreach (['png', 'jpeg', 'webp', 'gif'] as $type) {
            foreach (array_diff(['png', 'jpeg', 'webp', 'gif'], [$type]) as $content) {
                try {
                    MediaVariants::imagick("image/$type", self::image(10, 10, $content));
                    $this->fail("It guessed $content for $type.");
                } catch (ImagickException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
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
            $media = $this->upload($bytes);
            $this->assertSame([[], []], [$media->variants, $media->share]);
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
        $this->assertCount(5, Storage::disk('public')->allFiles());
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
        // One from before the images for shared links.
        DB::table('media')->update(['share' => null]);
        $expected = Storage::disk('public')->allFiles();
        Storage::disk('public')->delete($media->variants[1]['path'] ?? '');
        $old = $this->media('media/old.jpg', self::withOrientation(self::image(1000, 600, 'jpeg'), 6));
        $small = $this->media('media/small.png', self::image(3, 2));

        $this->assertSame([0, ['ok' => true, 'generated' => 3, 'unchanged' => 0, 'failed' => []]], $this->command());

        $this->assertSame([], array_diff($expected, Storage::disk('public')->allFiles()));
        $this->assertSame([600, 1000, ['media/old-480.webp', 'media/old-600.webp']], [$old->refresh()->width, $old->height, array_column($old->variants ?? [], 'path')]);
        $this->assertSame(['media/old-share.jpg', 600, 1000], array_values(array_intersect_key($old->share ?? [], ['path' => 0, 'width' => 0, 'height' => 0])));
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
        $this->assertSame([$variants[2]['path'], $variants[1]['path'], $media->share['path'] ?? ''], $disk->allFiles());
        $this->assertSame($variants, $media->refresh()->variants);

        // Nothing is left to show, so the page asks for the original.
        $disk->delete($disk->allFiles());
        $this->assertSame(1, $this->command()[0]);
        $this->assertSame([null, null], [$media->refresh()->variants, $media->share]);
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

    public function test_the_icon_of_the_site_gets_png_copies_that_go_with_the_image(): void
    {
        $disk = Storage::disk('public');
        $media = $this->upload(self::image(600, 600));
        $files = $disk->allFiles();
        [$small, $large] = array_map(fn (int $side): string => substr($media->path, 0, -4)."-icon-$side.png", [48, 180]);

        Site::current()->save(['icon' => $media->src()]);

        foreach ([48 => $small, 180 => $large] as $side => $path) {
            $size = getimagesizefromstring((string) $disk->get($path)) ?: [];
            $this->assertSame([$side, $side, 'image/png'], [$size[0], $size[1], $size['mime']]);
        }

        $this->get('/')->assertSee(["<link rel=\"icon\" href=\"/storage/$small\">", "<link rel=\"apple-touch-icon\" href=\"/storage/$large\">"], false);

        // Lost with a backup: the page shows the image itself until the command makes them again.
        $disk->delete([$small, $large]);
        $this->get('/')->assertSee("<link rel=\"icon\" href=\"{$media->src()}\">", false);
        $this->assertSame([0, ['ok' => true, 'generated' => 0, 'unchanged' => 1, 'failed' => []]], $this->command());
        $disk->assertExists([$small, $large]);

        // Those of an icon that is no longer in use too.
        Site::current()->save(['icon' => null]);
        $this->assertCount(count($files) + 2, $disk->allFiles());
        $this->delete(route('admin.media.destroy', $media))->assertSessionHasNoErrors();
        $this->assertSame([], $disk->allFiles());
    }

    #[DataProvider('libraries')]
    public function test_each_library_makes_the_icon(string $library): void
    {
        if (! extension_loaded($library)) {
            $this->markTestSkipped("The $library extension is not installed.");
        }

        $bytes = self::image(600, 600);
        $copies = ($library === 'gd' ? MediaVariants::gd('image/png', $bytes, MediaVariants::ICONS) : MediaVariants::imagick('image/png', $bytes, MediaVariants::ICONS))['copies'];

        $this->assertSame([[48, 48, IMAGETYPE_PNG], [180, 180, IMAGETYPE_PNG]], array_map(
            fn (string $png): array => array_slice(getimagesizefromstring($png) ?: [], 0, 3),
            [$copies[48], $copies[180]],
        ));
    }

    public function test_an_icon_that_cannot_be_read_is_saved_and_shown_as_it_is(): void
    {
        Exceptions::fake();
        $media = $this->media('media/broken.png', substr(self::image(600, 600), 0, 60));

        Site::current()->save(['icon' => $media->src()]);

        $this->get('/')->assertSee('<link rel="icon" href="/storage/media/broken.png">', false);
        Exceptions::assertReported(RuntimeException::class);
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

    public function test_how_an_image_was_made_is_read_from_the_file_and_said_by_the_copy_for_channels(): void
    {
        $says = fn (string $type): string => '<Iptc4xmpExt:DigitalSourceType>http://cv.iptc.org/newscodes/digitalsourcetype/'.$type.'</Iptc4xmpExt:DigitalSourceType>';
        $share = fn (Media $media): string => (string) Storage::disk('public')->get($media->refresh()->share['path'] ?? '');

        // Nobody guesses.
        $silent = $this->upload(self::image(800, 800, 'jpeg'));
        $this->assertNull($silent->digital_source_type);
        $this->assertNull(Media::sourceTypeIn($share($silent)));
        $this->assertNull(Media::sourceTypeIn($says('digitalCapture').$says('trainedAlgorithmicMedia')));
        $this->assertNull(Media::sourceTypeIn($says('somethingElse')));

        $jpeg = self::image(800, 800, 'jpeg');
        $made = $this->upload(substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($says('trainedAlgorithmicMedia')) + 2).$says('trainedAlgorithmicMedia').substr($jpeg, 2));
        $this->assertSame('trainedAlgorithmicMedia', $made->digital_source_type);
        $this->assertSame('trainedAlgorithmicMedia', Media::sourceTypeIn($share($made)));

        foreach (['compositeWithTrainedAlgorithmicMedia', 'digitalCapture', null] as $type) {
            $this->put(route('admin.media.update', $made), ['alt' => 'A chair', 'digital_source_type' => $type])->assertSessionHasNoErrors();
            $this->assertSame($type, $made->refresh()->digital_source_type);
            $this->assertSame($type, Media::sourceTypeIn($share($made)));
            // Still one image, with one mark at most.
            $this->assertSame([800, 800, 'image/jpeg'], [...array_slice(getimagesizefromstring($share($made)) ?: [], 0, 2), (getimagesizefromstring($share($made)) ?: ['mime' => ''])['mime']]);
            $this->assertSame($type === null ? 0 : 1, substr_count($share($made), 'http://ns.adobe.com/xap/1.0/'));
            $this->assertSame(strlen($share($made)), $made->share['bytes'] ?? null);
        }

        $this->put(route('admin.media.update', $made), ['alt' => 'A chair', 'digital_source_type' => 'madeUp'])->assertSessionHasErrors('digital_source_type');
        $this->assertSame([], array_values(array_diff(MediaVariants::recorded($made), Storage::disk('public')->allFiles())));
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
            'webp' => imagewebp($image),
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
