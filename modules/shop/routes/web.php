<?php

use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Narvi\Shop\CategoryController;
use Narvi\Shop\ChannelController;
use Narvi\Shop\Checkout\CartController;
use Narvi\Shop\Checkout\CheckoutController;
use Narvi\Shop\Checkout\NotStored;
use Narvi\Shop\Checkout\OnlyWhenOpen;
use Narvi\Shop\Customers\AccountController;
use Narvi\Shop\Customers\WithdrawController;
use Narvi\Shop\DeliveryController;
use Narvi\Shop\DiscountController;
use Narvi\Shop\FeedController;
use Narvi\Shop\Orders\OrderController;
use Narvi\Shop\OrdersController;
use Narvi\Shop\Payments\MessageController;
use Narvi\Shop\PriceController;
use Narvi\Shop\ProductController;
use Narvi\Shop\PublicController;
use Narvi\Shop\SellingController;
use Narvi\Shop\SettingsController;
use Narvi\Shop\VatController;
use Narvi\Shop\WithdrawalsController;

// With the language in front when it is not that of the site, as the pages do.
foreach (['', '{language}/'] as $start) {
    Route::middleware('web')->where(['language' => '[a-z]{2,3}(-[a-z0-9]+)*', 'slug' => '[a-z0-9-]+(\.md)?'])->group(function () use ($start) {
        $name = $start === '' ? 'shop.site.' : 'shop.site.language.';
        Route::get("{$start}products/{slug}", [PublicController::class, 'product'])->name("{$name}product");
        Route::get("{$start}products/category/{slug}", [PublicController::class, 'category'])->name("{$name}category");
    });
}

// The cart, the checkout and the page of an order. A page of the site can have these addresses while nobody can buy.
foreach (['', '{language}/'] as $start) {
    Route::middleware('web')->prefix("{$start}shop")->name($start === '' ? 'shop.buy.' : 'shop.buy.language.')->where(['language' => '[a-z]{2,3}(-[a-z0-9]+)*', 'secret' => '[A-Za-z0-9]{48}', 'token' => '[A-Za-z0-9]{48}'])->group(function () {
        Route::middleware([OnlyWhenOpen::class, NotStored::class])->group(function () {
            Route::get('cart', [CartController::class, 'show'])->name('cart');
            Route::get('checkout', [CheckoutController::class, 'show'])->name('checkout');

            Route::middleware('throttle:shop')->group(function () {
                Route::post('cart/add', [CartController::class, 'add'])->name('add');
                Route::post('cart/lines', [CartController::class, 'change'])->name('change');
                Route::post('cart/code', [CartController::class, 'code'])->name('code');
                Route::post('checkout', [CheckoutController::class, 'place'])->name('place');
                Route::post('orders/{secret}/pay', [OrderController::class, 'pay'])->name('pay');
            });
        });

        // These go on when the shop stops selling, for whoever bought before. None has the middleware "auth" or "guest": who buys is nobody of the panel.
        Route::middleware([OnlyWhenOpen::class.':orders', NotStored::class])->group(function () {
            Route::get('thanks', [OrderController::class, 'thanks'])->name('thanks');
            Route::get('thanks/order', [OrderController::class, 'thanked'])->name('thanked');
            Route::get('find-order', [AccountController::class, 'find'])->name('find-order');
            Route::get('withdraw', [WithdrawController::class, 'show'])->name('withdraw');
            Route::get('account', [AccountController::class, 'show'])->name('account');
            Route::get('account/data', [AccountController::class, 'data'])->name('account-data');
            Route::post('account/leave', [AccountController::class, 'leave'])->name('leave');
            Route::post('account/delete', [AccountController::class, 'delete'])->name('delete');

            Route::middleware('throttle:shop')->group(function () {
                Route::get('orders/{secret}', [OrderController::class, 'show'])->name('order');
                Route::get('orders/{secret}/return', [OrderController::class, 'return'])->name('return');
                Route::post('orders/{secret}/give-up', [OrderController::class, 'giveUp'])->name('give-up');
                Route::get('orders/{secret}/withdraw', [WithdrawController::class, 'show'])->name('withdraw-order');
                Route::post('account/details', [AccountController::class, 'save'])->name('details');
                Route::get('account/enter/{token}', [AccountController::class, 'door'])->name('door');
                Route::post('account/enter/{token}', [AccountController::class, 'enter'])->name('enter');
            });

            // Each of these can send a mail to an address that somebody typed.
            Route::middleware('throttle:shop-mails')->group(function () {
                Route::post('find-order', [AccountController::class, 'sendOrders'])->name('send-orders');
                Route::post('account/link', [AccountController::class, 'sendLink'])->name('send-link');

                foreach (['withdraw' => 'withdraw', 'orders/{secret}/withdraw' => 'withdraw-order'] as $path => $as) {
                    Route::post($path, [WithdrawController::class, 'ask'])->name("$as.ask");
                    Route::post("$path/confirm", [WithdrawController::class, 'confirm'])->name("$as.confirm");
                }
            });
        });
    });
}

// Without a session: only the sales channels ask for it.
Route::get('feeds/{channel}-{secret}.{extension}', FeedController::class)->where(['channel' => '[a-z]+', 'secret' => '[A-Za-z0-9]{40}', 'extension' => 'csv|tsv']);

// Without a session, a cookie or a limit: only a provider sends here, and it signs what it sends.
Route::post('shop/payments/{provider}/messages', MessageController::class)->where('provider', '[a-z]+')->name('shop.messages');

