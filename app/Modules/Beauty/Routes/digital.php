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
});
