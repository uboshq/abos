<?php

declare(strict_types=1);

use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Http\Middleware\TokenDoor;
use App\Modules\Beauty\Http\Controllers\Digital\BookingPageController;
use App\Modules\Beauty\Http\Controllers\Digital\PayLinkSendController;
use App\Modules\Beauty\Http\Controllers\Digital\PayPageController;
use App\Modules\Beauty\Http\Middleware\OpensTheBrandDoor;
use App\Modules\Beauty\TokenDoors\BeautyPayLinkDoor;
use App\Modules\Beauty\TokenDoors\BeautyPaymentTryDoor;
use Illuminate\Support\Facades\Route;

/*
 * Beauty digital (Digital Commerce session, fe/beauty-digital) — a brand's public booking pages, widget and customer portal.
 * Every public route: the brand door ([[OpensTheBrandDoor]]) + a named throttle; the company comes from the brand.
 */
Route::group(['middleware' => [OpensTheBrandDoor::class, 'throttle:120,1,beauty.public.book'], RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::get('/book/{brand}', [BookingPageController::class, 'brand'])->name('public.book');
    Route::get('/book/{brand}/{branch}', [BookingPageController::class, 'branch'])->name('public.book.branch');
    // D2 — free times (Core engine), hold + phone code, the booking in this browser
    Route::get('/book/{brand}/{branch}/times', [BookingPageController::class, 'times'])->name('public.book.times');
    Route::post('/book/{brand}/{branch}/hold', [BookingPageController::class, 'hold'])->middleware('throttle:20,1,beauty.public.hold')->name('public.book.hold');
    Route::get('/book/{brand}/{branch}/booking/{booking}', [BookingPageController::class, 'booking'])->name('public.book.booking');
    Route::post('/book/{brand}/{branch}/booking/{booking}', [BookingPageController::class, 'prove'])->middleware('throttle:10,1,beauty.public.prove')->name('public.book.prove');
});

// D3 — a pay link (deposit or balance) behind the token door: the key is the link's random token (only its hash is kept), or
// our try's number for the result (TokenDoor: company open, branch on, Beauty on, licence; every refusal 404).
// /book-pay, not /pay: Commerce's order pay link owns /pay/{token}
Route::group(['middleware' => ['throttle:60,1,beauty.public.pay'], RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::get('/book-pay/{token}', [PayPageController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware(TokenDoor::for(BeautyPayLinkDoor::class))->name('public.pay');
    Route::post('/book-pay/{token}', [PayPageController::class, 'start'])->where('token', '[A-Za-z0-9]{40}')
        ->middleware(['throttle:10,1,beauty.public.pay.start', TokenDoor::for(BeautyPayLinkDoor::class)])->name('public.pay.start');
    Route::get('/book-pay/done/{tran}', [PayPageController::class, 'done'])->where('tran', 'B[0-9]{6}[A-Z0-9]{14}')
        ->middleware(TokenDoor::for(BeautyPaymentTryDoor::class))->name('public.pay.done');
});

// D3 — staff send a pay link to the booking's customer by SMS
Route::middleware(['auth', 'can:beauty.checkout'])->prefix('beauty')->group(function () {
    Route::post('/bookings/{appointment}/pay-link', PayLinkSendController::class)->whereNumber('appointment')->middleware('throttle:30,1,beauty.pay_link.send')->name('pay_link.send');
});
