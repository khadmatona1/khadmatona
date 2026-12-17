<?php

use App\Modules\Shop\Http\Controllers\ShopOrderController;
use App\Modules\Shop\Http\Controllers\StoreShopOrderController;
use Illuminate\Support\Facades\Route;

// Public order form of the product landing pages (cash on delivery).
Route::middleware('throttle:shop-orders')->post('/shop/orders', StoreShopOrderController::class);

// Back office: the team calls each order to confirm it, then ships it.
Route::middleware(['auth:sanctum', 'role:Admin|Commercial|SeniorCommercial|Manager|MediaBuyer'])->group(function () {
    Route::get('/shop/orders', [ShopOrderController::class, 'index']);
    Route::patch('/shop/orders/{order}', [ShopOrderController::class, 'update']);
});
