<?php

namespace Tests\Feature\Admin;

use App\Http\Requests\Admin\MediaUploadRequest;
use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Narvi\Core\Blocks\Installer;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\InstallsBlocks;
use Tests\TestCase;

class MediaTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_guests_unverified_and_unapproved_accounts_reach_no_route(): void
    {
        $media = $this->media();

        $this->assertNoRouteAnswers($media, route('login'));
        $this->actingAs(User::factory()->unverified()->create());
        $this->assertNoRouteAnswers($media, route('verification.notice'));
        $this->actingAs(User::factory()->unapproved()->create());
        $this->assertNoRouteAnswers($media, route('approval.pending'));
    }

    #[DataProvider('types')]
    public function test_an_approved_user_uploads_each_type_of_image(string $extension, string $mimeType): void
    {
        $this->actingAs($user = User::factory()->create());

        // The name and the type sent by the client are both wrong.
        $this->upload(self::image($extension), 'page.html', 'text/html')
            ->assertRedirect(route('admin.media.index'))
            ->assertSessionHasNoErrors();

        $media = Media::sole();
        $this->assertMatchesRegularExpression("~^media/[A-Za-z0-9]{40}\.$extension$~D", $media->path);
        $this->assertEqualsCanonicalizing([$media->path, substr($media->path, 0, -strlen(".$extension")).'-share.jpg'], Storage::disk('public')->allFiles());
        $this->assertSame(self::image($extension), Storage::disk('public')->get($media->path));
        $this->assertSame(
            ['page.html', $mimeType, strlen(self::image($extension)), 3, 2, null, $user->id],
            [$media->name, $media->mime_type, $media->size, $media->width, $media->height, $media->alt, $media->uploaded_by],
        );
    }

    public function test_the_picker_of_the_builder_gets_the_image_that_it_uploads(): void
    {
        $this->actingAs(User::factory()->create());

        $answer = $this->withHeader('Accept', 'application/json')->upload(self::image('png'), 'sofa.png')->assertCreated();
        $media = Media::sole();
        $this->assertSame(['sofa.png', $media->src(), null], [$answer['image']['name'], $answer['image']['src'], $answer['image']['alt']]);
        // The same as the list has.
        $this->get(route('admin.media.library'))->assertJsonPath('media.data.0.id', $answer['image']['id']);

        $this->upload('text', 'text.png')->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertCount(1, Media::all());
    }

    /**
     * @return list<array{string, string}>
     */
    public static function types(): array
    {
        return [['jpg', 'image/jpeg'], ['png', 'image/png'], ['webp', 'image/webp'], ['gif', 'image/gif'], ['avif', 'image/avif']];
    }

    #[DataProvider('refusedFiles')]
    public function test_a_file_that_is_not_an_acceptable_image_is_refused(string $content, string $name, string $mimeType): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->upload($content, $name, $mimeType)->assertSessionHasErrors('file');

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(0, Media::query()->count());
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function refusedFiles(): array
    {
        // The header of a GIF: its signature, then the width and the height.
        $gif = fn (int $width, int $height): string => substr_replace(self::image('gif'), pack('vv', $width, $height), 6, 4);

        return [
            'SVG' => ['<svg xmlns="http://www.w3.org/2000/svg" width="3" height="2"><script>alert(1)</script></svg>', 'logo.svg', 'image/svg+xml'],
            'SVG named .png' => ['<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="3" height="2"/>', 'logo.png', 'image/png'],
            'valid image named .php' => [self::image('jpg'), 'photo.php', 'image/jpeg'],
            'PHP named .jpg' => ['<?php echo 1;', 'photo.jpg', 'image/jpeg'],
            'HTML named .gif' => ['<!doctype html><script>alert(1)</script>', 'photo.gif', 'image/gif'],
            'HTML that starts like a GIF' => ['GIF89a<!-- --><script>alert(1)</script>', 'photo.gif', 'image/gif'],
            'valid image followed by HTML' => [self::image('png').'<HTML><body onload=alert(1)>', 'photo.png', 'image/png'],
            'valid image followed by PHP' => [self::image('jpg').'<?php echo 1;', 'photo.jpg', 'image/jpeg'],
            'truncated image' => [substr(self::image('jpg'), 0, 20), 'photo.jpg', 'image/jpeg'],
            'too wide' => [$gif(MediaUploadRequest::MAX_SIDE + 1, 1), 'photo.gif', 'image/gif'],
            'too tall' => [$gif(1, MediaUploadRequest::MAX_SIDE + 1), 'photo.gif', 'image/gif'],
            'no width' => [$gif(0, 1), 'photo.gif', 'image/gif'],
            'too large' => [str_pad(self::image('png'), MediaUploadRequest::MAX_KILOBYTES * 1024 + 1, "\0"), 'photo.png', 'image/png'],
            'empty' => ['', 'photo.png', 'image/png'],
        ];
    }

    public function test_the_largest_dimensions_are_accepted(): void
    {
        $this->actingAs(User::factory()->create());
        $side = MediaUploadRequest::MAX_SIDE;

        $this->upload(substr_replace(self::image('gif'), pack('vv', $side, $side), 6, 4))->assertSessionHasNoErrors();

        $this->assertSame([$side, $side], [Media::sole()->width, Media::sole()->height]);
    }

    public function test_a_missing_file_is_refused(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.media.store'))->assertSessionHasErrors('file');
        $this->post(route('admin.media.store'), ['file' => 'photo.jpg'])->assertSessionHasErrors('file');
    }

    public function test_a_name_the_database_cannot_hold_is_cleaned(): void
    {
        $this->actingAs(User::factory()->create());

        $this->upload(self::image('png'), "a\0b\xFF".str_repeat('é', 300))->assertSessionHasNoErrors();

        $this->assertSame('ab?'.str_repeat('é', 252), Media::sole()->name);
    }

    public function test_the_library_lists_the_images_and_says_when_the_link_is_missing(): void
    {
        $media = $this->media();
        $this->withoutVite();
        $public = storage_path('public');
        File::ensureDirectoryExists($public);
        $this->app->usePublicPath($public);
        config(['filesystems.disks.public.root' => Storage::disk('public')->path('')]);
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.media.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/media/index')
            ->where('linked', false)
            ->where('media.data.0.id', $media->id)
            ->where('media.data.0.src', "/storage/$media->path")
            ->has('maxBytes'));

        File::link(Storage::disk('public')->path(''), "$public/storage");

        $this->get(route('admin.media.library'))->assertOk()
            ->assertJsonPath('linked', true)
            ->assertJsonPath('media.data.0.src', "/storage/$media->path")
            ->assertJsonPath('media.data.0.alt', 'A chair');
    }

    public function test_the_views_count_and_keep_the_images_that_need_a_look(): void
    {
        $chair = $this->media();
        [$vase, $table] = array_map(fn (string $name): Media => tap($chair->replicate(), fn (Media $media) => $media->fill(['name' => $name, 'path' => "media/$name", 'alt' => null])->save()), ['vase.png', 'table.png']);
        $chair->update(['digital_source_type' => 'trainedAlgorithmicMedia']);
        $table->update(['alt' => 'A table', 'digital_source_type' => 'compositeWithTrainedAlgorithmicMedia']);
        $this->withoutVite()->actingAs(User::factory()->create());

        foreach (['all' => [$table, $vase, $chair], 'without-alt' => [$vase], 'ai' => [$table, $chair], 'nonsense' => [$table, $vase, $chair]] as $view => $shown) {
            $this->get(route('admin.media.index', ['view' => $view]))->assertInertia(fn (Assert $page) => $page
                ->where('view', $view === 'nonsense' ? 'all' : $view)
                ->where('counts', ['all' => 3, 'without-alt' => 1, 'ai' => 2])
                ->where('media.data', fn (Collection $media): bool => $media->pluck('id')->all() === array_column($shown, 'id')));
        }

        // The search stays in the view, and the picker of the builder has no views.
        $this->get(route('admin.media.index', ['view' => 'ai', 'search' => 'vase']))->assertInertia(fn (Assert $page) => $page->where('media.total', 0)->where('media.search', 'vase'));
        $this->get(route('admin.media.library', ['view' => 'without-alt']))->assertJsonPath('media.total', 3);
    }

    public function test_the_alternative_text_is_updated_and_removed(): void
    {
        $media = $this->media();
        $this->actingAs(User::factory()->create());

        $this->put(route('admin.media.update', $media), ['alt' => ' An ash chair ', 'path' => 'media/other.jpg'])->assertRedirect(route('admin.media.index'));
        $this->assertSame(['An ash chair', $media->path], [$media->refresh()->alt, $media->path]);

        foreach ([['alt' => str_repeat('a', 1001)], ['alt' => "a\0b"], ['alt' => ['a']], []] as $data) {
            $this->put(route('admin.media.update', $media), $data)->assertSessionHasErrors('alt');
        }

        $this->put(route('admin.media.update', $media), ['alt' => ''])->assertSessionHasNoErrors();
        $this->assertNull($media->refresh()->alt);
    }

    public function test_an_unused_image_is_deleted_with_its_file(): void
    {
        $media = $this->media();
        $this->actingAs(User::factory()->create());

        $this->delete(route('admin.media.destroy', $media))->assertRedirect(route('admin.media.index'))->assertSessionHasNoErrors();

        $this->assertModelMissing($media);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->delete(route('admin.media.destroy', $media))->assertNotFound();
        $this->delete('/admin/media/'.str_repeat('9', 30))->assertMethodNotAllowed();
    }

    public function test_an_image_in_use_is_not_deleted_and_every_page_is_named(): void
    {
        $media = $this->media();
        $image = fn (string $src): object => (object) ['id' => 'i', 'type' => 'core/image', 'version' => 1, 'props' => (object) ['src' => $src, 'alt' => ''], 'children' => []];

        Page::factory()->draft()->create(['title' => 'Nested', 'path' => '/a', 'blocks' => [
            (object) ['id' => 's', 'type' => 'core/section', 'version' => 1, 'props' => (object) [], 'children' => [$image($media->src())]],
        ]]);
        Page::factory()->create(['title' => 'Absolute', 'path' => '/b', 'blocks' => [$image('https://example.com'.$media->src())]]);
        Page::factory()->create(['title' => 'Other', 'path' => '/c', 'blocks' => [$image('/storage/media/other.png')]]);
        Page::factory()->create(['title' => 'Encoded', 'path' => '/d', 'blocks' => [$image('/storage/media/%63hair1234%2Epng')]]);
        Site::current()->save(['header' => [$image('/storage/media/chair1234%2epng')], 'footer' => [$image($media->src())]]);
        $this->actingAs(User::factory()->admin()->create());

        $this->delete(route('admin.media.destroy', $media))->assertSessionHasErrors([
            'usages/0' => 'The page "Nested" (/a) uses this image.',
            'usages/1' => 'The page "Absolute" (/b) uses this image.',
            'usages/2' => 'The page "Encoded" (/d) uses this image.',
            'usages/3' => 'The header of the site uses this image.',
            'usages/4' => 'The footer of the site uses this image.',
        ])->assertInertiaFlash('usedAt', [
            ...array_map(
                fn (string $path): string => route('admin.pages.edit', Page::query()->where('path', $path)->sole(), absolute: false),
                ['usages/0' => '/a', 'usages/1' => '/b', 'usages/2' => '/d'],
            ),
            'usages/3' => '/admin/site/header',
            'usages/4' => '/admin/site/footer',
        ]);

        $this->assertModelExists($media);
        Storage::disk('public')->assertExists($media->path);
    }

    public function test_the_details_of_an_image_say_where_it_is_used(): void
    {
        $media = $this->media();
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson(route('admin.media.uses', $media))->assertOk()->assertJsonPath('uses', [])
            // What these use is not known.
            ->assertJsonPath('modulesOff', fn (array $titles): bool => in_array('Shop', $titles, true));

        // A smaller copy is the same image.
        $image = (object) ['id' => 'i', 'type' => 'core/image', 'version' => 1, 'props' => (object) ['src' => '/storage/media/chair1234-480.webp', 'alt' => ''], 'children' => []];
        $page = Page::factory()->create(['title' => 'Team', 'path' => '/team', 'blocks' => [$image, (object) [...(array) $image, 'id' => 'j']]]);
        $deleted = Page::factory()->create(['title' => 'Old', 'path' => '/old', 'share_image' => $media->src()]);
        $deleted->delete();
        Page::factory()->create(['path' => '/other', 'blocks' => [(object) [...(array) $image, 'props' => (object) ['src' => '/storage/media/chair12345.png', 'alt' => 'chair1234']]]]);
        Site::current()->save(['icon' => $media->src(), 'languages' => (object) ['it' => (object) ['header' => [$image]]]]);
        $uses = [
            ['name' => 'page "Old" (/old), in the trash', 'href' => null],
            ['name' => 'page "Team" (/team)', 'href' => "/admin/pages/$page->id/edit"],
            ['name' => 'header of the site in Italian', 'href' => '/admin/site/header?language=it'],
            ['name' => 'site, as its icon', 'href' => '/admin/site#identity'],
        ];
        $this->getJson(route('admin.media.uses', $media))->assertJsonPath('uses', $uses);

        // Only an administrator can open the screens of the site.
        $this->actingAs(User::factory()->create())->getJson(route('admin.media.uses', $media))
            ->assertJsonPath('uses', [...array_slice($uses, 0, 2), ['name' => $uses[2]['name'], 'href' => null], ['name' => $uses[3]['name'], 'href' => null]]);
    }

    public function test_several_images_are_deleted_at_once_and_those_in_use_are_named(): void
    {
        $chair = $this->media();
        [$vase, $table, $lamp] = array_map($this->another(...), ['vase.png', 'table.png', 'lamp.png']);
        $page = Page::factory()->create(['title' => 'Team', 'path' => '/team', 'share_image' => $table->src()]);
        $this->actingAs(User::factory()->create());

        $this->delete(route('admin.media.destroy-many'), ['ids' => [$chair->id, $vase->id, $table->id, 999_999]])
            ->assertSessionHasErrors(['usages/0' => 'table.png: The page "Team" (/team) uses this image.'])
            ->assertInertiaFlash('usedAt', ['usages/0' => "/admin/pages/$page->id/edit"])
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => '2 images deleted.']);
        $this->assertSame([$table->id, $lamp->id], Media::query()->orderBy('id')->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$table->path, $lamp->path], Storage::disk('public')->allFiles());

        $this->delete(route('admin.media.destroy-many'), ['ids' => [$lamp->id]])->assertSessionHasNoErrors()->assertRedirect(route('admin.media.index'));
        $this->assertModelMissing($lamp);

        foreach ([[], ['ids' => []], ['ids' => 'all'], ['ids' => range(1, 51)]] as $sent) {
            $this->delete(route('admin.media.destroy-many'), $sent)->assertSessionHasErrors('ids');
        }

        $this->delete(route('admin.media.destroy-many'), ['ids' => ['x']])->assertSessionHasErrors('ids.0');
        $this->assertModelExists($table);
    }

    public function test_the_library_is_sorted_and_shows_the_images_that_nothing_uses(): void
    {
        $chair = $this->media();
        [$vase, $table] = array_map($this->another(...), ['Vase.png', 'table.png']);
        $vase->update(['size' => 500]);
        Page::factory()->draft()->create(['share_image' => $vase->src()]);
        $this->withoutVite()->actingAs(User::factory()->create());

        foreach ([
            '' => [$table, $vase, $chair], 'sort=oldest' => [$chair, $vase, $table], 'sort=name' => [$chair, $table, $vase], 'sort=size' => [$vase, $table, $chair],
            'sort=nonsense' => [$table, $vase, $chair], 'sort[]=name' => [$table, $vase, $chair], 'view=unused' => [$table, $chair], 'view=unused&sort=oldest' => [$chair, $table],
        ] as $query => $shown) {
            $this->get(route('admin.media.index')."?$query")->assertInertia(fn (Assert $page) => $page
                ->where('sort', preg_match('/sort=(oldest|name|size)/', $query, $sort) === 1 ? $sort[1] : 'newest')
                ->where('media.data', fn (Collection $media): bool => $media->pluck('id')->all() === array_column($shown, 'id')));
        }

        $this->get(route('admin.media.index', ['view' => 'unused']))->assertInertia(fn (Assert $page) => $page
            ->where('counts', ['all' => 3, 'without-alt' => 0, 'ai' => 0, 'unused' => 2])
            // What a module that is off uses is not known.
            ->where('modulesOff', fn (Collection $titles): bool => $titles->contains('Shop')));
        $this->get(route('admin.media.index'))->assertInertia(fn (Assert $page) => $page->where('modulesOff', []));
    }

    public function test_a_credit_written_in_the_library_changes_on_every_page(): void
    {
        $this->actingAs(User::factory()->create());
        Site::current()->save(['language' => 'it']);
        $media = $this->media();
        $image = (object) ['id' => 'i', 'type' => 'core/image', 'version' => 1, 'props' => (object) ['src' => $media->src(), 'alt' => '', 'showCredit' => true], 'children' => []];
        Page::factory()->create(['path' => '/one', 'blocks' => [$image]]);
        Page::factory()->create(['path' => '/two', 'blocks' => [(object) ['id' => 's', 'type' => 'core/section', 'version' => 1, 'props' => (object) [], 'children' => [$image]]]]);
        Page::factory()->create(['path' => '/without', 'blocks' => [(object) [...(array) $image, 'props' => (object) ['src' => $media->src(), 'alt' => '']]]]);
        $credit = fn (string $path): mixed => $this->get($path)->assertOk()->viewData('page')['props']['images']->{$media->src()}['credit'] ?? null;

        // A day alone credits nobody.
        $this->put(route('admin.media.update', $media), ['alt' => 'A chair', 'taken_on' => '2025-06-01'])->assertSessionHasNoErrors();
        $this->assertNull($credit('/one'));

        $this->put(route('admin.media.update', $media), ['alt' => 'A chair', 'creator' => 'Anna Rossi', 'license_url' => 'https://oak.example/license'])->assertSessionHasNoErrors();

        foreach (['/one', '/two'] as $path) {
            $this->assertSame(['text' => null, 'creator' => 'Anna Rossi', 'date' => '2025-06-01', 'day' => '1 giugno 2025', 'license' => 'https://oak.example/license'], $credit($path));
        }

        // Visitors can read the source of the page.
        $this->get('/without')->assertOk()->assertSee('chair1234')->assertDontSee('Anna Rossi');

        // Sicilian, which Carbon does not have.
        Site::current()->save(['language' => 'scn']);
        $this->assertSame('2025-06-01', $credit('/one')['day']);

        foreach (['creator' => ["a\0b", str_repeat('a', 256)], 'credit' => [['a']], 'taken_on' => ['yesterday', '2999-01-01'], 'license_url' => ['javascript:alert(1)', 'http://oak.example', '/license']] as $field => $values) {
            foreach ($values as $value) {
                $this->put(route('admin.media.update', $media), ['alt' => 'A chair', $field => $value])->assertSessionHasErrors($field);
            }
        }

        $this->put(route('admin.media.update', $media), ['alt' => 'A chair', 'creator' => ''])->assertSessionHasNoErrors();
        $this->assertNull($credit('/two'));
    }

    public function test_a_share_image_and_the_icon_are_not_deleted(): void
    {
        $this->actingAs(User::factory()->create());
        $media = $this->media();
        Page::factory()->draft()->create(['title' => 'About', 'path' => '/about', 'share_image' => $media->src()]);
        Site::current()->save(['share_image' => $media->src(), 'icon' => $media->src()]);

        $this->deleteJson(route('admin.media.destroy', $media))->assertUnprocessable()->assertJsonValidationErrors([
            'usages/0' => 'The page "About" (/about) uses this image.',
            'usages/1' => 'The site uses this image for links to its pages.',
            'usages/2' => 'The site uses this image as its icon.',
        ]);
        $this->assertModelExists($media);
    }

    public function test_an_image_in_the_tree_of_a_composite_is_not_deleted(): void
    {
        $media = $this->media();
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/banner' => [
            'block.json' => (string) json_encode([
                'contract' => 1, 'type' => 'site/banner', 'version' => 1, 'kind' => 'composite',
                'title' => 'Banner', 'description' => 'The banner of the site.',
                'props' => ['type' => 'object', 'additionalProperties' => false, 'properties' => (object) []],
                'children' => [],
                'tree' => ['type' => 'core/image', 'version' => 1, 'props' => ['src' => $media->src(), 'alt' => ''], 'children' => []],
            ]),
            'fixtures.json' => '[{"name": "default", "props": {}}]',
        ]]));
        $this->actingAs(User::factory()->create());

        $this->delete(route('admin.media.destroy', $media))
            ->assertSessionHasErrors(['usages/0' => 'The block "site/banner" uses this image.']);

        $this->assertModelExists($media);
    }

    public function test_an_image_in_an_example_of_a_composite_is_not_deleted(): void
    {
        $media = $this->media();
        $this->assertSame([], $this->app->make(Installer::class)->install(['site/banner' => self::composite('site/banner', [
            'tree' => self::tree('core/image', ['src' => ['$bind' => 'text'], 'alt' => '']),
        ], [['name' => 'default', 'props' => ['text' => $media->src()]]])]));
        $this->actingAs(User::factory()->create());

        $this->delete(route('admin.media.destroy', $media))
            ->assertSessionHasErrors(['usages/0' => 'The block "site/banner" uses this image.']);

        $this->assertModelExists($media);
    }

    public function test_the_files_of_no_image_are_listed_and_deleted_only_when_asked(): void
    {
        $disk = Storage::disk('public');
        $media = $this->media();
        $media->forceFill(['variants' => [['width' => 480, 'path' => 'media/chair1234-480.webp', 'bytes' => 1]]])->save();
        // Of the image: a recorded copy, one that is not recorded, and an icon. Not of it: a name that only starts the same.
        $own = ['media/chair1234-480.webp', 'media/chair1234-share.jpg', 'media/chair1234-icon-48.png'];
        $orphans = ['media/chair12345.png', 'media/gone-480.webp', 'media/gone.png', 'media/shown-480.webp', 'media/shown.png'];
        Page::factory()->create(['title' => 'Team', 'path' => '/team', 'share_image' => '/storage/media/shown.png']);

        foreach ([...$own, ...$orphans, 'media/.gitignore', 'media/new.png', 'other.png'] as $path) {
            $disk->put($path, 'x');
            touch($disk->path($path), now()->subHours($path === 'media/new.png' ? 0 : 2)->getTimestamp());
        }

        touch($disk->path($media->path), now()->subHours(2)->getTimestamp());
        $before = $disk->allFiles();
        $row = fn (string $path, bool $deleted): array => ['path' => $path, 'bytes' => 1, 'used_by' => str_contains($path, 'shown') ? ['page "Team" (/team)'] : [], 'deleted' => $deleted && ! str_contains($path, 'shown')];

        $this->assertSame([0, ['ok' => true, 'files' => array_map(fn (string $path): array => $row($path, false), $orphans)]], $this->orphans());
        $this->artisan('narvi:media:orphans')->expectsOutputToContain('media/shown.png, 1 KB, used by the page "Team" (/team)')->expectsOutputToContain('Run it again with --delete')->assertSuccessful();
        config(['filesystems.disks.public.root' => $disk->path('')]);
        $this->artisan('narvi:doctor')->expectsOutputToContain('5 files of storage/app/public/media belong to no image');
        $this->assertSame($before, $disk->allFiles());

        $this->assertSame([0, ['ok' => true, 'files' => array_map(fn (string $path): array => $row($path, true), $orphans)]], $this->orphans(['--delete' => true]));
        $this->assertEqualsCanonicalizing([$media->path, ...$own, 'media/shown-480.webp', 'media/shown.png', 'media/.gitignore', 'media/new.png', 'other.png'], $disk->allFiles());
        $this->assertModelExists($media);
    }

    public function test_a_file_that_cannot_be_deleted_is_named_and_fails_the_command(): void
    {
        $disk = Storage::disk('public');

        foreach (['media/gone.png', 'media/stuck.png'] as $path) {
            $disk->put($path, 'x');
            touch($disk->path($path), now()->subHours(2)->getTimestamp());
        }

        $readOnly = Mockery::mock($disk)->makePartial();
        $readOnly->shouldReceive('delete')->with('media/stuck.png')->andReturn(false);
        $readOnly->shouldReceive('delete')->with('media/gone.png')->andReturnUsing($disk->delete(...));
        Storage::set('public', $readOnly);

        $row = fn (string $path, bool $deleted): array => ['path' => $path, 'bytes' => 1, 'used_by' => [], 'deleted' => $deleted];
        $this->assertSame([1, ['ok' => false, 'files' => [$row('media/gone.png', true), $row('media/stuck.png', false)]]], $this->orphans(['--delete' => true]));
        $this->artisan('narvi:media:orphans', ['--delete' => true])->expectsOutputToContain('failed media/stuck.png, 1 KB')->expectsOutputToContain('Deleted: 0.')->assertFailed();
        $this->assertSame(['media/stuck.png'], $disk->allFiles());
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{int, mixed} the exit code and the report
     */
    private function orphans(array $options = []): array
    {
        return [Artisan::call('narvi:media:orphans', ['--json' => true, ...$options]), json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)];
    }

    public function test_an_upload_that_does_not_fit_on_the_disk_leaves_no_file(): void
    {
        $this->actingAs(User::factory()->create());
        $disk = Storage::disk('public');
        $full = Mockery::mock($disk)->makePartial();
        $full->shouldReceive('putFileAs')->once()->andReturnUsing(function (string $directory, mixed $file, string $name) use ($disk): false {
            $disk->put(ltrim("$directory/$name", '/'), 'the part that fitted');

            return false;
        });
        Storage::set('public', $full);

        $this->upload(self::image('png'))->assertSessionHasErrors('file');

        $this->assertSame([], $disk->allFiles());
        $this->assertDatabaseEmpty('media');
    }

    public function test_an_upload_that_cannot_be_recorded_leaves_no_file(): void
    {
        $this->actingAs(User::factory()->create());
        Media::creating(fn () => throw new RuntimeException('No database.'));

        $this->upload(self::image('png'))->assertServerError();

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_images_outlive_the_user_who_uploaded_them(): void
    {
        $this->actingAs($user = User::factory()->create());
        $this->upload(self::image('png'));

        $user->delete();

        $this->assertNull(Media::sole()->uploaded_by);
    }

    private function assertNoRouteAnswers(Media $media, string $redirect): void
    {
        $this->get(route('admin.media.index'))->assertRedirect($redirect);
        $this->get(route('admin.media.library'))->assertRedirect($redirect);
        $this->get(route('admin.media.uses', $media))->assertRedirect($redirect);
        $this->upload(self::image('png'))->assertRedirect($redirect);
        $this->put(route('admin.media.update', $media), ['alt' => 'Changed'])->assertRedirect($redirect);
        $this->delete(route('admin.media.destroy', $media))->assertRedirect($redirect);
        $this->delete(route('admin.media.destroy-many'), ['ids' => [$media->id]])->assertRedirect($redirect);

        $this->assertSame('A chair', Media::sole()->alt);
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    /**
     * A real upload: the fake files of the framework take their MIME type from their name.
     */
    private function upload(string $content, string $name = 'photo.png', string $mimeType = 'image/png'): TestResponse
    {
        $path = storage_path('upload');
        File::put($path, $content);

        return $this->post(route('admin.media.store'), ['file' => new UploadedFile($path, $name, $mimeType, test: true)]);
    }

    private static function image(string $extension): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2)."/fixtures/images/small.$extension");
    }

    private function another(string $name): Media
    {
        Storage::disk('public')->put("media/$name", self::image('png'));

        return Media::query()->create(['path' => "media/$name", 'name' => $name, 'mime_type' => 'image/png', 'size' => 89, 'width' => 3, 'height' => 2, 'alt' => 'Another']);
    }

    private function media(): Media
    {
        Storage::disk('public')->put('media/chair1234.png', self::image('png'));

        return Media::query()->create([
            'path' => 'media/chair1234.png', 'name' => 'chair.png', 'mime_type' => 'image/png',
            'size' => 89, 'width' => 3, 'height' => 2, 'alt' => 'A chair',
        ]);
    }
}
