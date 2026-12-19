<?php

declare(strict_types=1);

use App\Modules\Beauty\Http\Controllers\CalendarController;
use App\Modules\Beauty\Http\Controllers\NewBookingController;
use Illuminate\Support\Facades\Route;

/*
 * ⭐ ক্যালেন্ডার (CO) — রিসেপশনের দিনের ছবি; বুকিং বানানো/সরানো পরের ধাপে, সবই বুকিং ইঞ্জিন দিয়ে।
 */
Route::middleware('auth')->prefix('beauty')->group(function () {
    Route::get('/calendar', CalendarController::class)->name('calendar');
    Route::get('/bookings/new', [NewBookingController::class, 'create'])->name('booking.create');
    Route::post('/bookings/{appointment}/move', \App\Modules\Beauty\Http\Controllers\AppointmentMoveController::class)->middleware('throttle:120,1,beauty-desk-move')->name('appointment.move');
    Route::post('/bookings', [NewBookingController::class, 'store'])->middleware('throttle:60,1,beauty-desk-book')->name('booking.store');
});

// ⭐ কর্মীর ব্যক্তিগত ব্লক সময় (পরিকল্পনা §13 সারি ১৩) — রোস্টার সামলান যিনি, তিনিই
Route::middleware(['auth', 'can:beauty.rota.manage'])->prefix('beauty/blocks')->group(function () {
    Route::get('/', [\App\Modules\Beauty\Http\Controllers\ProfessionalBlockController::class, 'index'])->name('blocks');
    Route::post('/', [\App\Modules\Beauty\Http\Controllers\ProfessionalBlockController::class, 'store'])->middleware('throttle:30,1,beauty-blocks')->name('blocks.store');
    Route::post('/{block:public_id}/remove', [\App\Modules\Beauty\Http\Controllers\ProfessionalBlockController::class, 'destroy'])->whereUuid('block')->middleware('throttle:30,1,beauty-blocks-remove')->name('blocks.destroy');
});
