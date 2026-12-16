<?php

use App\Modules\Storefront\Http\Controllers\PlaceOrderController;
use Illuminate\Support\Facades\Route;

// Public COD order form on the brand landing pages (no login).
Route::post('/storefront/orders', PlaceOrderController::class)
    ->middleware('throttle:storefront-orders')
    ->name('storefront.orders.store');
