<?php

namespace Narvi\Seo\Tests;

use App\Models\Page;
use App\Models\Revision;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Seo\Review;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadModule('seo');
    }

    public function test_still_right_moves_only_the_date(): void
    {
        $this->travelTo('2027-03-01 10:00:00');
        $page = Page::factory()->create(['path' => '/prices']);
        $row = $page->fresh()->getAttributes();
        $shown = fn (): array => array_map($this->get('/prices')->viewData(...), ['structuredData', 'title', 'description']);
        $before = $shown();
        $summary = fn (): array => array_find($this->get('/admin')->viewData('page')['props']['moduleSummaries'], fn (array $summary): bool => $summary['title'] === 'Pages to check');
        $this->actingAs(User::factory()->create());
        $this->from('/admin/seo/reviews')->put("/admin/seo/reviews/$page->id", ['check_by' => '2027-03-05'])->assertSessionHasNoErrors()->assertRedirect('/admin/seo/reviews');

        $this->assertSame(0, $summary()['total']);
        $this->travelTo('2027-03-05 10:00:00');
        $this->assertSame(['title' => 'Pages to check', 'icon' => 'text-search', 'href' => '/admin/seo/reviews', 'total' => 1, 'detail' => 'whose review day has come'], $summary());
        $this->get('/admin/seo/reviews')->assertInertia(fn (Assert $inertia) => $inertia
            ->component('modules/seo/reviews')
            ->where('pages.data.0.due', true)
            ->where('pages.data.0.checkBy', '2027-03-05')
            ->where('suggestion', '2027-09-05'));

        $this->put("/admin/seo/reviews/$page->id", ['check_by' => '2027-09-05'])->assertSessionHasNoErrors();

        $this->assertSame(0, Review::due()->count());
        $this->assertSame($row, $page->fresh()->getAttributes());
        $this->assertSame(0, Revision::query()->count());
        $this->app['auth']->forgetGuards();
        $this->assertSame($before, $shown());
    }

    public function test_a_date_is_set_and_taken_away_and_goes_with_its_page(): void
    {
        [$first, $second, $draft] = [Page::factory()->create(['path' => '/a']), Page::factory()->create(['path' => '/b']), Page::factory()->draft()->create(['path' => '/c'])];
        $this->put("/admin/seo/reviews/$first->id", ['check_by' => null])->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create());

        foreach (['yesterday', now()->toDateString(), '2027-02-30', ['x']] as $date) {
            $this->put("/admin/seo/reviews/$first->id", ['check_by' => $date])->assertSessionHasErrors('check_by');
        }

        $this->put("/admin/seo/reviews/$second->id", ['check_by' => now()->addDays(3)->toDateString()])->assertSessionHasNoErrors();
        $this->put("/admin/seo/reviews/$draft->id", ['check_by' => now()->addDays(4)->toDateString()])->assertSessionHasNoErrors();
        $shown = fn (string $view, array $paths, array $counts) => $this->get("/admin/seo/reviews?view=$view")->assertInertia(fn (Assert $page) => $page
            ->where('pages.data', fn ($pages): bool => $pages->pluck('path')->all() === $paths)
            ->where('counts', array_combine(['due', 'later', 'none'], $counts)));
        $shown('later', ['/b', '/c'], [0, 2, 1]);
        $shown('none', ['/a'], [0, 2, 1]);
        $shown('anything', [], [0, 2, 1]);

        // A draft and a page in the trash wait for nobody.
        $this->travel(5)->days();
        $this->assertSame(1, Review::due()->count());
        $shown('due', ['/b'], [1, 1, 1]);
        $shown('later', ['/c'], [1, 1, 1]);
        $second->delete();
        $this->assertSame(0, Review::due()->count());

        $second->forceDelete();
        $this->put("/admin/seo/reviews/$draft->id", ['check_by' => null])->assertSessionHasNoErrors();
        $this->assertDatabaseEmpty('seo_reviews');
        $this->put('/admin/seo/reviews/99999999999999999999', ['check_by' => null])->assertNotFound();
    }
}
