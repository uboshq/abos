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
    Route::get('/{page}', SoonController::class)->where('page', '[a-z0-9-]+')->name('soon');
});
