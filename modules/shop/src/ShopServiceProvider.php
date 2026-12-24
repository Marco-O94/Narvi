<?php

namespace Narvi\Shop;

use App\Models\Media;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Narvi\Core\Modules\Modules;

class ShopServiceProvider extends ServiceProvider
{
    public function boot(Modules $modules): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        $this->loadTranslationsFrom(__DIR__.'/../lang', 'shop');

        // A product without its picture would leave every channel. Media looks for its use in the pages, and not in a module. A deleted product counts,
        // because it can come back.
        Media::deleting(function (Media $media): void {
            $uses = Product::withTrashed()->where(fn (Builder $query) => $query->whereRaw('pictures::text like ?', ['%'.addcslashes(basename($media->path), '\\%_').'%'])
                ->orWhereHas('variants', fn (Builder $variants) => $variants->where('picture', $media->src())))->orderBy('title')->get(['title', 'deleted_at']);

            if ($uses->isNotEmpty()) {
                throw ValidationException::withMessages($uses->mapWithKeys(fn (Product $product, int $index): array => [
                    "shop/$index" => __($product->trashed() ? 'The deleted product ":title" uses this image.' : 'The product ":title" uses this image.', ['title' => $product->title]),
                ])->all());
            }
        });

        $modules->blocks('shop', __DIR__.'/../blocks');
        $modules->source('shop', 'product', Blocks::product(...));
        $modules->source('shop', 'list', Blocks::list(...));
        $modules->sitemap('shop', PublicController::addresses(...));
        $modules->sharedRoutes('shop', 'shop.site.', PublicController::answers(...));
        $modules->starterPage('shop', '/products', 'Products', __DIR__.'/../resources/starter/products.json');

        $modules->pages('shop', __DIR__.'/../resources/js/pages');
        $modules->navigation('shop', 'Products', 'shop.products.index');
        $modules->navigation('shop', 'Product categories', 'shop.categories.index');
        $modules->navigation('shop', 'Sales channels', 'shop.channels.index');
        $modules->navigation('shop', 'Shop settings', 'shop.settings.edit', 'administer');
        $modules->summary('shop', 'Prices to confirm', 'shop.products.index', fn (): array => [
            'total' => WaitingPrice::query()->count(),
            'detail' => 'that an agent asked for',
        ]);
        $modules->summary('shop', 'Sales channels', 'shop.channels.index', fn (): array => [
            'total' => ChannelChoice::query()->where('waits', true)->count() + Feed::query()->whereNotNull('held_rows')->count(),
            'detail' => 'to decide',
        ]);
        $modules->setupStep('shop', 'Add a product', 'shop.products.index', fn (): bool => Product::query()->exists());
        $modules->tool('shop', ListProducts::class);
        $modules->tool('shop', GetProduct::class);
        $modules->tool('shop', SaveProduct::class);
        $modules->tool('shop', SavePrices::class);
        $modules->tool('shop', CheckFeeds::class);
        $modules->tool('shop', SaveChannel::class);

        foreach (Channel::ALL as $name => $channel) {
            $modules->integration('shop', $name, $channel);
        }

        // As often as the channel that reads most often, on the hour, when most reductions begin.
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(Feed::makeAll(...))->name('shop-feeds')->hourly()->withoutOverlapping(30));
    }
}
