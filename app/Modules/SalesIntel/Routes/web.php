<?php

declare(strict_types=1);

use App\Modules\SalesIntel\Http\Controllers\DistributorController;
use App\Modules\SalesIntel\Http\Controllers\OutletController;
use App\Modules\SalesIntel\Http\Controllers\SalesRouteController;
use App\Modules\SalesIntel\Http\Controllers\SoonController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ সেলস ইন্টেলিজেন্স (মালিক, ২৮ নভেম্বর ২০২৬; কাজ শুরু ১ ডিসেম্বর, নমুনা v2 "ok")।
 * ⓘ তৈরি পাতাগুলো আগে, তারপর বাকিগুলোর "শীঘ্রই আসছে" পাতা — নইলে `{page}` তৈরি পাতাকেও ধরে ফেলত।
 * ⓘ `{page}` কেবল জানা পাতাগুলোর একটা ([[SoonController::PAGES]]) — অজানা হলে 404।
 */
Route::middleware(['auth', 'can:sales_intel.view'])->prefix('sales-intel')->group(function () {
    // ⭐ ধাপ ২ — ডিস্ট্রিবিউটর (অনুমতি controller-এ: দেখা master.view, বদল master.manage)
    Route::get('/distributors', [DistributorController::class, 'index'])->name('distributors.index');
    Route::get('/distributors/create', [DistributorController::class, 'create'])->name('distributors.create');
    Route::post('/distributors', [DistributorController::class, 'store'])->name('distributors.store');
    Route::get('/distributors/{distributor}/edit', [DistributorController::class, 'edit'])->name('distributors.edit');
    Route::put('/distributors/{distributor}', [DistributorController::class, 'update'])->name('distributors.update');

    // ⭐ ধাপ ২ — রুট আর দোকান
    Route::get('/routes', [SalesRouteController::class, 'index'])->name('routes.index');
    Route::get('/routes/create', [SalesRouteController::class, 'create'])->name('routes.create');
    Route::post('/routes', [SalesRouteController::class, 'store'])->name('routes.store');
    Route::get('/routes/{salesRoute}/edit', [SalesRouteController::class, 'edit'])->name('routes.edit');
    Route::put('/routes/{salesRoute}', [SalesRouteController::class, 'update'])->name('routes.update');

    Route::get('/outlets', [OutletController::class, 'index'])->name('outlets.index');
    Route::get('/outlets/create', [OutletController::class, 'create'])->name('outlets.create');
    Route::post('/outlets', [OutletController::class, 'store'])->name('outlets.store');
    Route::get('/outlets/{outlet}/edit', [OutletController::class, 'edit'])->name('outlets.edit');
    Route::put('/outlets/{outlet}', [OutletController::class, 'update'])->name('outlets.update');

    Route::get('/{page}', SoonController::class)->where('page', '[a-z0-9-]+')->name('soon');
});
