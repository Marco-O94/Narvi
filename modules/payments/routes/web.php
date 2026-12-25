<?php

use Illuminate\Support\Facades\Route;
use Narvi\Payments\MessageController;

// Without a session, a cookie or a limit: only a provider sends here, and it signs what it sends. The address and its name say "shop" from when only that module took
// money: each owner of a site typed it at Stripe and PayPal.
Route::post('shop/payments/{provider}/messages', MessageController::class)->where('provider', '[a-z]+')->name('shop.messages');
