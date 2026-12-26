<?php

namespace Narvi\Payments;

use Illuminate\Support\ServiceProvider;

/**
 * Always registered, on every site. It adds nothing to it: that begins when a module says with Providers::serve() that it takes money.
 */
class PaymentsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'payments');
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');
    }
}
