<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\ListMedia;
use App\Mcp\Tools\ListPageRevisions;
use App\Mcp\Tools\ListPages;
use App\Mcp\Tools\ListSiteRevisions;
use App\Models\Media;
use App\Models\Page;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\Tool;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PagingTest extends TestCase
{
    use RefreshDatabase;

    public function test_next_page_leads_through_the_whole_list_once(): void
    {
        foreach (range(1, 5) as $number) {
            Page::factory()->create(['path' => "/page-$number"]);
        }

        foreach ([1 => [['/page-1', '/page-2'], 2], 2 => [['/page-3', '/page-4'], 3], 3 => [['/page-5'], null], 4 => [[], null]] as $number => [$paths, $next]) {
            NarviServer::tool(ListPages::class, ['page' => $number, 'per_page' => 2])
                ->assertOk()
                ->assertStructuredContentPaths(['total' => 5, 'page' => $number, 'next_page' => $next])
                ->assertStructuredContentPath('pages', fn ($pages): bool => array_column(collect($pages)->toArray(), 'path') === $paths);
        }
    }

    public function test_fifty_entries_are_given_unless_the_call_says_otherwise(): void
    {
        Page::factory()->count(51)->create();

        foreach ([[], ['page' => null, 'per_page' => null, 'search' => null]] as $arguments) {
            NarviServer::tool(ListPages::class, $arguments)->assertOk()
                ->assertStructuredContentCount(50, 'pages')
                ->assertStructuredContentPaths(['total' => 51, 'next_page' => 2]);
        }

        NarviServer::tool(ListPages::class, ['per_page' => 100])->assertOk()
            ->assertStructuredContentCount(51, 'pages')
            ->assertStructuredContentPath('next_page', null);
    }

    /**
     * @param  class-string<Tool>  $tool
     */
    #[DataProvider('lists')]
    public function test_a_page_out_of_bounds_is_refused(string $tool): void
    {
        $id = $tool === ListPageRevisions::class ? ['id' => Page::factory()->create()->id] : [];

        foreach ([['page' => 0], ['page' => 1_000_001], ['page' => PHP_INT_MAX], ['page' => '2'], ['page' => ''], ['per_page' => 0], ['per_page' => 101], ['per_page' => 1.5]] as $arguments) {
            NarviServer::tool($tool, [...$id, ...$arguments])->assertHasErrors()->assertStructuredContentPaths([
                'violations.0.path' => '/'.array_key_first($arguments),
                'violations.0.rule' => 'argument',
            ]);
        }

        NarviServer::tool($tool, [...$id, 'page' => 1_000_000, 'per_page' => 100])->assertOk()->assertStructuredContentPath('next_page', null);
    }

    /**
     * @return iterable<string, array{class-string<Tool>}>
     */
    public static function lists(): iterable
    {
        yield 'pages' => [ListPages::class];
        yield 'media' => [ListMedia::class];
        yield 'revisions of a page' => [ListPageRevisions::class];
        yield 'revisions of the site' => [ListSiteRevisions::class];
    }

    public function test_pages_and_images_are_searched(): void
    {
        Page::factory()->create(['path' => '/about', 'title' => 'Our Team']);
        Page::factory()->create(['path' => '/team/ada', 'title' => 'Ada']);
        Page::factory()->create(['path' => '/sale', 'title' => 'Save 50% now']);
        $file = ['mime_type' => 'image/jpeg', 'size' => 9, 'width' => 4, 'height' => 3];
        Media::query()->create(['path' => 'media/x1.jpg', 'name' => 'IMG_1.jpg', 'alt' => 'An oak Chair', ...$file]);
        Media::query()->create(['path' => 'media/x2.jpg', 'name' => 'chair.jpg', ...$file]);
        Media::query()->create(['path' => 'media/x3.jpg', 'name' => 'table.jpg', ...$file]);

        // Text, and not a pattern: % and _ are only themselves.
        foreach (['team' => 2, '50%' => 1, '5_%' => 0, '%' => 1, '\\' => 0] as $text => $total) {
            NarviServer::tool(ListPages::class, ['search' => (string) $text])->assertOk()->assertStructuredContentPath('total', $total);
        }

        foreach (['chair' => 2, 'img_1' => 1, 'x1' => 0] as $text => $total) {
            NarviServer::tool(ListMedia::class, ['search' => $text])->assertOk()->assertStructuredContentPath('total', $total);
        }

        foreach (["a\0b", str_repeat('a', 256), ' ', 5] as $text) {
            NarviServer::tool(ListPages::class, ['search' => $text])->assertHasErrors()->assertStructuredContentPath('violations.0.path', '/search');
        }
    }

    public function test_the_revisions_come_in_pages(): void
    {
        $page = Page::factory()->create();

        foreach (['One', 'Two', 'Three'] as $title) {
            $page->update(['title' => $title]);
            Site::current()->save(['name' => $title]);
        }

        foreach ([[ListPageRevisions::class, ['id' => $page->id], 1], [ListSiteRevisions::class, [], 0]] as [$tool, $arguments, $oldest]) {
            NarviServer::tool($tool, [...$arguments, 'per_page' => 2])->assertOk()
                ->assertStructuredContentCount(2, 'revisions')
                ->assertStructuredContentPaths(['total' => 3, 'next_page' => 2]);
            NarviServer::tool($tool, [...$arguments, 'per_page' => 2, 'page' => 2])->assertOk()
                ->assertStructuredContentCount(1, 'revisions')
                ->assertStructuredContentPaths(['revisions.0.revision' => $oldest, 'next_page' => null]);
        }
    }
}
