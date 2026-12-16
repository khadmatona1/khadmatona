<?php

namespace App\Modules\Orders;

use App\Modules\Orders\Domain\Models\ShopOrder;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * E-commerce COD orders (Fertiman, Biofert): the orders CRM. Orders come from
 * the WhatsApp bot, the landing page or staff, all through
 * Application\OrderService. Routes are required from routes/api.php.
 */
class OrdersServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        Route::model('shopOrder', ShopOrder::class);
    }
}
