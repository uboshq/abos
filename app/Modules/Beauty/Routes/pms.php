<?php

declare(strict_types=1);

use App\Modules\Beauty\Http\Controllers\PmsController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ হোটেলের স্পা (পরিকল্পনার সারি 95) — `Routes/web.php` এটা `require` করে, উপসর্গ "beauty."।
 * ⛔ দেখা `beauty.pms.view`; মেলানো, আবার পাঠানো আর শাখার PMS সংযোগ `beauty.pms.manage`। বিল রুমে পাঠানো ডেস্কের বিলের পথেই (beauty.checkout)।
 */
Route::middleware(['auth', 'can:beauty.view', 'can:beauty.pms.view'])->prefix('beauty/pms')->name('pms.')->group(function () {
    Route::get('/charges', [PmsController::class, 'index'])->name('charges');
    Route::get('/charges/{charge:public_id}', [PmsController::class, 'settle'])->name('charge');
    Route::middleware('can:beauty.pms.manage')->group(function () {
        Route::post('/charges/{charge:public_id}/retry', [PmsController::class, 'retry'])->middleware('throttle:30,1,beauty.pms.retry')->name('retry');
        Route::post('/charges/{charge:public_id}/accept', [PmsController::class, 'accept'])->middleware('throttle:60,1,beauty.pms.accept')->name('accept');
        Route::post('/charges/{charge:public_id}/fail', [PmsController::class, 'fail'])->middleware('throttle:60,1,beauty.pms.fail')->name('fail');
        Route::get('/settings', [PmsController::class, 'edit'])->name('settings');
        Route::post('/settings', [PmsController::class, 'update'])->middleware('throttle:20,1,beauty.pms.settings')->name('settings.update');
    });
});
