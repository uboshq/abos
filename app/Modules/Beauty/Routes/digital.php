<?php

declare(strict_types=1);

use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Modules\Beauty\Http\Controllers\Digital\BookingPageController;
use App\Modules\Beauty\Http\Middleware\OpensTheBrandDoor;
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
