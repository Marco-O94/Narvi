<?php

namespace Tests\fixtures\modules\shop\src;

use App\Events\AddressNotFound;
use App\Mcp\Tools\NarviTool;
use App\Models\Page;
use App\PublicPage;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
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
class ShopServiceProvider extends ServiceProvider
{
    public const array MANIFEST = [
        'provider' => self::class,
        'title' => 'Shop',
        'description' => 'Sell from the site.',
        'adds' => ['The products', 'Their pages'],
        'on' => false,
    ];

    public static int $missing = 0;

    public function boot(Modules $modules): void
    {
        Route::middleware('web')->get('/shop/{name}', fn (Request $request, string $name) => app(PublicPage::class)->show($request, new Page(['path' => "/shop/$name", 'title' => $name])))->name('shop.product');
        Artisan::command('shop:restock', fn () => 0);
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('shop:restock')->daily());
        Event::listen(function (AddressNotFound $event): void {
            self::$missing++;
        });

        $modules->blocks('shop', __DIR__.'/../composites');
        $modules->tool('shop', ShopProducts::class);
        $modules->navigation('shop', 'Products', 'admin.pages.index');
        $modules->summary('shop', 'Products', 'admin.pages.index', fn (): array => ['total' => DB::table('shop_products')->count(), 'detail' => 'on sale']);
        $modules->setupStep('shop', 'Add a product', 'admin.pages.index', fn (): bool => false);
        $modules->structuredData('shop', fn (): array => [['@type' => 'Store', 'name' => 'The shop']]);
        $modules->source('shop', 'products', fn (): array => ['products' => []]);
        $modules->sitemap('shop', fn (): array => [['path' => '/shop/chair']]);
        $modules->measurement('shop', ShopCounter::class, __DIR__.'/../measurement/counter.ts');
        $modules->accountPolicy('shop', ShopCustomers::class);
    }
}

#[Name('list_shop_products')]
#[IsReadOnly]
class ShopProducts extends NarviTool
{
    public function run(): ResponseFactory
    {
        return Response::structured(['ok' => true]);
    }
}

class ShopCustomers implements AccountPolicy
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

class ShopCounter implements MeasurementAdapter
{
    public function title(): string
    {
        return 'Counter';
    }

    public function purpose(): Purpose
    {
        return Purpose::Necessary;
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'properties' => (object) []];
    }

    public function settings(): ?array
    {
        return [];
    }

    public function hosts(): array
    {
        return [];
    }
}
