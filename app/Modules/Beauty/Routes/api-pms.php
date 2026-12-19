<?php

declare(strict_types=1);

use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Http\Middleware\TokenDoor;
use App\Modules\Beauty\Http\Controllers\Api\PmsCallbackController;
use App\Modules\Beauty\TokenDoors\PmsCallbackDoor;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ হোটেলের স্পা (পরিকল্পনার সারি 95) — PMS-এর ফিরতি খবর: "চার্জটা ফোলিওতে বসল" বা "ফিরিয়ে দিলাম"।
 * ⓘ লগইন নেই — দরজা শাখার সংযোগের নিজের এলোমেলো টোকেন ([[PmsCallbackDoor]]), প্রমাণ বডির HMAC চিহ্ন (শাখার গোপন চাবিতে)।
 */
Route::group([RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true], function () {
    Route::post('beauty/pms/{pmsToken}/callback', PmsCallbackController::class)->where('pmsToken', 'P[A-Z0-9]{31}')
        ->middleware(['throttle:600,1,beauty.api.pms.callback', TokenDoor::for(PmsCallbackDoor::class)])->name('pms.callback');
});
