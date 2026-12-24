<?php

namespace Tests\Feature\Admin;

use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ListsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_list_shows_fifty_rows_and_links_to_the_others(): void
    {
        $this->actingAs(User::factory()->create());
        $this->pages(120);

        $this->get('/admin/pages?search=page&page=2')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('pages.data', 50)
            ->where('pages.data.0.path', '/page-051')
            ->where('pages.total', 120)
            ->where('pages.from', 51)
            ->where('pages.to', 100)
            ->where('pages.search', 'page')
            // Without the host, and with the search.
            ->where('pages.links.0.url', '/admin/pages?search=page&page=1')
            ->where('pages.links.4.url', '/admin/pages?search=page&page=3'));
    }

    public function test_an_address_that_makes_no_sense_gives_the_nearest_page(): void
    {
        $this->actingAs(User::factory()->create());
        $this->pages(60);

        foreach (['page=0' => 1, 'page=-3' => 1, 'page=x' => 1, 'page[]=2' => 1, 'per_page=1000' => 1, 'page=3' => 51, 'page=99999999999999999999' => 51, 'search[]=a' => 1, 'search=%00' => 1, 'search=%20' => 1] as $query => $from) {
            $this->get("/admin/pages?$query")->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('pages.from', $from)
                ->where('pages.total', 60)
                ->has('pages.data', $from === 1 ? 50 : 10));
        }

        $this->get('/admin/pages?search='.urlencode("\xC3\x28").str_repeat('a', 5000))->assertOk()->assertInertia(fn (Assert $page) => $page->where('pages.total', 0));
    }

    public function test_deleting_and_publishing_keep_the_place_in_the_list(): void
    {
        $this->actingAs(User::factory()->create());
        $this->pages(2);
        [$first, $second] = Page::query()->orderBy('path')->get()->all();
        $list = url('/admin/pages?search=page&page=1');

        $this->from($list)->put(route('admin.pages.publish', $first), ['revision' => 1])->assertRedirect($list);
        $this->from($list)->delete(route('admin.pages.destroy', $second), ['revision' => 1])->assertRedirect($list);
    }

    public function test_the_media_page_and_the_picker_search_and_paginate(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (range(1, 60) as $number) {
            Media::query()->create(['path' => "media/$number.png", 'name' => "photo-$number.png", 'mime_type' => 'image/png', 'size' => 1, 'width' => 1, 'height' => 1, 'alt' => $number === 7 ? 'An oak chair' : null]);
        }

        $this->get('/admin/media?page=2')->assertInertia(fn (Assert $page) => $page->has('media.data', 10)->where('media.data.9.name', 'photo-1.png'));

        $this->get('/admin/media/library')->assertJsonCount(50, 'media.data')->assertJsonPath('media.links.2.url', '/admin/media/library?page=2');
        $this->get('/admin/media/library?search=CHAIR')->assertJsonPath('media.total', 1)->assertJsonPath('media.data.0.name', 'photo-7.png');
    }

    public function test_accounts_and_tokens_are_two_lists_of_the_same_screen(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Ada', 'email' => 'ada@example.com']);
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
        // The same moment for all: the order must still be stable.
        $this->freezeTime();
        $users = User::factory()->count(60)->create(['name' => 'Bob']);
        $pending = User::factory()->unapproved()->create(['name' => 'Zoe']);

        foreach (range(1, 55) as $number) {
            $users[0]->createToken("Agent $number");
        }

        $token = $admin->createToken('Laptop')->accessToken;

        $this->get('/settings/users?tokens_page=2')->assertInertia(fn (Assert $page) => $page
            ->where('users.data.0.id', $pending->id)
            ->where('users.total', 62)
            ->where('users.from', 1)
            ->has('tokens.data', 6)
            ->where('users.links.2.url', '/settings/users?tokens_page=2&page=2'));

        $seen = [];

        foreach ([1, 2] as $number) {
            $this->get("/settings/users?page=$number")->assertInertia(function (Assert $page) use (&$seen): void {
                array_push($seen, ...array_column($page->toArray()['props']['users']['data'], 'id'));
            });
        }

        $this->assertCount(62, array_unique($seen));

        $this->get('/settings/users?search=ADA@EXAMPLE.COM&tokens_search=ada@example.com')->assertInertia(fn (Assert $page) => $page
            ->where('users.total', 1)
            ->where('tokens.total', 1)
            ->where('tokens.data.0.id', $token->id)
            ->where('tokens.data.0.owner', 'Ada (ada@example.com)'));
    }

    public function test_the_tokens_of_a_user_come_in_pages(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        foreach (range(1, 51) as $number) {
            $user->createToken("Agent $number");
        }

        User::factory()->create()->createToken('Theirs');

        $this->get('/settings/tokens?page=2')->assertInertia(fn (Assert $page) => $page
            ->where('tokens.total', 51)
            ->has('tokens.data', 1)
            ->where('tokens.data.0.name', 'Agent 1'));
    }

    public function test_the_queries_of_the_panel_do_not_grow_with_the_site(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
        $count = function (string $address): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($address)->assertOk();

            return count(DB::getQueryLog());
        };
        $addresses = ['/admin', '/admin/pages', '/admin/media', '/settings/users'];
        // An empty list needs one query less, and the first request of all fills the cache of the blocks.
        $this->pages(1);
        $admin->createToken('Agent');
        $count('/admin');
        $before = array_map($count, $addresses);

        DB::table('pages')->delete();
        $this->pages(60);
        User::factory()->count(10)->create()->each(fn (User $user) => $user->createToken('Agent'));

        $this->assertSame($before, array_map($count, $addresses));
        // Three of them count what waits, for the menu: pages, accounts and messages.
        $this->assertLessThanOrEqual(12, $before[0]);
    }

    private function pages(int $count): void
    {
        DB::table('pages')->insert(array_map(fn (int $number): array => [
            'path' => sprintf('/page-%03d', $number), 'title' => "Title $number", 'blocks' => '[]',
        ], range(1, $count)));
    }
}
