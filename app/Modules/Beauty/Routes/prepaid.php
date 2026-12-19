<?php

declare(strict_types=1);

use App\Modules\Beauty\Http\Controllers\PrepaidSaleController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ বিউটি — ডেস্কে আগাম বিক্রি (প্যাকেজ, সদস্যপদ, ওয়ালেট) আর পরিকল্পনা; `Routes/web.php` এটা `require` করে, উপসর্গ "beauty."।
 * ⓘ বেচার চাবি নিয়ন্ত্রকে (প্যাকেজ/ওয়ালেট = beauty.package.sell, সদস্যপদ = beauty.membership.sell); পরিকল্পনা = beauty.price.manage।
 */
Route::middleware(['auth', 'can:beauty.view'])->prefix('beauty')->group(function () {
    Route::get('/customers/{customer:public_id}/sell', [PrepaidSaleController::class, 'create'])->name('prepaid.sell');
    Route::post('/customers/{customer:public_id}/sell', [PrepaidSaleController::class, 'store'])->name('prepaid.sell.store');

    Route::middleware('can:beauty.price.manage')->group(function () {
        Route::get('/prepaid-plans', [PrepaidSaleController::class, 'plans'])->name('prepaid.plans');
        Route::post('/prepaid-plans', [PrepaidSaleController::class, 'storePlan'])->name('prepaid.plans.store');
        Route::post('/prepaid-plans/{kind}/{plan}/toggle', [PrepaidSaleController::class, 'togglePlan'])
            ->whereIn('kind', ['package', 'membership'])->whereUuid('plan')->name('prepaid.plans.toggle');
    });
});
