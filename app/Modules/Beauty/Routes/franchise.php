<?php

declare(strict_types=1);

use App\Modules\Beauty\Http\Controllers\Franchise\AgreementController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ বিউটি — ফ্র্যাঞ্চাইজ, কমিশন, রোস্টার, একাডেমি (Service Mgt-এর ভাগ); নামের আগে "beauty." ModuleServiceProvider বসায়।
 */
Route::middleware('auth')->prefix('beauty/franchise')->name('franchise.')->group(function () {
    Route::get('/', [AgreementController::class, 'index'])->name('index');
    Route::get('/create', [AgreementController::class, 'create'])->name('create');
    Route::post('/', [AgreementController::class, 'store'])->name('store');
    Route::get('/{agreement}', [AgreementController::class, 'show'])->whereNumber('agreement')->name('show');
    Route::post('/{agreement}/disclose', [AgreementController::class, 'disclose'])->whereNumber('agreement')->name('disclose');
    Route::post('/{agreement}/disclosures/{disclosure}/acknowledge', [AgreementController::class, 'acknowledge'])->whereNumber(['agreement', 'disclosure'])->name('acknowledge');
    Route::post('/{agreement}/sign', [AgreementController::class, 'sign'])->whereNumber('agreement')->name('sign');
    Route::post('/{agreement}/end', [AgreementController::class, 'end'])->whereNumber('agreement')->name('end');
    Route::post('/{agreement}/royalty', [AgreementController::class, 'run'])->whereNumber('agreement')->name('run');
    Route::post('/{agreement}/royalty/{run}/approve', [AgreementController::class, 'approve'])->whereNumber(['agreement', 'run'])->name('approve');
});
