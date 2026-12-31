<?php

declare(strict_types=1);

use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Http\Middleware\TokenDoor;
use App\Http\Middleware\AuthenticatesCompanyKey;
use App\Http\Middleware\RemembersAPhoneWrite;
use App\Modules\Beauty\Http\Controllers\Api\BookingApiController;
use App\Modules\Beauty\Http\Controllers\Digital\PayPageController;
use App\Modules\Beauty\Http\Middleware\BeautyIsOnForTheKey;
use App\Modules\Beauty\TokenDoors\BeautyPaymentTryDoor;
use Illuminate\Support\Facades\Route;

/*
 * Beauty digital API part (fe/beauty-digital; joined by api.php) — names `api.beauty.*`, addresses `/api/beauty/...`.
 * D3: the gateway's return and IPN. No CSRF or session (the gateway posts from its own site); the proof is the gateway's
 * server and its signature ([[App\Modules\Beauty\Services\Digital\PayLinks::complete()]]); each door finds its own company.
 */
Route::group([RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    // behind the try's token door (our random tran_id); the proof of money is the gateway itself
    Route::match(['get', 'post'], 'beauty/pay/{tran}/return', [PayPageController::class, 'back'])->where('tran', 'B[0-9]{6}[A-Z0-9]{13,14}')
        ->middleware(['throttle:60,1,beauty.api.pay.return', TokenDoor::for(BeautyPaymentTryDoor::class)])->name('pay.return');
    Route::post('beauty/pay/{tran}/ipn', [PayPageController::class, 'ipn'])->where('tran', 'B[0-9]{6}[A-Z0-9]{13,14}')
        ->middleware(['throttle:600,1,beauty.api.pay.ipn', TokenDoor::for(BeautyPaymentTryDoor::class)])->name('pay.ipn');
});

/*
 * D7 - API v1 for the company's own software: Bearer company key with the 'beauty' scope (the key door sets the company and
 * its per-key minute limit), Beauty on and licensed; every write needs an Idempotency-Key (a repeat gives the first answer,
 * another body with the same key = 409). Booking steps go out as the company's signed webhooks ([[BeautyWebhooks]]).
 */
Route::group([RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::prefix('v1/beauty')->middleware([AuthenticatesCompanyKey::class.':beauty', BeautyIsOnForTheKey::class, 'throttle:240,1,beauty.api.v1'])
    ->name('v1.')->group(function () {
        Route::get('branches', [BookingApiController::class, 'branches'])->name('branches');
        Route::get('services', [BookingApiController::class, 'services'])->name('services');
        Route::get('availability', [BookingApiController::class, 'availability'])->name('availability');
        Route::post('bookings', [BookingApiController::class, 'store'])->middleware(RemembersAPhoneWrite::class.':required')->name('bookings.store');
        Route::get('bookings/{booking}', [BookingApiController::class, 'show'])->whereUuid('booking')->name('bookings.show');
        Route::post('bookings/{booking}/cancel', [BookingApiController::class, 'cancel'])->whereUuid('booking')
            ->middleware(RemembersAPhoneWrite::class.':required')->name('bookings.cancel');
    });
});
