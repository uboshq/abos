<?php

declare(strict_types=1);

use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Modules\Beauty\Http\Controllers\Digital\PayPageController;
use Illuminate\Support\Facades\Route;

/*
 * Beauty digital API part (fe/beauty-digital; joined by api.php) — names `api.beauty.*`, addresses `/api/beauty/...`.
 * D3: the gateway's return and IPN. No CSRF or session (the gateway posts from its own site); the proof is the gateway's
 * server and its signature ([[App\Modules\Beauty\Services\Digital\PayLinks::complete()]]); each door finds its own company.
 */
Route::group([RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::match(['get', 'post'], 'beauty/pay/{tran}/return', [PayPageController::class, 'back'])
        ->where('tran', 'B[0-9]{6}[A-Z0-9]{14}')->middleware('throttle:60,1,beauty.api.pay.return')->name('pay.return');
    Route::post('beauty/ipn', [PayPageController::class, 'ipn'])->middleware('throttle:600,1,beauty.api.pay.ipn')->name('pay.ipn');
});
