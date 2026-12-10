<?php

declare(strict_types=1);

use App\Modules\Pos\Http\Controllers\SoonController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ POS কাউন্টার — আপাতত "শীঘ্রই আসছে" পাতা (মালিক, ৪ ডিসেম্বর ২০২৬; পরিকল্পনা ধাপ ১)। ⓘ ঠিকানা `pos-counter` —
 * বিক্রয়ের পুরনো কাউন্টার `/sales/pos`-এ আছে, নতুনটা তৈরি না হওয়া পর্যন্ত দুটো আলাদা।
 */
Route::middleware(['auth', 'can:pos.view'])->prefix('pos-counter')->group(function () {
    Route::get('/{page}', SoonController::class)->where('page', '[a-z0-9-]+')->name('soon');
});
