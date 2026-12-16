<?php

declare(strict_types=1);

use App\Modules\Service\Http\Controllers\BoardController;
use App\Modules\Service\Http\Controllers\JobActionController;
use App\Modules\Service\Http\Controllers\JobBillingController;
use App\Modules\Service\Http\Controllers\JobCardController;
use App\Modules\Service\Http\Controllers\RmaController;
use App\Modules\Service\Http\Controllers\TechnicianController;
use Illuminate\Support\Facades\Route;

/*
 * সার্ভিস ম্যানেজমেন্টের রুট — ModuleServiceProvider নিবন্ধন করে, নামের উপসর্গ "service." নিজে বসে।
 * ⓘ বাকি পর্দা module.php-তে `planned` — তাদের রুট নেই, আর থাকা উচিতও নয় ([[ModuleMenuTest]])।
 */
Route::middleware('auth')->prefix('service')->group(function () {
    Route::prefix('jobs')->name('job.')->group(function () {
        Route::get('/', [JobCardController::class, 'index'])->name('index');
        Route::get('/create', [JobCardController::class, 'create'])->name('create');
        Route::post('/', [JobCardController::class, 'store'])->name('store');
        Route::get('/{job}', [JobCardController::class, 'show'])->whereNumber('job')->name('show');
        Route::post('/{job}/passcode', [JobCardController::class, 'passcode'])->whereNumber('job')->name('passcode');
        Route::get('/{job}/slip', [JobCardController::class, 'slip'])->whereNumber('job')->name('slip');
        Route::get('/{job}/tag', [JobCardController::class, 'tag'])->whereNumber('job')->name('tag');

        // ⭐ S3 — কাজের ধারা ([[JobWorkflow]])
        Route::post('/{job}/move', [JobActionController::class, 'move'])->whereNumber('job')->name('move');
        Route::post('/{job}/assign', [JobActionController::class, 'assign'])->whereNumber('job')->name('assign');
        Route::post('/{job}/quote', [JobActionController::class, 'quote'])->whereNumber('job')->name('quote');
        Route::post('/{job}/consent', [JobActionController::class, 'consent'])->whereNumber('job')->name('consent');
        Route::post('/{job}/hold', [JobActionController::class, 'hold'])->whereNumber('job')->name('hold');
        Route::post('/{job}/clock', [JobActionController::class, 'clock'])->whereNumber('job')->name('clock');

        // ⭐ S4 — ব্র্যান্ডে পাঠানো আর দাবি ([[RmaDesk]])
        Route::post('/{job}/rma', [RmaController::class, 'send'])->whereNumber('job')->name('rma.send');
        Route::post('/{job}/rma/back', [RmaController::class, 'receive'])->whereNumber('job')->name('rma.back');
        Route::post('/{job}/claim', [RmaController::class, 'claim'])->whereNumber('job')->name('claim');
        // ⭐ S4 — কাউন্টারের বিল আর হাতে দেওয়া
        Route::post('/{job}/bill', [JobBillingController::class, 'bill'])->whereNumber('job')->name('bill');
        Route::post('/{job}/deliver', [JobBillingController::class, 'deliver'])->whereNumber('job')->name('deliver');
    });

    Route::get('/rma', [RmaController::class, 'index'])->name('rma.index');
    Route::get('/claims', [RmaController::class, 'claims'])->name('claim.index');
    Route::get('/parts', [RmaController::class, 'parts'])->name('parts.index');

    Route::get('/board', BoardController::class)->name('board');

    Route::prefix('technicians')->name('technician.')->group(function () {
        Route::get('/', [TechnicianController::class, 'index'])->name('index');
        Route::get('/create', [TechnicianController::class, 'create'])->name('create');
        Route::post('/', [TechnicianController::class, 'store'])->name('store');
        Route::get('/{technician}/edit', [TechnicianController::class, 'edit'])->whereNumber('technician')->name('edit');
        Route::put('/{technician}', [TechnicianController::class, 'update'])->whereNumber('technician')->name('update');
    });
});