Route::middleware(['web', 'auth', 'verified', 'approved'])->prefix('admin/shop')->name('shop.')->group(function () {
    Route::get('products', [ProductController::class, 'index'])->name('products.index');
    Route::get('products/create', [ProductController::class, 'create'])->name('products.create');
    Route::post('products', [ProductController::class, 'store'])->name('products.store');
    Route::get('products/{product}', [ProductController::class, 'edit'])->name('products.edit');
    Route::put('products/{product}', [ProductController::class, 'update'])->name('products.update');
    Route::delete('products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
    Route::post('products/{product}/restore', [ProductController::class, 'restore'])->withTrashed()->name('products.restore');

    Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::put('categories/{category}', [CategoryController::class, 'update'])->whereNumber('category')->name('categories.update');
    Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->whereNumber('category')->name('categories.destroy');

    Route::get('orders', [OrdersController::class, 'index'])->name('orders.index');
    Route::get('withdrawals', [WithdrawalsController::class, 'index'])->name('withdrawals.index');
    Route::post('withdrawals/{withdrawal}/done', [WithdrawalsController::class, 'handled'])->whereNumber('withdrawal')->name('withdrawals.handled');

    Route::whereNumber('order')->scopeBindings()->group(function () {
        Route::get('orders/{order}', [OrdersController::class, 'show'])->name('orders.show');
        Route::post('orders/{order}/ship', [OrdersController::class, 'ship'])->name('orders.ship');
        Route::post('orders/{order}/unship', [OrdersController::class, 'unship'])->name('orders.unship');
        Route::post('orders/{order}/problem/done', [OrdersController::class, 'endProblem'])->name('orders.problem');
        Route::post('orders/{order}/mails/{mail}/again', [OrdersController::class, 'sendAgain'])->whereNumber('mail')->name('orders.mail');

        Route::middleware('can:administer')->group(function () {
            Route::post('orders/{order}/secret', [OrdersController::class, 'renew'])->name('orders.secret');
            Route::post('orders/{order}/payments/{payment}/ask', [OrdersController::class, 'ask'])->whereUuid('payment')->name('orders.ask');
            Route::post('orders/{order}/refunds/{refund}/ask', [OrdersController::class, 'askRefund'])->whereUuid('refund')->name('orders.refunds.ask');

            Route::middleware(RequirePassword::class)->group(function () {
                Route::get('orders/{order}/unlock', [OrdersController::class, 'unlock'])->name('orders.unlock');
                Route::post('orders/{order}/refunds', [OrdersController::class, 'refund'])->name('orders.refund');
                Route::post('orders/{order}/payments/{payment}/refund', [OrdersController::class, 'giveBack'])->whereUuid('payment')->name('orders.give-back');
                Route::post('orders/{order}/cancel', [OrdersController::class, 'cancel'])->name('orders.cancel');
            });
        });
    });

    // Everybody may read the prices, and only administrators change them.
    Route::get('products/{product}/prices', [PriceController::class, 'edit'])->name('prices.edit');

    // As the prices: which products go where is for administrators.
    Route::get('channels/{channel?}', [ChannelController::class, 'index'])->name('channels.index');
    Route::get('products/{product}/channels', [ChannelController::class, 'product'])->name('products.channels');

    Route::middleware('can:administer')->group(function () {
        Route::get('orders/export', [OrdersController::class, 'export'])->name('orders.export');

        Route::post('channels/{channel}/choices', [ChannelController::class, 'choose'])->name('channels.choose');
        Route::post('choices/{choice}', [ChannelController::class, 'accept'])->whereNumber('choice')->name('choices.accept');
        Route::delete('choices/{choice}', [ChannelController::class, 'refuse'])->whereNumber('choice')->name('choices.refuse');
        Route::post('channels/{channel}/file', [ChannelController::class, 'make'])->name('channels.make');
        Route::post('channels/{channel}/secret', [ChannelController::class, 'renew'])->name('channels.renew');

        Route::put('products/{product}/prices', [PriceController::class, 'update'])->name('prices.update');
        Route::post('products/{product}/prices/waiting', [PriceController::class, 'accept'])->name('prices.accept');
        Route::delete('products/{product}/prices/waiting', [PriceController::class, 'refuse'])->name('prices.refuse');

        Route::get('selling', [SellingController::class, 'edit'])->name('selling.edit');
        Route::put('selling', [SellingController::class, 'update'])->name('selling.update');

        Route::get('delivery', [DeliveryController::class, 'index'])->name('delivery.index');
        Route::post('zones', [DeliveryController::class, 'storeZone'])->name('zones.store');
        Route::put('zones/{zone}', [DeliveryController::class, 'updateZone'])->whereNumber('zone')->name('zones.update');
        Route::delete('zones/{zone}', [DeliveryController::class, 'destroyZone'])->whereNumber('zone')->name('zones.destroy');
        Route::post('ways', [DeliveryController::class, 'storeWay'])->name('ways.store');
        Route::put('ways/{way}', [DeliveryController::class, 'updateWay'])->whereNumber('way')->name('ways.update');
        Route::delete('ways/{way}', [DeliveryController::class, 'destroyWay'])->whereNumber('way')->name('ways.destroy');

        Route::get('vat', [VatController::class, 'edit'])->name('vat.edit');
        Route::put('vat', [VatController::class, 'update'])->name('vat.update');

        Route::get('discounts', [DiscountController::class, 'index'])->name('discounts.index');
        Route::post('discounts', [DiscountController::class, 'store'])->name('discounts.store');
        Route::put('discounts/{discount}', [DiscountController::class, 'update'])->whereNumber('discount')->name('discounts.update');
        Route::delete('discounts/{discount}', [DiscountController::class, 'destroy'])->whereNumber('discount')->name('discounts.destroy');

        Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    });
});
