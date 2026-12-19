<?php

declare(strict_types=1);

use App\Modules\Beauty\Http\Controllers\ShopFloor\IncidentController;
use App\Modules\Beauty\Http\Controllers\ShopFloor\ShopCheckController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ বিউটি — দোকান চালানো: খোলা/বন্ধ/পরিচ্ছন্নতার চেকলিস্ট (§13-90) আর ঘটনার খাতা (§13-91); `Routes/web.php` এটা `require` করে, উপসর্গ "beauty."।
 * ⓘ ঠিকানায় public_id — সংখ্যার id নয়।
 */
Route::middleware(['auth', 'can:beauty.view'])->prefix('beauty')->group(function () {
    Route::middleware('can:beauty.checklist.do')->group(function () {
        Route::get('/shop-checks', [ShopCheckController::class, 'today'])->name('shop_check.today');
        Route::post('/shop-checks/{checklist:public_id}', [ShopCheckController::class, 'store'])->name('shop_check.store');
    });
    Route::middleware('can:beauty.checklist.manage')->group(function () {
        Route::get('/shop-checklists', [ShopCheckController::class, 'lists'])->name('shop_check.lists');
        Route::post('/shop-checklists', [ShopCheckController::class, 'storeList'])->name('shop_check.lists.store');
        Route::post('/shop-checklists/{checklist:public_id}/toggle', [ShopCheckController::class, 'toggleList'])->name('shop_check.lists.toggle');
    });
    Route::middleware('can:beauty.incident.report')->group(function () {
        Route::get('/incidents', [IncidentController::class, 'index'])->name('incident.index');
        Route::post('/incidents', [IncidentController::class, 'store'])->name('incident.store');
    });
    Route::post('/incidents/{incident:public_id}/close', [IncidentController::class, 'close'])->middleware('can:beauty.incident.close')->name('incident.close');
});

/*
 * ⭐ বিউটি — ব্যাকবারে মাল তোলা (§13-66): প্রধান গুদাম থেকে ব্যাকবারে Inventory-র স্থানান্তর।
 */
Route::middleware(['auth', 'can:beauty.view', 'can:beauty.backbar.restock'])->prefix('beauty')->group(function () {
    Route::get('/backbar', [\App\Modules\Beauty\Http\Controllers\Backbar\BackbarRestockController::class, 'index'])->name('backbar.restock');
    Route::post('/backbar', [\App\Modules\Beauty\Http\Controllers\Backbar\BackbarRestockController::class, 'store'])->middleware('can:inventory.transfer.create')->name('backbar.restock.store');
});

/*
 * ⭐ বিউটি — তোয়ালে আর লন্ড্রি (§13-70)।
 */
Route::middleware(['auth', 'can:beauty.view', 'can:beauty.linen.move'])->prefix('beauty')->group(function () {
    $c = \App\Modules\Beauty\Http\Controllers\ShopFloor\LinenController::class;
    Route::get('/linen', [$c, 'index'])->name('linen.index');
    Route::post('/linen/moves', [$c, 'move'])->name('linen.move');
    Route::post('/linen/items', [$c, 'storeItem'])->middleware('can:beauty.linen.manage')->name('linen.items.store');
    Route::post('/linen/items/{item:public_id}', [$c, 'updateItem'])->middleware('can:beauty.linen.manage')->name('linen.items.update');
});
