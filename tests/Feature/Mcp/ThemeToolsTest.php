<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\GetSite;
use App\Mcp\Tools\GetTheme;
use App\Mcp\Tools\RestoreSiteRevision;
use App\Mcp\Tools\SaveSite;
use App\Mcp\Tools\SaveTheme;
use App\MediaUpload;
use App\MediaUses;
use App\Models\Media;
use App\Models\Page;
use App\Models\Revision;
use App\Models\Setting;
use App\Site;
use App\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Tests\TestCase;

class ThemeToolsTest extends TestCase
{
    use RefreshDatabase;

    private const array BLUE = ['light' => '#1d4ed8', 'dark' => '#93c5fd'];

    protected function setUp(): void
    {
        parent::setUp();

        // No server of Vite, also when one runs on this machine.
        Vite::useHotFile(base_path('none'));
    }

    public function test_only_the_choices_sent_change(): void
    {
        NarviServer::tool(GetTheme::class)->assertOk()->assertStructuredContentPaths([
            'theme' => self::theme(),
            'options.radius.none' => 'Square corners',
            'revision' => 0,
        ]);

        NarviServer::tool(SaveTheme::class, ['revision' => 0, 'primary' => self::BLUE, 'radius' => 'lg'])
            ->assertOk()
            ->assertStructuredContentPaths(['ok' => true, 'dry_run' => false, 'action' => 'update', 'changed' => ['primary', 'radius'], 'theme' => self::theme(['primary' => self::BLUE, 'radius' => 'lg']), 'revision' => 1, 'warnings.0.path' => '/primary/light', 'warnings.0.rule' => 'visibility']);

        NarviServer::tool(SaveTheme::class, ['revision' => 1, 'font_heading' => 'fraunces'])->assertOk();
        $this->assertEquals(self::theme(['primary' => self::BLUE, 'radius' => 'lg', 'font_heading' => 'fraunces']), json_decode((string) json_encode(Site::current()->theme), true));
        NarviServer::tool(GetSite::class)->assertStructuredContentPath('theme.radius', 'lg');
    }

    public function test_the_page_can_have_the_paper_of_a_design(): void
    {
        Storage::fake('public');
        $tile = function (int $red, int $green, int $blue): string {
            $image = imagecreatetruecolor(48, 48);
            imagefill($image, 0, 0, (int) imagecolorallocate($image, $red, $green, $blue));
            ob_start();
            imagewebp($image);

            return app(MediaUpload::class)->store(UploadedFile::fake()->createWithContent('paper.webp', (string) ob_get_clean()), null)->src();
        };
        $paper = $tile(252, 241, 226);
        $grey = $tile(120, 120, 120);
        $save = fn (?string $light, ?string $dark) => NarviServer::tool(SaveTheme::class, ['revision' => 0, 'texture_image' => ['light' => $light, 'dark' => $dark]]);

        $save($grey, $paper)->assertHasErrors()->assertStructuredContentPaths(['violations.0.path' => '/texture_image/light', 'violations.0.rule' => 'contrast', 'violations.1.path' => '/texture_image/dark']);
        $save('/storage/media/none.webp', null)->assertHasErrors()->assertStructuredContentPath('violations.0.rule', 'reference');
        $save('https://example.com/paper.webp', null)->assertHasErrors()->assertStructuredContentPath('violations.0.rule', 'pattern');
        $save($paper, null)->assertOk();

        $this->assertStringContainsString("--texture:url(\"$paper\");", Theme::css(Site::current()->theme));

        // A browser reads the address from the style that uses it, which is on another server while Vite serves the build.
        Vite::useHotFile(__FILE__);
        $this->assertStringContainsString('--texture:url("'.url($paper).'");', Theme::css(Site::current()->theme));
        $this->assertSame([Media::findBySrc($grey)?->id], app(MediaUses::class)->unused());
    }

    public function test_an_image_that_cannot_be_read_is_refused_with_the_reason(): void
    {
        Storage::fake('public');
        // The header of a WebP that moves, which GD does not read.
        $animation = 'RIFF'.pack('V', 22).'WEBPVP8X'.pack('V', 10)."\x02\0\0\0\x2F\0\0\x2F\0\0";
        Storage::disk('public')->put('media/moves.webp', $animation);

        foreach (['media/moves.webp', 'media/gone.webp'] as $path) {
            Media::query()->create(['path' => $path, 'name' => 'paper', 'mime_type' => 'image/webp', 'size' => 30, 'width' => 48, 'height' => 48]);

            NarviServer::tool(SaveTheme::class, ['revision' => 0, 'texture_image' => ['light' => "/storage/$path", 'dark' => null]])
                ->assertHasErrors()->assertStructuredContentPaths(['violations.0.path' => '/texture_image/light', 'violations.0.rule' => 'image', 'violations.0.found' => "/storage/$path"]);
        }
    }

