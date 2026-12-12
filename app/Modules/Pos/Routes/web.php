<?php

declare(strict_types=1);

use App\Modules\Pos\Http\Controllers\SoonController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ POS কাউন্টার — আপাতত "শীঘ্রই আসছে" পাতা (মালিক, ৪ ডিসেম্বর ২০২৬; পরিকল্পনা ধাপ ১)। ⓘ ঠিকানা `pos-counter` —
 * বিক্রয়ের পুরনো কাউন্টার `/sales/pos`-এ আছে, নতুনটা তৈরি না হওয়া পর্যন্ত দুটো আলাদা।
 */
Route::middleware(['auth', 'can:pos.view'])->prefix('pos-counter')->group(function () {
    // ⭐ রিটেইল ড্যাশবোর্ড — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা ২); ⓘ `{page}`-এর আগে, নাহলে "শীঘ্রই" পাতা ধরে নিত
    Route::get('/dashboard', \App\Modules\Pos\Http\Controllers\RetailDashboardController::class)->name('dashboard');
    Route::get('/reports', \App\Modules\Pos\Http\Controllers\RetailReportsController::class)->name('reports');
    // ⭐ রিটেইল সেটিং — প্রিন্টার, রসিদ, ড্রয়ার, ওজনের মেশিন (নমুনা ২, পর্দা ৬); চাবি pos.settings.manage কন্ট্রোলারে
    Route::get('/settings', [\App\Modules\Pos\Http\Controllers\RetailSettingsController::class, 'edit'])->name('settings');
    Route::put('/settings', [\App\Modules\Pos\Http\Controllers\RetailSettingsController::class, 'update'])->name('settings.update');
    // ⭐ ক্রেতার দিকের ডিসপ্লে (নমুনা "ওকে", ১২ ডিসেম্বর ২০২৬) — পাতা, পড়া, আর কাউন্টারের পাঠানো; ⓘ পাঠানো প্রতি মিনিটে ২৪০ পর্যন্ত
    Route::get('/display', [\App\Modules\Pos\Http\Controllers\CustomerDisplayController::class, 'show'])->name('display');
    Route::get('/display/state', [\App\Modules\Pos\Http\Controllers\CustomerDisplayController::class, 'state'])->name('display.state');
    Route::post('/display/state', [\App\Modules\Pos\Http\Controllers\CustomerDisplayController::class, 'push'])
        ->middleware('throttle:240,1')->name('display.push');
    Route::get('/{page}', SoonController::class)->where('page', '[a-z0-9-]+')->name('soon');
});
