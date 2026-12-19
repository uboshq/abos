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
