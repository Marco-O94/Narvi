<?php

namespace Tests\fixtures\modules\demo\src;

use App\Events\AddressNotFound;
use App\Mcp\Tools\NarviTool;
use App\Models\Page;
use App\PublicPage;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Core\Modules\AccountPolicy;
use Narvi\Core\Modules\MeasurementAdapter;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Modules\Purpose;

/**
 * A module that starts off and adds one of everything.
 */
class DemoServiceProvider extends ServiceProvider
{
    public const array MANIFEST = [
        'provider' => self::class,
        'title' => 'Demo',
        'description' => 'Sell from the site.',
        'adds' => ['The products', 'Their pages'],
        'on' => false,
    ];

    public static int $missing = 0;

    public function boot(Modules $modules): void
    {
        Route::middleware('web')->get('/demo/{name}', fn (Request $request, string $name) => app(PublicPage::class)->show($request, new Page(['path' => "/demo/$name", 'title' => $name])))->name('demo.product');
        Artisan::command('demo:restock', fn () => 0);
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('demo:restock')->daily());
        Event::listen(function (AddressNotFound $event): void {
            self::$missing++;
        });

        $modules->blocks('demo', __DIR__.'/../composites');
        $modules->tool('demo', DemoProducts::class);
        $modules->navigation('demo', 'Products', 'admin.pages.index');
        $modules->summary('demo', 'Products', 'admin.pages.index', fn (): array => ['total' => DB::table('demo_products')->count(), 'detail' => 'on sale']);
        $modules->setupStep('demo', 'Add a product', 'admin.pages.index', fn (): bool => false);
        $modules->structuredData('demo', fn (): array => [['@type' => 'Store', 'name' => 'The demo']]);
        $modules->head('demo', fn (): array => ['feeds' => ['/demo.xml' => 'The demo feed']]);
        $modules->starterPage('demo', '/demo', 'Demo', __DIR__.'/../starter.json');
        $modules->source('demo', 'products', fn (): array => ['products' => []]);
        $modules->pageTab('demo', 'product', fn (Page $page): array => ['path' => $page->path]);
        $modules->sitemap('demo', fn (): array => [['path' => '/demo/chair']]);
        $modules->measurement('demo', DemoCounter::class, __DIR__.'/../measurement/counter.ts');
        $modules->integration('demo', 'statistics', DemoStatistics::class);
        $modules->accountPolicy('demo', DemoCustomers::class);
        $modules->images('demo', fn (): Collection => DB::table('demo_products')->pluck('name')->map(fn (string $name): array => [
            'name' => "product \"$name\"", 'href' => route('demo.product', $name, absolute: false), 'holds' => "/storage/media/$name.png",
        ]));
    }
}

#[Name('list_demo_products')]
#[IsReadOnly]
class DemoProducts extends NarviTool
{
    public function run(): ResponseFactory
    {
        return Response::structured(['ok' => true]);
    }
}

class DemoCustomers implements AccountPolicy
{
    public function allowsRegistration(): bool
    {
        return true;
    }

    public function needsApproval(): bool
    {
        return false;
    }
}

class DemoCounter implements MeasurementAdapter
{
    public function title(): string
    {
        return 'Counter';
    }

    public function purpose(): Purpose
    {
        return Purpose::Statistics;
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'properties' => (object) []];
    }

    public function settings(): ?array
    {
        return [];
    }

    public function names(): array
    {
        return [];
    }

    public function hosts(): array
    {
        return [];
    }

    public function leaves(): array
    {
        return ['_demo_'];
    }
}
