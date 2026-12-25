<?php

namespace Tests\Feature\Modules;

use App\Models\Page;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Narvi\Core\Modules\Modules;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * The shop and the bookings take money with the same services, and each works while the other is off.
 */
class OneOfTwoModulesTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['shop', 'booking'])]
    #[TestWith(['booking', 'shop'])]
    public function test_one_is_on_while_the_other_is_off(string $on, string $off): void
    {
        $this->loadModule($on);
        $modules = app(Modules::class);
        $this->assertContains($off, $modules->off);
        $this->assertSame(['paypal', 'stripe'], collect($modules->integrations['shop'])->keys()->intersect(['stripe', 'paypal'])->sort()->values()->all());
        $this->assertTrue(Route::has('shop.messages'));
        $this->assertNotEmpty($modules->tools[$on]);
        $this->assertArrayNotHasKey($off, $modules->tools);
        $this->assertSame([], array_filter($modules->sourceNames(), fn (string $name): bool => str_starts_with($name, "$off/")));
        $this->assertNull($modules->composites()[$off]);

        $tasks = array_filter(array_map(fn ($event): string => (string) $event->description, app(Schedule::class)->events()));
        $this->assertContains("$on-payments", $tasks);
        $this->assertSame([], array_filter($tasks, fn (string $task): bool => str_starts_with($task, "$off-")));
    }

    public function test_a_page_stays_when_the_module_of_a_block_is_off(): void
    {
        $this->assertContains('booking', app(Modules::class)->off);
        $block = fn (string $id, string $type, array $props, array $children = []): array => ['id' => $id, 'type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => $children];
        Page::factory()->create(['path' => '/stay', 'published_at' => now()->subDay(), 'blocks' => [
            $block('one', 'core/section', [], [$block('title', 'core/heading', ['text' => 'Stay with us', 'level' => 1])]),
            $block('two', 'core/section', [], [$block('rooms', 'booking/list', [])]),
        ]]);

        $this->withoutVite()->get('/stay')->assertOk()->assertSee('Stay with us');
        $this->assertStringContainsString('# Stay with us', (string) $this->get('/stay.md')->assertOk()->getContent());
        $this->get('/book')->assertNotFound();
    }
}