    public function test_the_image_behind_the_pages_is_its_largest_copy_in_the_size_of_the_original(): void
    {
        $theme = fn (string $path): stdClass => (object) [...(array) Theme::defaults(), 'texture_image' => (object) ['light' => "/storage/$path", 'dark' => null]];

        foreach (['paper' => 1024, 'large' => 4000] as $name => $width) {
            $media = Media::query()->create(['path' => "media/$name.png", 'name' => $name, 'mime_type' => 'image/png', 'size' => 120000, 'width' => $width, 'height' => $width]);
            $media->forceFill(['variants' => array_map(fn (int $width): array => ['width' => $width, 'path' => "media/$name-$width.webp", 'bytes' => $width], [480, min($width, 2560)])])->save();
        }

        $this->assertStringContainsString('--texture:url("/storage/media/paper-1024.webp");', Theme::css($theme('media/paper.png')));
        $this->assertStringContainsString('--texture:image-set(url("/storage/media/large-2560.webp") 0.6400x);', Theme::css($theme('media/large.png')));
    }

    public function test_it_names_the_pages_with_colours_of_their_own_that_no_longer_go_with_it(): void
    {
        $night = (object) ['background' => (object) ['light' => '#101010', 'dark' => null]];
        Page::factory()->create(['path' => '/night', 'layout' => 'blank', 'theme' => $night]);
        Page::factory()->create(['path' => '/deep', 'layout' => 'blank', 'theme' => (object) [...(array) $night, 'text' => (object) ['light' => '#ffffff', 'dark' => null]]]);
        // The site may also not serve its fonts here, which is another warning.
        NarviServer::tool(SaveTheme::class, ['revision' => 0, 'text' => ['light' => '#111111', 'dark' => null]])->assertOk()
            ->assertStructuredContentPath('warnings', fn (mixed $warnings): bool => collect((array) $warnings)->where('rule', 'page')->pluck('found')->all() === ['/night']);
    }

