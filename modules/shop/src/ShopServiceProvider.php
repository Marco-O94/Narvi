<?php

namespace Narvi\Shop;

use App\Site;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Narvi\Core\Modules\Modules;
use Narvi\Payments\Money;
use Narvi\Payments\PaymentChanged;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\Providers;
use Narvi\Payments\RefundStatus;
use Narvi\Shop\Checkout\OnlyWhenOpen;
use Narvi\Shop\Customers\Withdrawal;
use Narvi\Shop\Mails\Mail;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderChanged;
use Narvi\Shop\Orders\Tidy;
use Narvi\Shop\Payments\Payment;
use Narvi\Shop\Payments\Payments;
use Narvi\Shop\Payments\Refund;
use Narvi\Shop\Payments\Refunds;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class ShopServiceProvider extends ServiceProvider
{
    /** How often one address may ask for each of the routes "shop.buy.", in a minute. The others 10 times, because each of them asks a provider or writes an order. */
    private const array PER_MINUTE = ['add' => 60, 'change' => 60, 'order' => 60, 'return' => 30];

    public function boot(Modules $modules): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        $this->loadTranslationsFrom(__DIR__.'/../lang', 'shop');
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');

        Event::listen(OrderChanged::class, Mail::about(...));
        Event::listen(PaymentChanged::class, Payments::heard(...));

        $modules->blocks('shop', __DIR__.'/../blocks');
        $modules->source('shop', 'product', Blocks::product(...));
        $modules->source('shop', 'list', Blocks::list(...));
        $modules->sitemap('shop', PublicController::addresses(...));
        $modules->translations('shop', PublicController::pathIn(...));
        $modules->sharedRoutes('shop', 'shop.site.', PublicController::answers(...));
        $modules->sharedRoutes('shop', 'shop.buy.', OnlyWhenOpen::isTaken(...));
        // A product without its picture would leave every channel. A deleted product counts, because it can come back.
        $modules->images('shop', fn (): Collection => Product::withTrashed()->with(['variants' => fn (Relation $variants) => $variants->select(['id', 'product_id', 'picture'])])->orderBy('title')->get(['id', 'title', 'pictures', 'deleted_at'])->map(fn (Product $product): array => [
            'name' => __($product->trashed() ? 'deleted product ":title"' : 'product ":title"', ['title' => $product->title]),
            'href' => $product->trashed() ? null : route('shop.products.edit', $product, absolute: false),
            'holds' => [$product->pictures, $product->variants->pluck('picture')],
        ]));
        $modules->starterPage('shop', '/products', 'Products', __DIR__.'/../resources/starter/products.json');

        $modules->pages('shop', __DIR__.'/../resources/js/pages');
        $modules->navigation('shop', 'Orders', 'shop.orders.index');
        $modules->navigation('shop', 'Withdrawals', 'shop.withdrawals.index');
        $modules->navigation('shop', 'Products', 'shop.products.index');
        $modules->navigation('shop', 'Categories', 'shop.categories.index');
        $modules->navigation('shop', 'Sales channels', 'shop.channels.index');
        $modules->navigation('shop', 'Discount codes', 'shop.discounts.index', 'administer');
        $modules->navigation('shop', 'Delivery', 'shop.delivery.index', 'administer');
        $modules->navigation('shop', 'VAT abroad', 'shop.vat.edit', 'administer');
        $modules->navigation('shop', 'Selling', 'shop.selling.edit', 'administer');
        $modules->navigation('shop', 'Settings', 'shop.settings.edit', 'administer');
        $modules->summary('shop', 'Orders to send', 'shop.orders.index', fn (): array => [
            'total' => OrdersController::in(Order::query(), 'send')->count(),
            'detail' => ($problems = OrdersController::in(Order::query(), 'problem')->count()) === 0 ? __('paid') : __('paid, and :count with a problem', ['count' => $problems]),
        ]);
        $modules->summary('shop', 'Withdrawals to settle', 'shop.withdrawals.index', fn (): array => [
            'total' => Withdrawal::query()->whereNull('handled_at')->count(),
            'detail' => ($failed = Mail::query()->where('status', 'failed')->count()) === 0 ? __('from buyers') : __(':count of the mails of the shop could not be sent', ['count' => $failed]),
        ]);
        $modules->summary('shop', 'Prices to confirm', 'shop.products.index', fn (): array => [
            'total' => WaitingPrice::query()->count(),
            'detail' => __('that an agent asked for'),
        ], ['price' => 'waiting']);
        $modules->summary('shop', 'Sales channels', 'shop.channels.index', fn (): array => [
            'total' => ChannelChoice::query()->where('waits', true)->count() + Feed::query()->whereNotNull('held_rows')->count(),
            'detail' => __('to decide'),
        ]);
        $modules->dashboardList('shop', 'orders', 'Orders to send', 'The five orders that wait the longest to be sent, with who bought and the amount.', 'shop.orders.index', fn (): Collection => OrdersController::in(Order::query(), 'send')->with('addresses')->oldest('id')->limit(5)->get()->map(fn (Order $order): array => [
            'title' => implode(', ', array_filter(["#$order->number", $order->addresses->firstWhere('kind', 'billing')?->data['name']])),
            'detail' => Money::shown($order->total, $order->currency, app()->getLocale()),
            'href' => route('shop.orders.show', $order, absolute: false),
            'at' => $order->placed_at,
        ]));
        $modules->setupStep('shop', 'Add a product', 'shop.products.index', fn (): bool => Product::query()->exists());
        $modules->tool('shop', ListProducts::class);
        $modules->tool('shop', GetProduct::class);
        $modules->tool('shop', SaveProduct::class);
        $modules->tool('shop', SavePrices::class);
        $modules->tool('shop', CheckFeeds::class);
        $modules->tool('shop', ListOrders::class);
        $modules->tool('shop', GetOrder::class);
        $modules->tool('shop', GetSelling::class);
        $modules->tool('shop', ShipOrder::class);
        $modules->tool('shop', SaveChannel::class);

        foreach (Channel::ALL as $name => $channel) {
            $modules->integration('shop', $name, $channel);
        }

        // Stripe and PayPal, which administrators can connect from now on.
        $this->app->make(Providers::class)->serve('shop', Payment::class);

        // Nobody would hear that the money arrived. A page that nobody closed counts no more after an hour, also when the schedule does not run.
        $modules->staysOn('shop', fn (): ?string => match (true) {
            Payment::query()->where('is_test', false)->whereIn('status', [PaymentStatus::Created, PaymentStatus::Open])->where('closes_at', '>', now()->subHour())->exists() => (string) __('Somebody is paying now. Try again in an hour.'),
            Payment::query()->where('is_test', false)->where('status', PaymentStatus::Processing)->exists() => (string) __('The money of an order is still on its way, which can take some days. Look under Orders.'),
            Refund::query()->where('status', RefundStatus::Created)->exists() => (string) __('A refund still waits for the answer of the provider. Look under Orders.'),
            default => null,
        });

        $modules->turningOff(
            'shop',
            function (): void {
                Feed::forgetAll();
                Tidy::turnOff();
            },
            deleted: [
                'The carts',
                'The orders that ended without being paid',
                'The test orders',
                'The mails that were sent or failed',
                'The links to sign in',
                'The files for the sales channels',
            ],
            stays: [
                'The products and the prices',
                'The paid orders and the withdrawals',
                'The accounts',
            ],
            notes: [
                'A dispute or a refund made at Stripe or PayPal is not noted. Look there when you turn it back on.',
            ],
        );

        RateLimiter::for('shop', function (Request $request): Limit {
            $name = Str::afterLast((string) $request->route()?->getName(), '.');
            $limit = Limit::perMinute(self::PER_MINUTE[$name] ?? 10)->by("$name|{$request->ip()}");

            // A form shows it, and not a page with the status 429.
            return $request->isMethod('GET') ? $limit : $limit->response(
                fn () => throw self::tooMany('cart.too_many', $request),
            );
        });

        RateLimiter::for('shop-mails', function (Request $request): array {
            $name = Str::after((string) $request->route()?->getName(), 'shop.buy.');
            $email = $request->input('email');
            $refuse = fn () => throw self::tooMany('ask.too_many', $request);

            return [
                Limit::perHour(20)->by("$name|{$request->ip()}")->response($refuse),
                // Nobody fills the letter box of somebody else.
                ...is_string($email) ? [Limit::perHour(5)->by("$name|".Order::emailHash($email))->response($refuse)] : [],
            ];
        });

        // As often as the channel that reads most often, on the hour, when most reductions begin.
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(Feed::makeAll(...))->name('shop-feeds')->hourly()->withoutOverlapping(30));
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(function (): void {
            // So that a fault in one never stops the other.
            rescue(Payments::checkAll(...));
            rescue(Refunds::checkAll(...));
        })->name('shop-payments')->everyFiveMinutes()->withoutOverlapping(30));
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(Mail::sendAll(...))->name('shop-mails')->everyMinute()->withoutOverlapping(10));
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(Tidy::run(...))->name('shop-tidy')->daily());
    }

    /**
     * On the page with the form, and never for a page itself: it would be sent back to itself, over and over. One with a secret in its address does not say where the visitor was, so its own address does.
     */
    private static function tooMany(string $word, Request $request): ValidationException|TooManyRequestsHttpException
    {
        if ($request->isMethodSafe()) {
            return new TooManyRequestsHttpException(60);
        }

        $hasSecret = $request->route('secret') !== null || $request->route('token') !== null;
        $page = $hasSecret ? (string) preg_replace('~/(pay|give-up|confirm)$~D', '', "/{$request->path()}") : url()->previousPath();
        $refusal = ValidationException::withMessages(['form' => Blocks::word($word, Site::current()->languageOf($page))])->status(429);

        return $hasSecret ? $refusal->redirectTo($page) : $refusal;
    }
}
