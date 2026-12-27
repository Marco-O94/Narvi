<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Setting;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Pages\PageValidator;
use Tests\InstallsBlocks;
use Tests\TestCase;

class StarterTest extends TestCase
{
    use InstallsBlocks, RefreshDatabase;

    public function test_it_creates_a_header_a_footer_and_three_drafts_that_can_be_published(): void
    {
        $this->assertSame([
            'ok' => true, 'dry_run' => false, 'created' => ['header', 'footer', '/', '/about', '/contact'], 'kept' => [], 'violations' => [],
        ], $this->starter());

        $pages = Page::query()->orderBy('path')->get();
        $this->assertSame(['/' => 'Home', '/about' => 'About us', '/contact' => 'Contact us'], $pages->pluck('title', 'path')->all());

        foreach ($pages as $page) {
            $this->assertNull($page->published_at);
            $this->assertSame([], $page->publicationViolations(app(PageValidator::class)));
        }

        $this->assertStringContainsString('"core/nav"', (string) json_encode(Site::current()->header, JSON_UNESCAPED_SLASHES));
        $this->assertCount(1, Site::current()->footer);
    }

    public function test_without_the_contact_module_the_contact_page_has_no_form(): void
    {
        // The block may still be in blocks/ after the module is removed: its form would fail.
        $this->app->instance(Modules::class, new Modules);

        $this->assertTrue($this->starter()['ok']);

        $blocks = (string) json_encode(Page::query()->where('path', '/contact')->sole()->blocks, JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('"core/faq"', $blocks);
        $this->assertStringNotContainsString('contact/form', $blocks);
        // Nor the card around it.
        $this->assertStringNotContainsString('core/card', $blocks);
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $result = $this->starter(['--dry-run' => true]);

        $this->assertTrue($result['dry_run']);
        $this->assertSame(['header', 'footer', '/', '/about', '/contact'], $result['created']);
        $this->assertDatabaseEmpty('pages');
        $this->assertSame(0, Setting::query()->where('key', 'like', 'site.%')->count());
    }

    public function test_a_site_with_pages_is_refused_and_with_force_keeps_what_it_has(): void
    {
        $about = Page::factory()->create(['path' => '/about', 'title' => 'Mine']);
        $header = [(object) ['id' => 'a', 'type' => 'core/divider', 'version' => 1, 'props' => (object) [], 'children' => []]];
        Site::current()->save(['header' => $header]);

        $this->assertStringContainsString('--force', $this->starter(exitCode: 1)['error']);
        $this->assertSame(1, Page::query()->count());
        $this->assertSame([], Site::current()->footer);

        $result = $this->starter(['--force' => true]);

        $this->assertSame([['footer', '/', '/contact'], ['header', '/about']], [$result['created'], $result['kept']]);
        $this->assertEquals($about->fresh()?->toArray(), Page::query()->where('title', 'Mine')->sole()->toArray());
        $this->assertSame(3, Page::query()->count());
        $this->assertEquals($header, Site::current()->header);
    }

    public function test_nothing_is_created_when_a_part_is_not_valid(): void
    {
        $blocks = app(BlockRegistry::class)->blocks;
        unset($blocks['core/faq']);
        $this->app->instance(BlockRegistry::class, new BlockRegistry($blocks));

        $result = $this->starter(exitCode: 1);

        $this->assertSame([], $result['created']);
        $this->assertSame(['page /contact', 'reference'], [$result['violations'][0]['file'], $result['violations'][0]['rule']]);
        $this->assertDatabaseEmpty('pages');
        $this->assertSame([], Site::current()->header);

        $this->artisan('narvi:starter')->expectsOutputToContain('core/faq')->assertExitCode(1);
    }

    public function test_without_a_database_the_error_says_what_to_run_and_holds_no_sql(): void
    {
        // Reading the blocks asks the database too, for the answer on this one.
        $this->assertSame([], app(Installer::class)->install(['site/growth-ring' => self::markup()]));
        $default = config('database.default');

        try {
            config(['database.connections.unreachable' => [...config("database.connections.$default"), 'port' => 1], 'database.default' => 'unreachable']);
            $error = $this->starter(exitCode: 1)['error'];
        } finally {
            config(['database.default' => $default]);
        }

        $this->assertStringContainsString('narvi:doctor', $error);
        $this->assertStringNotContainsString('select', $error);
    }

    /**
     * @param  array<string, bool>  $options
     * @return array<string, mixed>
     */
    private function starter(array $options = [], int $exitCode = 0): array
    {
        $this->assertSame($exitCode, Artisan::call('narvi:starter', [...$options, '--json' => true]));

        return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    }
}