    public function test_a_dry_run_shows_the_theme_and_writes_nothing(): void
    {
        NarviServer::tool(SaveTheme::class, ['revision' => 0, 'density' => 'compact', 'dry_run' => true])
            ->assertOk()
            ->assertStructuredContentPaths(['dry_run' => true, 'theme.density' => 'compact', 'revision' => 0]);

        $this->assertDatabaseEmpty('settings');
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    #[DataProvider('refusedArguments')]
    public function test_a_theme_that_is_not_valid_writes_nothing(array $arguments, string $file, string $path, string $rule): void
    {
        NarviServer::tool(SaveTheme::class, ['revision' => 0, ...$arguments])
            ->assertHasErrors()
            ->assertStructuredContentPaths(['ok' => false, 'violations.0.file' => $file, 'violations.0.path' => $path, 'violations.0.rule' => $rule]);

        $this->assertDatabaseEmpty('settings');
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string, string}>
     */
    public static function refusedArguments(): array
    {
        return [
            'nothing to change' => [['dry_run' => false], 'arguments', '', 'argument'],
            'no revision' => [['radius' => 'lg', 'revision' => null], 'arguments', '/revision', 'argument'],
            'unknown' => [['radius' => 'lg', 'css' => 'a{}'], 'arguments', '/css', 'argument'],
            'one mode of a colour' => [['primary' => ['light' => '#1d4ed8']], 'theme', '/primary', 'required'],
            'markup' => [['primary' => ['light' => '#fff}</style>', 'dark' => '#1d4ed8']], 'theme', '/primary/light', 'maxLength'],
            'another font' => [['font_body' => 'Comic Sans'], 'theme', '/font_body', 'enum'],
            'nothing for a choice' => [['radius' => null], 'theme', '/radius', 'enum'],
            'hard to read' => [['band' => ['light' => '#dc2626', 'dark' => '#1a2a47']], 'theme', '/band/light', 'contrast'],
        ];
    }

    public function test_a_refused_choice_says_the_values_that_are_accepted(): void
    {
        foreach (['font_heading' => 'font', 'neutral' => 'neutral', 'radius' => 'radius', 'density' => 'density'] as $choice => $options) {
            NarviServer::tool(SaveTheme::class, ['revision' => 0, $choice => 'Comic Sans'])
                ->assertHasErrors()
                ->assertStructuredContentPaths(['violations.0.message' => 'The value must be one of "'.implode('", "', array_keys(Theme::options()[$options])).'".']);
        }
    }

    public function test_a_theme_based_on_an_old_state_of_the_site_is_refused(): void
    {
        Site::current()->save(['name' => 'Oak']);

        NarviServer::tool(SaveTheme::class, ['revision' => 0, 'radius' => 'lg'])
            ->assertHasErrors()
            ->assertStructuredContentPaths([
                'violations.0.file' => 'site',
                'violations.0.rule' => 'conflict',
                'violations.0.message' => fn (string $message): bool => str_contains($message, 'get_theme'),
            ]);
        NarviServer::tool(SaveSite::class, ['revision' => 1, 'theme' => self::theme()])->assertHasErrors();

        $this->assertEquals(Theme::defaults(), Site::current()->theme);
    }

    public function test_the_theme_goes_to_the_history_and_comes_back(): void
    {
        NarviServer::tool(SaveTheme::class, ['revision' => 0, 'radius' => 'lg'])->assertOk();
        NarviServer::tool(SaveTheme::class, ['revision' => 1, 'radius' => 'none'])->assertOk();
        $this->assertSame('theme changed', Revision::entries(null)->value('summary'));

        NarviServer::tool(RestoreSiteRevision::class, ['restore' => 1, 'revision' => 2])->assertOk();
        $this->assertSame('lg', Site::current()->theme->radius);
    }

    public function test_an_old_theme_that_comes_back_names_the_pages_that_do_not_go_with_it(): void
    {
        NarviServer::tool(SaveTheme::class, ['revision' => 0, 'text' => ['light' => '#111111', 'dark' => null]])->assertOk();
        NarviServer::tool(SaveTheme::class, ['revision' => 1, 'text' => ['light' => null, 'dark' => null]])->assertOk();
        Page::factory()->create(['path' => '/night', 'layout' => 'blank', 'theme' => (object) ['background' => (object) ['light' => '#101010', 'dark' => null]]]);

        foreach ([true, false] as $dryRun) {
            NarviServer::tool(RestoreSiteRevision::class, ['restore' => 1, 'revision' => 2, 'dry_run' => $dryRun])->assertOk()
                ->assertStructuredContentPaths(['warnings.0.rule' => 'page', 'warnings.0.found' => '/night', 'revision' => $dryRun ? 2 : 3]);
        }

        // Not with a state whose theme is that of today.
        NarviServer::tool(SaveSite::class, ['revision' => 3, 'name' => 'Oak'])->assertOk();
        NarviServer::tool(RestoreSiteRevision::class, ['restore' => 3, 'revision' => 4])->assertOk()->assertStructuredContentPath('warnings', []);
    }

    public function test_a_state_from_before_the_themes_comes_back_with_the_default_one(): void
    {
        Site::current()->save(['name' => 'Oak']);
        $state = Revision::query()->sole();
        $state->update(['content' => array_diff_key((array) $state->content, ['theme' => null])]);
        NarviServer::tool(SaveTheme::class, ['revision' => 1, 'radius' => 'lg'])->assertOk();

        NarviServer::tool(RestoreSiteRevision::class, ['restore' => 0, 'revision' => 2])->assertOk();

        $this->assertEquals(Theme::defaults(), Site::current()->theme);
    }

    public function test_a_theme_from_before_the_textures_stays_as_it_was(): void
    {
        Setting::write('site.theme', (object) array_diff_key(self::theme(['radius' => 'lg']), ['texture' => null]));
        $theme = Site::current()->theme;
        $this->assertSame(['lg', 'none'], [$theme->radius, $theme->texture]);

        NarviServer::tool(SaveTheme::class, ['revision' => 0, 'texture' => 'paper'])->assertOk();
        $state = Revision::query()->sole();
        $state->update(['content' => [...(array) $state->content, 'theme' => array_diff_key((array) $state->content->theme, ['texture' => null])]]);

        NarviServer::tool(RestoreSiteRevision::class, ['restore' => 0, 'revision' => 1])->assertOk();
        $this->assertEquals($theme, Site::current()->theme);
    }

    public function test_a_theme_without_a_texture_is_stored_as_the_version_before_the_textures_reads_it(): void
    {
        NarviServer::tool(SaveTheme::class, ['revision' => 0, 'radius' => 'lg'])->assertOk()->assertStructuredContentPath('theme.texture', 'none');
        NarviServer::tool(SaveTheme::class, ['revision' => 1, 'texture' => 'paper'])->assertOk();

        $this->assertSame('paper', Setting::query()->findOrFail('site.theme')->value->texture);
        NarviServer::tool(SaveTheme::class, ['revision' => 2, 'texture' => 'none'])->assertOk();

        $this->assertObjectNotHasProperty('texture', Setting::query()->findOrFail('site.theme')->value);
        $this->assertSame([false, false, true], Revision::query()->orderBy('revision')->get()->map(fn (Revision $state): bool => isset($state->content->theme->texture))->all());
        $this->assertSame(['lg', 'none'], [Site::current()->theme->radius, Site::current()->theme->texture]);
    }

    public function test_a_stored_theme_that_is_no_longer_valid_is_logged_and_the_default_takes_its_place(): void
    {
        $log = Log::spy();
        Setting::write('site.theme', (object) self::theme(['primary' => ['light' => 'red;}</style>', 'dark' => '#1d4ed8']]));

        $this->assertEquals(Theme::defaults(), Site::current()->theme);
        $log->shouldHaveReceived('error')->once();
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private static function theme(array $changes = []): array
    {
        return [...json_decode((string) json_encode(Theme::defaults()), true), ...$changes];
    }
}
