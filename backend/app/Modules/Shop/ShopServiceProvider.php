<?php

namespace App\Modules\Shop;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Landing pages for physical products (first one: BIOFERT rose water) and
 * the cash-on-delivery orders they collect. Orders are kept apart from the
 * real-estate leads on purpose: they are confirmed by phone then shipped,
 * a different flow from visits/sales.
 */
class ShopServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        // Public order form: same strictness as the lead form.
        RateLimiter::for('shop-orders', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });
    }
}
