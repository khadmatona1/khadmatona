<?php

namespace App\Modules\Storefront;

use App\Modules\Orders\Domain\Events\ShopOrderStatusChanged;
use App\Modules\Storefront\Application\SendMetaPurchase;
use App\Modules\Storefront\Http\Controllers\LandingPageController;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Brand landing pages with a cash-on-delivery order form (Fertiman/Biofert).
 *
 * The page is a single server-rendered Blade view (no JS framework) so it
 * loads fast on mobile data, served on the landing-page host when one is
 * configured (/{brand}) and always at /shop/{brand}. Orders are handed to the Orders
 * module (CRM). Meta gets a server-side Purchase (Conversions API) only when
 * staff confirm/deliver the order - see Application\SendMetaPurchase.
 */
class StorefrontServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/storefront.php', 'storefront');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/resources/views', 'storefront');
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Event::listen(ShopOrderStatusChanged::class, SendMetaPurchase::class);

        RateLimiter::for('storefront-orders', fn (Request $request) => [
            Limit::perMinute(5)->by($request->ip()),
            Limit::perDay(30)->by($request->ip()),
        ]);

        // Web pages (no session/cookies needed: the order form posts to the API).
        if ($domain = config('storefront.domain')) {
            Route::domain($domain)->group(function () {
                Route::get('/{brand}', [LandingPageController::class, 'show'])
                    ->where('brand', '[a-z]+')->name('storefront.domain.page');
            });
        }

        Route::get('/shop/{brand}', [LandingPageController::class, 'show'])
            ->where('brand', '[a-z]+')
            ->name('storefront.page');
    }
}
