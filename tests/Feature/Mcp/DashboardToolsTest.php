<?php

namespace Tests\Feature\Mcp;

use App\Dashboard;
use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\GetDashboard;
use App\Mcp\Tools\GetSite;
use App\Mcp\Tools\SaveDashboard;
use App\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\ServiceProvider;
use Narvi\Core\Modules\Modules;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardToolsTest extends TestCase
{
    use RefreshDatabase;

    private const array SECTIONS = [['columns' => [['core/at-a-glance']]], ['columns' => [['core/recent-pages'], ['demo/orders']], 'wide' => true]];

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(Modules::class, $modules = new Modules);
        $modules->include(['closed' => ['provider' => ServiceProvider::class]]);
        $modules->dashboardList('demo', 'orders', 'Latest orders', 'The last five orders.', 'home', fn (): array => []);
    }

    public function test_an_agent_reads_the_layout_and_every_component_there_is(): void
    {
        NarviServer::tool(GetDashboard::class)->assertOk()->assertStructuredContentPaths([
            'sections' => Dashboard::DEFAULT,
            'default' => Dashboard::DEFAULT,
            'components.0.name' => 'core/needs-attention',
            'components.0.module' => null,
            'components.0.placed' => true,
            'components.5' => ['name' => 'demo/orders', 'title' => 'Latest orders', 'description' => 'The last five orders.', 'module' => 'demo', 'placed' => false],
            'revision' => 0,
        ]);
    }

    public function test_an_agent_changes_the_layout_also_where_only_a_person_publishes(): void
    {
        Site::current()->save(['person_publishes' => true]);

        NarviServer::tool(SaveDashboard::class, ['revision' => 1, 'sections' => self::SECTIONS, 'dry_run' => true])
            ->assertOk()->assertStructuredContentPaths(['dry_run' => true, 'sections' => self::SECTIONS, 'revision' => 1]);
        $this->assertNull(Site::current()->dashboard);

        NarviServer::tool(SaveDashboard::class, ['revision' => 1, 'sections' => self::SECTIONS])
            ->assertOk()->assertStructuredContentPaths(['ok' => true, 'action' => 'update', 'sections' => self::SECTIONS, 'revision' => 2]);
        NarviServer::tool(GetDashboard::class)->assertStructuredContentPaths(['sections' => self::SECTIONS, 'components.5.placed' => true, 'revision' => 2]);
        // Not a setting of the public site.
        NarviServer::tool(GetSite::class)->assertStructuredContentPath('dashboard', null);

        NarviServer::tool(SaveDashboard::class, ['revision' => 1, 'sections' => Dashboard::DEFAULT])
            ->assertHasErrors()->assertStructuredContentPath('violations.0.rule', 'conflict')->assertSee(['get_dashboard', 'revision 2']);
    }

    public function test_an_agent_that_changes_the_rest_keeps_the_list_of_a_module_that_is_off(): void
    {
        Dashboard::save(Site::current(), [['columns' => [['core/setup', 'closed/orders']]]]);

        NarviServer::tool(GetDashboard::class)->assertOk()->assertSee('Shows nothing while the module Closed is off')->assertStructuredContentPaths([
            'sections' => [['columns' => [['core/setup', 'closed/orders']]]],
            'components.6.name' => 'closed/orders',
            'components.6.placed' => true,
        ]);
        NarviServer::tool(SaveDashboard::class, ['revision' => 1, 'sections' => [['columns' => [['closed/orders'], ['core/setup']]]]])->assertOk();

        $this->assertSame([['closed/orders'], ['core/setup']], Site::current()->dashboard[0]->columns);
    }

    #[DataProvider('refusedLayouts')]
    public function test_a_layout_outside_the_closed_list_is_refused_with_the_reason(mixed $sections, string $path, string $rule, string $says): void
    {
        NarviServer::tool(SaveDashboard::class, ['revision' => 0, 'sections' => $sections])
            ->assertHasErrors([$says])
            ->assertStructuredContentCount(1, 'violations')
            ->assertStructuredContentPaths(['ok' => false, 'violations.0.file' => 'sections', 'violations.0.path' => $path, 'violations.0.rule' => $rule]);

        $this->assertDatabaseEmpty('settings');
    }

    /**
     * @return array<string, array{mixed, string, string, string}>
     */
    public static function refusedLayouts(): array
    {
        $one = fn (mixed ...$names): array => [['columns' => [$names]]];

        return [
            'no section' => [[], '', 'sections', '1 to 12 sections'],
            'text' => ['core/setup', '', 'sections', '1 to 12 sections'],
            'too many sections' => [array_fill(0, 13, ['columns' => [[]]]), '', 'sections', '1 to 12 sections'],
            'a section that is text' => [['core/setup'], '/0', 'columns', 'A section holds'],
            'no column' => [[['columns' => []]], '/0', 'columns', '1 to 3 columns'],
            'too many columns' => [[['columns' => [[], [], [], []]]], '/0', 'columns', '1 to 3 columns'],
            'a column that is text' => [[['columns' => ['']]], '/0', 'columns', 'each a list'],
            'markup in a section' => [[['columns' => [[]], 'html' => '<b>']], '/0', 'columns', 'Nothing else'],
            'one wide column' => [[['columns' => [[]], 'wide' => true]], '/0/wide', 'wide', 'only a section of two columns'],
            'an unknown component' => [$one('core/setup', 'core/clock'), '/0/columns/0/1', 'component', 'core/needs-attention, '],
            'an address' => [$one('https://example.com/widget.js'), '/0/columns/0/0', 'component', 'no component with this name'],
            'an empty name' => [$one(''), '/0/columns/0/0', 'component', 'no component with this name'],
            'no name' => [$one(null), '/0/columns/0/0', 'component', 'no component with this name'],
            'a module that is off' => [$one('closed/orders'), '/0/columns/0/0', 'component', 'which is off'],
            'the same twice' => [[...$one('core/setup'), ...$one('core/setup')], '/1/columns/0/0', 'twice', 'twice'],
        ];
    }
}
