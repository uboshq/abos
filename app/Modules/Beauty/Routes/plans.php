<?php

declare(strict_types=1);

use App\Modules\Beauty\Http\Controllers\Plans\MembershipPlanController;
use App\Modules\Beauty\Http\Controllers\Plans\PackagePlanController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ বিউটি — প্যাকেজ আর সদস্যপদ বানানোর পাতা (মালিক, CO ২০ ডিসেম্বর ২০২৬); `Routes/web.php` এটা `require` করে, উপসর্গ "beauty."।
 * ⓘ চাবি নিয়ন্ত্রকে: দেখা = beauty.package.view / beauty.membership.view, বানানো = beauty.package.manage / beauty.membership.manage।
 * ⛔ পাঠানোর পথে নিজের নামে throttle (খালি throttle সব পথে এক গোনা)।
 */
Route::middleware(['auth', 'can:beauty.view'])->prefix('beauty')->group(function () {
    foreach ([['package-plans', 'package_plan', PackagePlanController::class], ['membership-plans', 'membership_plan', MembershipPlanController::class]] as [$path, $name, $c]) {
        Route::prefix($path)->name($name.'.')->group(function () use ($c, $name) {
            Route::get('/', [$c, 'index'])->name('index');
            Route::get('/new', [$c, 'create'])->name('create');
            Route::post('/', [$c, 'store'])->middleware('throttle:30,1,beauty-'.$name.'-store')->name('store');
            Route::get('/{plan:public_id}', [$c, 'show'])->name('show');
            Route::get('/{plan:public_id}/edit', [$c, 'edit'])->name('edit');
            Route::put('/{plan:public_id}', [$c, 'update'])->middleware('throttle:30,1,beauty-'.$name.'-update')->name('update');
            Route::post('/{plan:public_id}/copy', [$c, 'copy'])->middleware('throttle:30,1,beauty-'.$name.'-copy')->name('copy');
            Route::post('/{plan:public_id}/toggle', [$c, 'toggle'])->middleware('throttle:60,1,beauty-'.$name.'-toggle')->name('toggle');
            Route::get('/{plan:public_id}/history', [$c, 'history'])->name('history');
        });
    }
});
