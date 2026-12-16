<?php

declare(strict_types=1);

use App\Modules\Commerce\Http\Controllers\ListingController;
use App\Modules\Commerce\Http\Controllers\OrderController;
use App\Modules\Commerce\Http\Controllers\ShopController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ ডিজিটাল কমার্স D1 — দোকান আর অনলাইন পণ্য (নমুনায় মালিকের "ok", ১৬ ডিসেম্বর ২০২৬)।
 * ⓘ দেখা `commerce.view`; বদলের চাবি কন্ট্রোলারে (দোকান `commerce.shop.manage`, পণ্য `commerce.listing.manage`)।
 */
Route::middleware(['auth', 'can:commerce.view'])->prefix('commerce')->group(function () {
    Route::get('/shops', [ShopController::class, 'index'])->name('shop.index');
    Route::get('/shops/create', [ShopController::class, 'create'])->name('shop.create');
    Route::post('/shops', [ShopController::class, 'store'])->name('shop.store');
    Route::get('/shops/{shop}/edit', [ShopController::class, 'edit'])->name('shop.edit');
    Route::put('/shops/{shop}', [ShopController::class, 'update'])->name('shop.update');
    Route::post('/shops/{shop}/domains', [ShopController::class, 'addDomain'])->name('shop.domain.store');
    Route::post('/shops/{shop}/warehouses', [ShopController::class, 'addWarehouse'])->name('shop.warehouse.store');
    Route::post('/shops/{shop}/live', [ShopController::class, 'goLive'])->name('shop.live');
    Route::post('/shops/{shop}/close', [ShopController::class, 'close'])->name('shop.close');

    Route::get('/listings', [ListingController::class, 'index'])->name('listing.index');
    Route::post('/listings', [ListingController::class, 'store'])->name('listing.store');
    Route::put('/listings/{listing}', [ListingController::class, 'update'])->name('listing.update');
    Route::get('/listings/page/{product}/edit', [ListingController::class, 'editPage'])->whereNumber('product')->name('listing.page.edit');
    Route::put('/listings/page/{product}', [ListingController::class, 'updatePage'])->whereNumber('product')->name('listing.page.update');

    // ⭐ D2 (18 Dec 2026) — অনলাইন অর্ডার; বদলের চাবি `commerce.order.manage` কন্ট্রোলারে
    Route::get('/orders', [OrderController::class, 'index'])->name('order.index');
    Route::get('/orders/pickup', [OrderController::class, 'pickup'])->name('order.pickup');
    Route::get('/orders/delivery', [OrderController::class, 'delivery'])->name('order.delivery');
    Route::get('/orders/create', [OrderController::class, 'create'])->name('order.create');
    Route::get('/orders/aisle', [OrderController::class, 'aisle'])->name('aisle.create');
    Route::post('/orders', [OrderController::class, 'store'])->name('order.store');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('order.show');
    Route::post('/orders/{order}/ready', [OrderController::class, 'ready'])->name('order.ready');
    Route::post('/orders/{order}/hand-over', [OrderController::class, 'handOver'])->name('order.hand_over');
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('order.cancel');
});
